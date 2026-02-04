<?php

declare(strict_types=1);

namespace Wallet\Testing;

use Illuminate\Support\Carbon;
use Wallet\Exceptions\HoldAlreadyProcessedException;
use Wallet\Exceptions\HoldExpiredException;

/**
 * In-memory hold for testing without database.
 */
class FakeHold
{
    public int $id;

    public string $status = 'pending';

    public ?Carbon $expires_at = null;

    private static int $idCounter = 0;

    /**
     * Create a new fake hold.
     *
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        public FakeWallet $wallet,
        public int $amount,
        array $options = []
    ) {
        $this->id = ++self::$idCounter;

        if (isset($options['expires_at'])) {
            $this->expires_at = Carbon::instance($options['expires_at']);
        }
    }

    /**
     * Confirm the hold.
     *
     * @param  array<string, mixed>  $options
     *
     * @throws HoldAlreadyProcessedException
     * @throws HoldExpiredException
     */
    public function confirm(array $options = []): self
    {
        if (! $this->isPending()) {
            throw new HoldAlreadyProcessedException(
                holdId: $this->id,
                currentStatus: $this->status
            );
        }

        if ($this->isExpired()) {
            throw new HoldExpiredException(
                holdId: $this->id,
                expiredAt: $this->expires_at
            );
        }

        // Release held amount
        $this->wallet->held_amount -= $this->amount;

        // Deduct from balance
        $this->wallet->balance -= $this->amount;

        $this->status = 'completed';

        return $this;
    }

    /**
     * Cancel the hold.
     *
     * @param  array<string, mixed>  $options
     *
     * @throws HoldAlreadyProcessedException
     */
    public function cancel(array $options = []): self
    {
        if (! $this->isPending()) {
            throw new HoldAlreadyProcessedException(
                holdId: $this->id,
                currentStatus: $this->status
            );
        }

        // Release held amount
        $this->wallet->held_amount -= $this->amount;

        $this->status = 'cancelled';

        return $this;
    }

    /**
     * Check if the hold is pending.
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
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
        return $this->status === 'completed';
    }

    /**
     * Check if the hold has been cancelled.
     */
    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    /**
     * Reset the ID counter (for test cleanup).
     */
    public static function resetIdCounter(): void
    {
        self::$idCounter = 0;
    }
}
