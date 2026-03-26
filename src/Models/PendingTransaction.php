<?php

declare(strict_types=1);

namespace Wallet\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Wallet\Events\HoldCancelled;
use Wallet\Events\HoldConfirmed;
use Wallet\Exceptions\HoldAlreadyProcessedException;
use Wallet\Exceptions\HoldException;
use Wallet\Exceptions\HoldExpiredException;
use Wallet\Exceptions\InsufficientBalanceException;
use Wallet\Support\DeadlockRetryHandler;

/**
 * PendingTransaction represents a hold on wallet funds.
 * This is a scoped alias for WalletTransaction with status=pending and type=hold.
 */
class PendingTransaction extends WalletTransaction
{
    /**
     * Boot the model with a global scope for pending holds.
     */
    protected static function booted(): void
    {
        static::addGlobalScope('pending_hold', function (Builder $query) {
            $query->where('type', WalletTransaction::TYPE_HOLD)
                ->where('status', WalletTransaction::STATUS_PENDING);
        });
    }

    /**
     * Confirm the hold, deducting from balance.
     *
     * @param  array<string, mixed>  $options
     */
    public function confirm(array $options = []): WalletTransaction
    {
        return DeadlockRetryHandler::execute(function () use ($options) {
            return DB::transaction(function () use ($options) {
                /** @var Wallet $wallet */
                $wallet = Wallet::lockForUpdate()
                    ->where('id', $this->wallet_id)
                    ->first();

                // Re-fetch hold with lock to check current status (prevents race condition)
                /** @var WalletTransaction|null $currentHold */
                $currentHold = WalletTransaction::withoutGlobalScope('pending_hold')
                    ->lockForUpdate()
                    ->where('id', $this->id)
                    ->first();

                if (! $currentHold || $currentHold->status !== WalletTransaction::STATUS_PENDING) {
                    throw new HoldAlreadyProcessedException(
                        holdId: $this->id,
                        currentStatus: $currentHold?->status ?? 'unknown'
                    );
                }

                if ($currentHold->expires_at !== null && $currentHold->expires_at->isPast()) {
                    throw new HoldExpiredException(
                        holdId: $this->id,
                        expiredAt: $currentHold->expires_at
                    );
                }

                // Validate held amount before decrement
                if ($wallet->held_amount < $currentHold->amount) {
                    throw new HoldException(
                        "Wallet held amount ({$wallet->held_amount}) is less than hold amount ({$currentHold->amount})",
                        $this->id
                    );
                }

                // Validate balance covers the hold (defense-in-depth: protects against
                // state where ignoreHolds withdrawal reduced balance below held_amount)
                if ($wallet->balance < $currentHold->amount) {
                    throw new InsufficientBalanceException(
                        "Wallet balance ({$wallet->balance}) is less than hold amount ({$currentHold->amount})",
                        $wallet->id,
                        $currentHold->amount,
                        $wallet->balance
                    );
                }

                // Release held amount
                $wallet->decrement('held_amount', $currentHold->amount);

                // Deduct from balance (actual withdraw)
                $balanceBefore = $wallet->balance;
                $wallet->decrement('balance', $currentHold->amount);

                // Update hold status
                $currentHold->update(['status' => WalletTransaction::STATUS_COMPLETED]);

                // Create confirm transaction
                $confirmTx = WalletTransaction::create([
                    'wallet_id' => $wallet->id,
                    'type' => WalletTransaction::TYPE_CONFIRM,
                    'status' => WalletTransaction::STATUS_COMPLETED,
                    'amount' => $currentHold->amount,
                    'balance_before' => $balanceBefore,
                    'balance_after' => $balanceBefore - $currentHold->amount,
                    'related_transaction_id' => $currentHold->id,
                    'reference_type' => $currentHold->reference_type,
                    'reference_id' => $currentHold->reference_id,
                    'reference_string' => $currentHold->reference_string,
                    'description' => $options['description'] ?? 'Hold confirmed',
                    'meta' => $options['meta'] ?? null,
                    'performed_by' => $options['performed_by'] ?? $currentHold->performed_by,
                ]);

                // Fire event after transaction commits (prevents duplicate events on deadlock retry)
                $hold = $this;
                DB::afterCommit(function () use ($wallet, $hold, $confirmTx) {
                    if (config('wallet.events.hold_confirmed', true)) {
                        event(new HoldConfirmed($wallet, $hold, $confirmTx));
                    }
                });

                return $confirmTx;
            });
        });
    }

    /**
     * Cancel the hold, releasing the funds.
     *
     * @param  array<string, mixed>  $options
     */
    public function cancel(array $options = []): WalletTransaction
    {
        return DeadlockRetryHandler::execute(function () use ($options) {
            return DB::transaction(function () use ($options) {
                /** @var Wallet $wallet */
                $wallet = Wallet::lockForUpdate()
                    ->where('id', $this->wallet_id)
                    ->first();

                // Re-fetch hold with lock to check current status (prevents race condition)
                /** @var WalletTransaction|null $currentHold */
                $currentHold = WalletTransaction::withoutGlobalScope('pending_hold')
                    ->lockForUpdate()
                    ->where('id', $this->id)
                    ->first();

                if (! $currentHold || $currentHold->status !== WalletTransaction::STATUS_PENDING) {
                    throw new HoldAlreadyProcessedException(
                        holdId: $this->id,
                        currentStatus: $currentHold?->status ?? 'unknown'
                    );
                }

                // Validate held amount before decrement
                if ($wallet->held_amount < $currentHold->amount) {
                    throw new HoldException(
                        "Wallet held amount ({$wallet->held_amount}) is less than hold amount ({$currentHold->amount})",
                        $this->id
                    );
                }

                // Release held amount
                $wallet->decrement('held_amount', $currentHold->amount);

                // Update hold status
                $currentHold->update(['status' => WalletTransaction::STATUS_CANCELLED]);

                // Create cancel transaction
                $cancelTx = WalletTransaction::create([
                    'wallet_id' => $wallet->id,
                    'type' => WalletTransaction::TYPE_CANCEL,
                    'status' => WalletTransaction::STATUS_COMPLETED,
                    'amount' => $currentHold->amount,
                    'balance_before' => $wallet->balance,
                    'balance_after' => $wallet->balance, // No balance change
                    'related_transaction_id' => $currentHold->id,
                    'reference_type' => $currentHold->reference_type,
                    'reference_id' => $currentHold->reference_id,
                    'reference_string' => $currentHold->reference_string,
                    'description' => $options['description'] ?? 'Hold cancelled',
                    'meta' => $options['meta'] ?? null,
                    'performed_by' => $options['performed_by'] ?? $currentHold->performed_by,
                ]);

                // Fire event after transaction commits (prevents duplicate events on deadlock retry)
                $hold = $this;
                DB::afterCommit(function () use ($wallet, $hold, $cancelTx) {
                    if (config('wallet.events.hold_cancelled', true)) {
                        event(new HoldCancelled($wallet, $hold, $cancelTx));
                    }
                });

                return $cancelTx;
            });
        });
    }

    /**
     * Check if the hold is still pending.
     */
    public function isPending(): bool
    {
        return $this->status === WalletTransaction::STATUS_PENDING;
    }

    /**
     * Check if the hold has expired.
     */
    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * Check if the hold has been confirmed.
     */
    public function isConfirmed(): bool
    {
        return $this->status === WalletTransaction::STATUS_COMPLETED;
    }

    /**
     * Check if the hold has been cancelled.
     */
    public function isCancelled(): bool
    {
        return $this->status === WalletTransaction::STATUS_CANCELLED;
    }

    /**
     * Get remaining time until expiry.
     */
    public function getRemainingTime(): ?\DateInterval
    {
        if ($this->expires_at === null) {
            return null;
        }

        if ($this->isExpired()) {
            return null;
        }

        return now()->diff($this->expires_at);
    }
}
