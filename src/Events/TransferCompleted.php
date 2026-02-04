<?php

declare(strict_types=1);

namespace Wallet\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Wallet\Models\Wallet;
use Wallet\Models\WalletTransaction;

/**
 * Event dispatched after a transfer completes.
 */
class TransferCompleted
{
    use Dispatchable, SerializesModels;

    /**
     * Create a new event instance.
     */
    public function __construct(
        public readonly Wallet $sourceWallet,
        public readonly Wallet $targetWallet,
        public readonly int $amount,
        public readonly WalletTransaction $outTransaction,
        public readonly WalletTransaction $inTransaction,
        public readonly ?WalletTransaction $feeTransaction = null
    ) {}
}
