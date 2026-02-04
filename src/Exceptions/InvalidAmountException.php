<?php

declare(strict_types=1);

namespace Wallet\Exceptions;

/**
 * Thrown when an invalid amount is provided for a wallet operation.
 */
class InvalidAmountException extends WalletException
{
    /**
     * Create a new InvalidAmountException instance.
     */
    public function __construct(
        string $message = 'Invalid amount provided',
        public readonly ?int $amount = null,
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }

    /**
     * Create exception for non-positive amount.
     */
    public static function notPositive(int $amount, string $operation = 'operation'): self
    {
        return new self(
            message: "Amount must be positive for {$operation}. Got: {$amount}",
            amount: $amount
        );
    }

    /**
     * Create exception for negative amount.
     */
    public static function negative(int $amount): self
    {
        return new self(
            message: "Amount cannot be negative. Got: {$amount}",
            amount: $amount
        );
    }
}
