<?php

declare(strict_types=1);

namespace Wallet\Operations;

use Wallet\Models\WalletTransaction;

/**
 * Result of a transfer operation.
 */
class TransferResult
{
    /**
     * Create a new transfer result.
     */
    public function __construct(
        public readonly WalletTransaction $outTransaction,
        public readonly WalletTransaction $inTransaction,
        public readonly ?WalletTransaction $feeTransaction = null
    ) {}

    /**
     * Check if the transfer included a fee.
     */
    public function hasFee(): bool
    {
        return $this->feeTransaction !== null;
    }

    /**
     * Get the transfer amount (excluding fee).
     */
    public function getAmount(): int
    {
        return $this->inTransaction->amount;
    }

    /**
     * Get the fee amount.
     */
    public function getFee(): int
    {
        return $this->feeTransaction?->amount ?? 0;
    }

    /**
     * Get the total deducted from source (amount + fee).
     */
    public function getTotalDeducted(): int
    {
        return $this->outTransaction->amount;
    }
}
