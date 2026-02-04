<?php

declare(strict_types=1);

namespace Wallet\Exceptions;

use Exception;

/**
 * Base exception for all wallet-related errors.
 */
class WalletException extends Exception
{
    /**
     * Create a new WalletException instance.
     */
    public function __construct(
        string $message = 'A wallet error occurred',
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}
