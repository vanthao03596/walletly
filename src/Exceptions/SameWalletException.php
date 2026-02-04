<?php

declare(strict_types=1);

namespace Wallet\Exceptions;

/**
 * Thrown when attempting to transfer to the same wallet.
 */
class SameWalletException extends WalletException
{
    /**
     * Create a new SameWalletException instance.
     */
    public function __construct(
        public readonly ?int $walletId = null,
        string $message = 'Cannot transfer to the same wallet',
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}
