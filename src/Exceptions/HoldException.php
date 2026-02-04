<?php

declare(strict_types=1);

namespace Wallet\Exceptions;

/**
 * Base exception for hold-related errors.
 */
class HoldException extends WalletException
{
    /**
     * Create a new HoldException instance.
     */
    public function __construct(
        string $message = 'A hold error occurred',
        public readonly ?int $holdId = null,
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}
