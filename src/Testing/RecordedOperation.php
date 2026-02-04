<?php

declare(strict_types=1);

namespace Wallet\Testing;

use Illuminate\Database\Eloquent\Model;

/**
 * Records an operation performed in fake mode for assertions.
 */
class RecordedOperation
{
    /**
     * Create a new recorded operation.
     *
     * @param  array<string, mixed>|null  $meta
     */
    public function __construct(
        public readonly string $type,
        public readonly FakeWallet $wallet,
        public readonly int $amount,
        public readonly ?FakeWallet $targetWallet = null,
        public readonly ?array $meta = null,
        public readonly ?Model $reference = null,
        public readonly ?string $referenceString = null,
        public readonly ?string $description = null,
        public readonly ?int $performedBy = null,
        public readonly ?FakeHold $hold = null,
    ) {}

    /**
     * Check if this is a deposit operation.
     */
    public function isDeposit(): bool
    {
        return $this->type === 'deposit';
    }

    /**
     * Check if this is a withdraw operation.
     */
    public function isWithdraw(): bool
    {
        return $this->type === 'withdraw';
    }

    /**
     * Check if this is a transfer operation.
     */
    public function isTransfer(): bool
    {
        return $this->type === 'transfer';
    }

    /**
     * Check if this is a hold operation.
     */
    public function isHold(): bool
    {
        return $this->type === 'hold';
    }
}
