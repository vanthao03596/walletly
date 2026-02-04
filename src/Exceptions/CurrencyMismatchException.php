<?php

declare(strict_types=1);

namespace Wallet\Exceptions;

/**
 * Thrown when attempting to transfer between wallets with different currencies.
 */
class CurrencyMismatchException extends WalletException
{
    /**
     * Create a new CurrencyMismatchException instance.
     */
    public function __construct(
        public readonly ?string $sourceCurrency = null,
        public readonly ?string $targetCurrency = null,
        string $message = 'Currency mismatch between wallets',
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        if ($sourceCurrency && $targetCurrency) {
            $message = "Cannot transfer between wallets with different currencies: {$sourceCurrency} -> {$targetCurrency}";
        }

        parent::__construct($message, $code, $previous);
    }
}
