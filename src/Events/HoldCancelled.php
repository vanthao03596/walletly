<?php

declare(strict_types=1);

namespace Wallet\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Wallet\Models\PendingTransaction;
use Wallet\Models\Wallet;
use Wallet\Models\WalletTransaction;

/**
 * Event dispatched when a hold is cancelled.
 */
class HoldCancelled
{
    use Dispatchable, SerializesModels;

    /**
     * Create a new event instance.
     */
    public function __construct(
        public readonly Wallet $wallet,
        public readonly PendingTransaction $hold,
        public readonly WalletTransaction $cancelTransaction
    ) {}
}
