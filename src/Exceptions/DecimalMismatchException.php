<?php

declare(strict_types=1);

namespace Wallet\Exceptions;

/**
 * Thrown when attempting to transfer between wallets with different decimal places.
 */
class DecimalMismatchException extends WalletException
{
    /**
     * Create a new DecimalMismatchException instance.
     */
    public function __construct(
        public readonly ?int $sourceDecimals = null,
        public readonly ?int $targetDecimals = null,
        string $message = 'Decimal places mismatch between wallets',
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        if ($sourceDecimals !== null && $targetDecimals !== null) {
            $message = "Cannot transfer between wallets with different decimal places: {$sourceDecimals} -> {$targetDecimals}";
        }

        parent::__construct($message, $code, $previous);
    }
}
