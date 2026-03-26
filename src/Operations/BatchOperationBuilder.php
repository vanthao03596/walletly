<?php

declare(strict_types=1);

namespace Wallet\Operations;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Wallet\Exceptions\BatchOperationException;
use Wallet\Exceptions\CurrencyMismatchException;
use Wallet\Exceptions\InsufficientBalanceException;
use Wallet\Exceptions\InvalidAmountException;
use Wallet\Exceptions\SameWalletException;
use Wallet\Models\Wallet;
use Wallet\Models\WalletTransaction;
use Wallet\Support\DeadlockRetryHandler;

/**
 * Builder for batch wallet operations.
 * All operations execute atomically - all succeed or all rollback.
 */
class BatchOperationBuilder
{
    /**
     * @var array<int, BatchOperation>
     */
    protected array $operations = [];

    /**
     * Add a deposit operation to the batch.
     *
     * @param  array<string, mixed>  $options
     */
    public function deposit(Wallet $wallet, int $amount, array $options = []): static
    {
        $this->operations[] = new BatchOperation(
            type: 'deposit',
            wallet: $wallet,
            amount: $amount,
            meta: $options['meta'] ?? null,
            reference: $options['reference'] ?? null,
            referenceString: $options['reference_string'] ?? null,
            description: $options['description'] ?? null,
            performedBy: $this->resolvePerformedBy($options['performed_by'] ?? null),
        );

        return $this;
    }

    /**
     * Add a withdraw operation to the batch.
     *
     * @param  array<string, mixed>  $options
     */
    public function withdraw(Wallet $wallet, int $amount, array $options = []): static
    {
        $this->operations[] = new BatchOperation(
            type: 'withdraw',
            wallet: $wallet,
            amount: $amount,
            meta: $options['meta'] ?? null,
            reference: $options['reference'] ?? null,
            referenceString: $options['reference_string'] ?? null,
            description: $options['description'] ?? null,
            performedBy: $this->resolvePerformedBy($options['performed_by'] ?? null),
        );

        return $this;
    }

    /**
     * Add a transfer operation to the batch.
     *
     * @param  array<string, mixed>  $options
     */
    public function transfer(Wallet $sourceWallet, Wallet $targetWallet, int $amount, array $options = []): static
    {
        $this->operations[] = new BatchOperation(
            type: 'transfer',
            wallet: $sourceWallet,
            amount: $amount,
            targetWallet: $targetWallet,
            meta: $options['meta'] ?? null,
            reference: $options['reference'] ?? null,
            referenceString: $options['reference_string'] ?? null,
            description: $options['description'] ?? null,
            performedBy: $this->resolvePerformedBy($options['performed_by'] ?? null),
        );

        return $this;
    }

    /**
     * Get the number of operations in the batch.
     */
    public function count(): int
    {
        return count($this->operations);
    }

    /**
     * Execute all queued operations atomically.
     *
     * @throws BatchOperationException
     */
    public function execute(): BatchResult
    {
        if (empty($this->operations)) {
            return new BatchResult([]);
        }

        // Check batch size limit
        $maxOperations = config('wallet.batch.max_operations', 100);
        if (count($this->operations) > $maxOperations) {
            throw BatchOperationException::tooManyOperations(
                count($this->operations),
                $maxOperations
            );
        }

        return DeadlockRetryHandler::execute(function () {
            return DB::transaction(function () {
                // Collect all wallet IDs
                $walletIds = collect($this->operations)
                    ->flatMap(function (BatchOperation $op) {
                        $ids = [$op->wallet->id];
                        if ($op->targetWallet) {
                            $ids[] = $op->targetWallet->id;
                        }

                        return $ids;
                    })
                    ->unique()
                    ->sort()
                    ->values();

                // Lock all wallets in consistent order
                $wallets = Wallet::lockForUpdate()
                    ->whereIn('id', $walletIds)
                    ->orderBy('id')
                    ->get()
                    ->keyBy('id');

                // Calculate projected balances for validation
                /** @var array<int, int> $projectedBalances */
                $projectedBalances = $wallets->mapWithKeys(fn (Wallet $w) => [
                    $w->id => $w->balance - $w->held_amount,
                ])->toArray();

                // Validate all operations first
                foreach ($this->operations as $index => $op) {
                    $this->validateOperation($op, $projectedBalances, $index);

                    // Update projected balance for subsequent validations
                    if ($op->type === 'deposit') {
                        $projectedBalances[$op->wallet->id] += $op->amount;
                    } elseif ($op->type === 'withdraw') {
                        $projectedBalances[$op->wallet->id] -= $op->amount;
                    } elseif ($op->type === 'transfer' && $op->targetWallet) {
                        $projectedBalances[$op->wallet->id] -= $op->amount;
                        $projectedBalances[$op->targetWallet->id] += $op->amount;
                    }
                }

                // Execute all operations
                foreach ($this->operations as $op) {
                    /** @var Wallet $wallet */
                    $wallet = $wallets[$op->wallet->id];

                    try {
                        $op->transaction = match ($op->type) {
                            'deposit' => $this->executeDeposit($wallet, $op),
                            'withdraw' => $this->executeWithdraw($wallet, $op),
                            'transfer' => $this->executeTransfer(
                                $wallet,
                                $wallets[$op->targetWallet->id],
                                $op
                            ),
                            default => throw new \RuntimeException("Unknown operation type: {$op->type}"),
                        };
                    } catch (\Throwable $e) {
                        $op->error = $e;
                        throw BatchOperationException::atIndex(
                            array_search($op, $this->operations, true),
                            $op->type,
                            $e
                        );
                    }
                }

                return new BatchResult($this->operations);
            });
        });
    }

    /**
     * Validate a single operation against projected balances.
     *
     * @param  array<int, int>  $projected
     *
     * @throws InvalidAmountException
     * @throws InsufficientBalanceException
     * @throws SameWalletException
     * @throws CurrencyMismatchException
     */
    protected function validateOperation(BatchOperation $op, array $projected, int $index): void
    {
        if ($op->amount <= 0) {
            throw new InvalidAmountException(
                "Operation #{$index}: Amount must be positive",
                $op->amount
            );
        }

        if ($op->type === 'withdraw' && $projected[$op->wallet->id] < $op->amount) {
            throw new InsufficientBalanceException(
                "Operation #{$index}: Insufficient balance for withdraw",
                $op->wallet->id,
                $op->amount,
                $projected[$op->wallet->id]
            );
        }

        if ($op->type === 'transfer') {
            if (! $op->targetWallet) {
                throw new \RuntimeException("Operation #{$index}: Transfer requires target wallet");
            }

            if ($op->wallet->id === $op->targetWallet->id) {
                throw new SameWalletException(
                    walletId: $op->wallet->id,
                    message: "Operation #{$index}: Cannot transfer to same wallet"
                );
            }

            if ($op->wallet->currency !== $op->targetWallet->currency) {
                throw new CurrencyMismatchException(
                    $op->wallet->currency,
                    $op->targetWallet->currency
                );
            }

            if ($projected[$op->wallet->id] < $op->amount) {
                throw new InsufficientBalanceException(
                    "Operation #{$index}: Insufficient balance for transfer",
                    $op->wallet->id,
                    $op->amount,
                    $projected[$op->wallet->id]
                );
            }
        }
    }

    /**
     * Execute a deposit operation.
     */
    protected function executeDeposit(Wallet $wallet, BatchOperation $op): WalletTransaction
    {
        $balanceBefore = $wallet->balance;

        if ($op->amount > PHP_INT_MAX - $balanceBefore) {
            throw new InvalidAmountException(
                'Deposit would cause balance overflow',
                $op->amount
            );
        }

        $wallet->increment('balance', $op->amount);

        return WalletTransaction::create([
            'wallet_id' => $wallet->id,
            'type' => WalletTransaction::TYPE_DEPOSIT,
            'status' => WalletTransaction::STATUS_COMPLETED,
            'amount' => $op->amount,
            'balance_before' => $balanceBefore,
            'balance_after' => $balanceBefore + $op->amount,
            'reference_type' => $op->reference?->getMorphClass(),
            'reference_id' => $op->reference?->getKey(),
            'reference_string' => $op->referenceString,
            'description' => $op->description,
            'meta' => $op->meta,
            'performed_by' => $op->performedBy,
        ]);
    }

    /**
     * Execute a withdraw operation.
     */
    protected function executeWithdraw(Wallet $wallet, BatchOperation $op): WalletTransaction
    {
        $balanceBefore = $wallet->balance;
        $wallet->decrement('balance', $op->amount);

        return WalletTransaction::create([
            'wallet_id' => $wallet->id,
            'type' => WalletTransaction::TYPE_WITHDRAW,
            'status' => WalletTransaction::STATUS_COMPLETED,
            'amount' => $op->amount,
            'balance_before' => $balanceBefore,
            'balance_after' => $balanceBefore - $op->amount,
            'reference_type' => $op->reference?->getMorphClass(),
            'reference_id' => $op->reference?->getKey(),
            'reference_string' => $op->referenceString,
            'description' => $op->description,
            'meta' => $op->meta,
            'performed_by' => $op->performedBy,
        ]);
    }

    /**
     * Execute a transfer operation.
     */
    protected function executeTransfer(Wallet $source, Wallet $target, BatchOperation $op): WalletTransaction
    {
        $sourceBalanceBefore = $source->balance;
        $targetBalanceBefore = $target->balance;

        // Deduct from source
        $source->decrement('balance', $op->amount);

        $outTransaction = WalletTransaction::create([
            'wallet_id' => $source->id,
            'type' => WalletTransaction::TYPE_TRANSFER_OUT,
            'status' => WalletTransaction::STATUS_COMPLETED,
            'amount' => $op->amount,
            'balance_before' => $sourceBalanceBefore,
            'balance_after' => $sourceBalanceBefore - $op->amount,
            'reference_type' => $op->reference?->getMorphClass(),
            'reference_id' => $op->reference?->getKey(),
            'reference_string' => $op->referenceString,
            'description' => $op->description,
            'meta' => $op->meta,
            'performed_by' => $op->performedBy,
        ]);

        // Check for overflow on target balance
        if ($op->amount > PHP_INT_MAX - $targetBalanceBefore) {
            throw new InvalidAmountException(
                'Transfer would cause target wallet balance overflow',
                $op->amount
            );
        }

        // Credit to target
        $target->increment('balance', $op->amount);

        $inTransaction = WalletTransaction::create([
            'wallet_id' => $target->id,
            'type' => WalletTransaction::TYPE_TRANSFER_IN,
            'status' => WalletTransaction::STATUS_COMPLETED,
            'amount' => $op->amount,
            'balance_before' => $targetBalanceBefore,
            'balance_after' => $targetBalanceBefore + $op->amount,
            'related_transaction_id' => $outTransaction->id,
            'reference_type' => $op->reference?->getMorphClass(),
            'reference_id' => $op->reference?->getKey(),
            'reference_string' => $op->referenceString,
            'description' => $op->description,
            'meta' => $op->meta,
            'performed_by' => $op->performedBy,
        ]);

        // Link transactions
        $outTransaction->update(['related_transaction_id' => $inTransaction->id]);

        return $outTransaction;
    }

    /**
     * Resolve performed_by to an integer ID.
     */
    protected function resolvePerformedBy(Model|int|null $performer): ?int
    {
        if ($performer === null) {
            return null;
        }

        return $performer instanceof Model
            ? (int) $performer->getKey()
            : $performer;
    }
}
