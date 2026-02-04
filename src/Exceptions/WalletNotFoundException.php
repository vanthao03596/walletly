<?php

declare(strict_types=1);

namespace Wallet\Exceptions;

/**
 * Thrown when a requested wallet does not exist.
 */
class WalletNotFoundException extends WalletException
{
    /**
     * Create a new WalletNotFoundException instance.
     */
    public function __construct(
        string $message = 'Wallet not found',
        public readonly ?string $walletName = null,
        public readonly ?string $holderType = null,
        public readonly ?int $holderId = null,
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }

    /**
     * Create exception for holder.
     */
    public static function forHolder(string $holderType, int $holderId, string $name = 'default'): self
    {
        return new self(
            message: "Wallet '{$name}' not found for {$holderType}:{$holderId}",
            walletName: $name,
            holderType: $holderType,
            holderId: $holderId
        );
    }
}
