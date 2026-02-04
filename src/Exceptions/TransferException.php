<?php

declare(strict_types=1);

namespace Wallet\Exceptions;

/**
 * Thrown when a transfer operation fails.
 */
class TransferException extends WalletException
{
    /**
     * Create a new TransferException instance.
     */
    public function __construct(
        string $message = 'Transfer operation failed',
        public readonly ?int $sourceWalletId = null,
        public readonly ?int $targetWalletId = null,
        public readonly ?int $amount = null,
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }

    /**
     * Create exception for missing target.
     */
    public static function missingTarget(): self
    {
        return new self(message: 'Target wallet not specified for transfer');
    }
}
