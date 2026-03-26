<?php

declare(strict_types=1);

namespace Wallet\Operations;

use Illuminate\Support\Facades\DB;
use Wallet\Events\BalanceChanged;
use Wallet\Events\Withdrawn;
use Wallet\Exceptions\InsufficientBalanceException;
use Wallet\Exceptions\InvalidAmountException;
use Wallet\Models\Wallet;
use Wallet\Models\WalletTransaction;
use Wallet\Operations\Concerns\HasDescription;
use Wallet\Operations\Concerns\HasMeta;
use Wallet\Operations\Concerns\HasPerformedBy;
use Wallet\Operations\Concerns\HasReference;
use Wallet\Support\DeadlockRetryHandler;

/**
 * Fluent builder for withdraw operations.
 */
class WithdrawOperation
{
    use HasDescription;
    use HasMeta;
    use HasPerformedBy;
    use HasReference;

    protected bool $ignoreHolds = false;

    /**
     * Create a new withdraw operation.
     *
     * @throws InvalidAmountException
     */
    public function __construct(
        protected Wallet $wallet,
        protected int $amount
    ) {
        if ($amount <= 0) {
            throw new InvalidAmountException('Withdraw amount must be positive', $amount);
        }
    }

    /**
     * Ignore held amounts when checking balance.
     */
    public function ignoreHolds(bool $ignore = true): static
    {
        $this->ignoreHolds = $ignore;

        return $this;
    }

    /**
     * Execute the withdraw operation.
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

                // Check available balance (respects holds unless ignored)
                $availableBalance = $this->ignoreHolds
                    ? $wallet->balance
                    : $wallet->balance - $wallet->held_amount;

                if ($availableBalance < $this->amount) {
                    throw new InsufficientBalanceException(
                        "Insufficient balance. Available: {$availableBalance}, Requested: {$this->amount}",
                        $wallet->id,
                        $this->amount,
                        $availableBalance
                    );
                }

                $balanceBefore = $wallet->balance;
                $balanceAfter = $balanceBefore - $this->amount;

                // Atomic update
                $wallet->decrement('balance', $this->amount);

                // Create transaction record
                $transaction = WalletTransaction::create([
                    'wallet_id' => $wallet->id,
                    'type' => WalletTransaction::TYPE_WITHDRAW,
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
        if (config('wallet.events.withdrawn', true)) {
            event(new Withdrawn($wallet, $transaction, $this->performedBy));
        }

        if (config('wallet.events.balance_changed', true)) {
            event(new BalanceChanged($wallet, $transaction, $this->performedBy));
        }
    }
}
