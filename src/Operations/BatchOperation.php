<?php

declare(strict_types=1);

namespace Wallet\Operations;

use Illuminate\Database\Eloquent\Model;
use Wallet\Models\Wallet;
use Wallet\Models\WalletTransaction;

/**
 * Data transfer object for a single batch operation.
 */
class BatchOperation
{
    /**
     * Create a new batch operation.
     *
     * @param  array<string, mixed>|null  $meta
     */
    public function __construct(
        public readonly string $type,
        public readonly Wallet $wallet,
        public readonly int $amount,
        public readonly ?Wallet $targetWallet = null,
        public readonly ?array $meta = null,
        public readonly ?Model $reference = null,
        public readonly ?string $referenceString = null,
        public readonly ?string $description = null,
        public readonly ?int $performedBy = null,
        public ?WalletTransaction $transaction = null,
        public ?\Throwable $error = null,
    ) {}

    /**
     * Check if operation succeeded.
     */
    public function succeeded(): bool
    {
        return $this->transaction !== null && $this->error === null;
    }

    /**
     * Check if operation failed.
     */
    public function failed(): bool
    {
        return $this->error !== null;
    }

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
}
