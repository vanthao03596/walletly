<?php

declare(strict_types=1);

namespace Wallet\Operations;

use Illuminate\Support\Facades\DB;
use Wallet\Events\TransferCompleted;
use Wallet\Events\TransferInitiated;
use Wallet\Exceptions\CurrencyMismatchException;
use Wallet\Exceptions\DecimalMismatchException;
use Wallet\Exceptions\InsufficientBalanceException;
use Wallet\Exceptions\InvalidAmountException;
use Wallet\Exceptions\SameWalletException;
use Wallet\Exceptions\TransferException;
use Wallet\Exceptions\WalletNotFoundException;
use Wallet\Models\Wallet;
use Wallet\Models\WalletTransaction;
use Wallet\Operations\Concerns\HasDescription;
use Wallet\Operations\Concerns\HasMeta;
use Wallet\Operations\Concerns\HasPerformedBy;
use Wallet\Operations\Concerns\HasReference;
use Wallet\Support\DeadlockRetryHandler;

/**
 * Fluent builder for transfer operations.
 */
class TransferOperation
{
    use HasDescription;
    use HasMeta;
    use HasPerformedBy;
    use HasReference;

    protected ?Wallet $targetWallet = null;

    protected int $fee = 0;

    protected ?Wallet $feeWallet = null;

    /**
     * Create a new transfer operation.
     *
     * @throws InvalidAmountException
     */
    public function __construct(
        protected Wallet $sourceWallet,
        protected int $amount
    ) {
        if ($amount <= 0) {
            throw new InvalidAmountException('Transfer amount must be positive', $amount);
        }
    }

    /**
     * Set the target wallet.
     */
    public function to(Wallet $wallet): static
    {
        $this->targetWallet = $wallet;

        return $this;
    }

    /**
     * Set a transfer fee.
     */
    public function withFee(int $fee, Wallet $feeWallet): static
    {
        if ($fee < 0) {
            throw new InvalidAmountException('Fee cannot be negative', $fee);
        }

        $this->fee = $fee;
        $this->feeWallet = $feeWallet;

        return $this;
    }

    /**
     * Execute the transfer operation.
     */
    public function execute(): TransferResult
    {
        $this->validate();

        return DeadlockRetryHandler::execute(function () {
            return DB::transaction(function () {
                // CRITICAL: Lock in ascending ID order to prevent deadlocks
                $walletIds = collect([
                    $this->sourceWallet->id,
                    $this->targetWallet->id,
                ]);

                if ($this->feeWallet && $this->fee > 0) {
                    $walletIds->push($this->feeWallet->id);
                }

                $walletIds = $walletIds->unique()->sort()->values();

                // Lock all wallets in consistent order
                $wallets = Wallet::lockForUpdate()
                    ->whereIn('id', $walletIds)
                    ->orderBy('id')
                    ->get()
                    ->keyBy('id');

                // Validate all required wallets exist after locking
                $requiredIds = [$this->sourceWallet->id, $this->targetWallet->id];
                if ($this->feeWallet !== null && $this->fee > 0) {
                    $requiredIds[] = $this->feeWallet->id;
                }

                foreach ($requiredIds as $requiredId) {
                    if (! isset($wallets[$requiredId])) {
                        throw new WalletNotFoundException(
                            "Wallet ID {$requiredId} not found or deleted during transfer"
                        );
                    }
                }

                /** @var Wallet $source */
                $source = $wallets[$this->sourceWallet->id];
                /** @var Wallet $target */
                $target = $wallets[$this->targetWallet->id];
                /** @var Wallet|null $feeCollector */
                $feeCollector = ($this->feeWallet && $this->fee > 0)
                    ? $wallets[$this->feeWallet->id]
                    : null;

                // Check for integer overflow on amount + fee
                if ($this->fee > 0 && $this->amount > PHP_INT_MAX - $this->fee) {
                    throw new InvalidAmountException(
                        'Transfer amount plus fee would cause overflow',
                        $this->amount
                    );
                }

                // Validate balance
                $totalDeduction = $this->amount + $this->fee;
                $availableBalance = $source->balance - $source->held_amount;

                if ($availableBalance < $totalDeduction) {
                    throw new InsufficientBalanceException(
                        'Insufficient balance for transfer',
                        $source->id,
                        $totalDeduction,
                        $availableBalance
                    );
                }

                // Execute transfer
                $sourceBalanceBefore = $source->balance;
                $targetBalanceBefore = $target->balance;

                // Deduct from source
                $source->decrement('balance', $totalDeduction);

                $outTransaction = WalletTransaction::create([
                    'wallet_id' => $source->id,
                    'type' => WalletTransaction::TYPE_TRANSFER_OUT,
                    'status' => WalletTransaction::STATUS_COMPLETED,
                    'amount' => $totalDeduction,
                    'balance_before' => $sourceBalanceBefore,
                    'balance_after' => $sourceBalanceBefore - $totalDeduction,
                    'reference_type' => $this->reference?->getMorphClass(),
                    'reference_id' => $this->reference?->getKey(),
                    'reference_string' => $this->referenceString,
                    'description' => $this->description,
                    'meta' => $this->meta,
                    'performed_by' => $this->performedBy,
                ]);

                // Check for overflow on target balance
                if ($this->amount > PHP_INT_MAX - $targetBalanceBefore) {
                    throw new InvalidAmountException(
                        'Transfer would cause target wallet balance overflow',
                        $this->amount
                    );
                }

                // Credit to target
                $target->increment('balance', $this->amount);

                $inTransaction = WalletTransaction::create([
                    'wallet_id' => $target->id,
                    'type' => WalletTransaction::TYPE_TRANSFER_IN,
                    'status' => WalletTransaction::STATUS_COMPLETED,
                    'amount' => $this->amount,
                    'balance_before' => $targetBalanceBefore,
                    'balance_after' => $targetBalanceBefore + $this->amount,
                    'related_transaction_id' => $outTransaction->id,
                    'reference_type' => $this->reference?->getMorphClass(),
                    'reference_id' => $this->reference?->getKey(),
                    'reference_string' => $this->referenceString,
                    'description' => $this->description,
                    'meta' => $this->meta,
                    'performed_by' => $this->performedBy,
                ]);

                // Link transactions
                $outTransaction->update(['related_transaction_id' => $inTransaction->id]);

                // Handle fee
                $feeTransaction = null;
                if ($this->fee > 0 && $feeCollector) {
                    $feeBalanceBefore = $feeCollector->balance;

                    // Check for overflow on fee wallet balance
                    if ($this->fee > PHP_INT_MAX - $feeBalanceBefore) {
                        throw new InvalidAmountException(
                            'Fee would cause fee wallet balance overflow',
                            $this->fee
                        );
                    }

                    $feeCollector->increment('balance', $this->fee);

                    $feeTransaction = WalletTransaction::create([
                        'wallet_id' => $feeCollector->id,
                        'type' => WalletTransaction::TYPE_DEPOSIT,
                        'status' => WalletTransaction::STATUS_COMPLETED,
                        'amount' => $this->fee,
                        'balance_before' => $feeBalanceBefore,
                        'balance_after' => $feeBalanceBefore + $this->fee,
                        'related_transaction_id' => $outTransaction->id,
                        'description' => 'Transfer fee',
                        'meta' => ['source_wallet_id' => $source->id, 'target_wallet_id' => $target->id],
                        'performed_by' => $this->performedBy,
                    ]);
                }

                // Refresh original wallet instances
                $this->sourceWallet->refresh();
                $this->targetWallet->refresh();

                // Fire events after transaction commits (prevents duplicate events on deadlock retry)
                DB::afterCommit(function () use ($source, $target, $outTransaction, $inTransaction, $feeTransaction) {
                    if (config('wallet.events.transferred', true)) {
                        event(new TransferInitiated($source, $target, $this->amount, $this->fee));
                        event(new TransferCompleted(
                            $source,
                            $target,
                            $this->amount,
                            $outTransaction,
                            $inTransaction,
                            $feeTransaction
                        ));
                    }
                });

                return new TransferResult($outTransaction, $inTransaction, $feeTransaction);
            });
        });
    }

    /**
     * Validate the transfer operation.
     *
     * @throws TransferException
     * @throws SameWalletException
     * @throws CurrencyMismatchException
     * @throws DecimalMismatchException
     */
    protected function validate(): void
    {
        if (! $this->targetWallet) {
            throw new TransferException('Target wallet not specified');
        }

        if ($this->sourceWallet->id === $this->targetWallet->id) {
            throw new SameWalletException(walletId: $this->sourceWallet->id);
        }

        if ($this->sourceWallet->currency !== $this->targetWallet->currency) {
            throw new CurrencyMismatchException(
                $this->sourceWallet->currency,
                $this->targetWallet->currency
            );
        }

        if ($this->sourceWallet->decimal_places !== $this->targetWallet->decimal_places) {
            throw new DecimalMismatchException(
                $this->sourceWallet->decimal_places,
                $this->targetWallet->decimal_places
            );
        }

        // Validate fee wallet if present
        if ($this->feeWallet !== null) {
            if ($this->feeWallet->id === $this->sourceWallet->id) {
                throw new TransferException('Fee wallet cannot be the same as source wallet');
            }
            if ($this->feeWallet->id === $this->targetWallet->id) {
                throw new TransferException('Fee wallet cannot be the same as target wallet');
            }
            if ($this->feeWallet->currency !== $this->sourceWallet->currency) {
                throw new CurrencyMismatchException(
                    $this->sourceWallet->currency,
                    $this->feeWallet->currency
                );
            }
        }
    }
}
