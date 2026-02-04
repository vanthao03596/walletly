<?php

declare(strict_types=1);

namespace Wallet\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Wallet\Models\Wallet;

/**
 * Event dispatched when a new wallet is created.
 */
class WalletCreated
{
    use Dispatchable, SerializesModels;

    /**
     * Create a new event instance.
     */
    public function __construct(
        public readonly Wallet $wallet,
        public readonly ?int $performedBy = null
    ) {}
}
