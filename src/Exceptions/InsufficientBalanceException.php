<?php

declare(strict_types=1);

namespace Wallet\Exceptions;

/**
 * Thrown when wallet has insufficient balance for an operation.
 */
class InsufficientBalanceException extends WalletException
{
    /**
     * Create a new InsufficientBalanceException instance.
     */
    public function __construct(
        string $message = 'Insufficient wallet balance',
        public readonly ?int $walletId = null,
        public readonly ?int $requestedAmount = null,
        public readonly ?int $availableBalance = null,
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }

    /**
     * Create exception with context.
     */
    public static function forWallet(int $walletId, int $requested, int $available): self
    {
        return new self(
            message: "Insufficient balance. Wallet: {$walletId}, Requested: {$requested}, Available: {$available}",
            walletId: $walletId,
            requestedAmount: $requested,
            availableBalance: $available
        );
    }
}
