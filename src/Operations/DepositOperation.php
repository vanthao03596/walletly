<?php

declare(strict_types=1);

namespace Wallet\Operations;

use Illuminate\Support\Facades\DB;
use Wallet\Events\BalanceChanged;
use Wallet\Events\Deposited;
use Wallet\Exceptions\InvalidAmountException;
use Wallet\Models\Wallet;
use Wallet\Models\WalletTransaction;
use Wallet\Operations\Concerns\HasDescription;
use Wallet\Operations\Concerns\HasMeta;
use Wallet\Operations\Concerns\HasPerformedBy;
use Wallet\Operations\Concerns\HasReference;
use Wallet\Support\DeadlockRetryHandler;

/**
 * Fluent builder for deposit operations.
 */
class DepositOperation
{
    use HasDescription;
    use HasMeta;
    use HasPerformedBy;
    use HasReference;

    /**
     * Create a new deposit operation.
     *
     * @throws InvalidAmountException
     */
    public function __construct(
        protected Wallet $wallet,
        protected int $amount
    ) {
        if ($amount <= 0) {
            throw new InvalidAmountException('Deposit amount must be positive', $amount);
        }
    }

    /**
     * Execute the deposit operation.
     */
    public function execute(): WalletTransaction
    {
        return DeadlockRetryHandler::execute(function () {
            return DB::transaction(function () {
                // Lock wallet for update
                /** @var Wallet|null $wallet */
                $wallet = Wallet::lockForUpdate()
                    ->where('id', $this->wallet->id)
                    ->first();

                if ($wallet === null) {
                    throw new \Wallet\Exceptions\WalletNotFoundException(
                        "Wallet ID {$this->wallet->id} not found or deleted"
                    );
                }

                $balanceBefore = $wallet->balance;

                // Check for integer overflow
                if ($this->amount > PHP_INT_MAX - $balanceBefore) {
                    throw new InvalidAmountException(
                        'Deposit would cause balance overflow',
                        $this->amount
                    );
                }

                $balanceAfter = $balanceBefore + $this->amount;

                // Atomic update
                $wallet->increment('balance', $this->amount);

                // Create transaction record
                $transaction = WalletTransaction::create([
                    'wallet_id' => $wallet->id,
                    'type' => WalletTransaction::TYPE_DEPOSIT,
                    'status' => WalletTransaction::STATUS_COMPLETED,
                    'amount' => $this->amount,
                    'balance_before' => $balanceBefore,
                    'balance_after' => $balanceAfter,
                    'reference_type' => $this->reference?->getMorphClass(),
                    'reference_id' => $this->reference?->getKey(),
                    'reference_string' => $this->referenceString,
                    'description' => $this->description,
                    'meta' => $this->meta,
                    'performed_by' => $this->performedBy,
                ]);

                // Refresh the original wallet instance
                $this->wallet->refresh();

                // Fire events after transaction commits (prevents duplicate events on deadlock retry)
                DB::afterCommit(fn () => $this->dispatchEvents($wallet, $transaction));

                return $transaction;
            });
        });
    }

    /**
     * Dispatch events for the operation.
     */
    protected function dispatchEvents(Wallet $wallet, WalletTransaction $transaction): void
    {
        if (config('wallet.events.deposited', true)) {
            event(new Deposited($wallet, $transaction, $this->performedBy));
        }

        if (config('wallet.events.balance_changed', true)) {
            event(new BalanceChanged($wallet, $transaction, $this->performedBy));
        }
    }
}
