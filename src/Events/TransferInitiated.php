<?php

declare(strict_types=1);

namespace Wallet\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Wallet\Models\Wallet;

/**
 * Event dispatched before a transfer executes.
 */
class TransferInitiated
{
    use Dispatchable, SerializesModels;

    /**
     * Create a new event instance.
     */
    public function __construct(
        public readonly Wallet $sourceWallet,
        public readonly Wallet $targetWallet,
        public readonly int $amount,
        public readonly int $fee = 0
    ) {}
}
