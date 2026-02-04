<?php

declare(strict_types=1);

namespace Wallet\Exceptions;

use DateTimeInterface;

/**
 * Thrown when attempting to confirm an expired hold.
 */
class HoldExpiredException extends HoldException
{
    /**
     * Create a new HoldExpiredException instance.
     */
    public function __construct(
        ?int $holdId = null,
        public readonly ?DateTimeInterface $expiredAt = null,
        string $message = 'Hold has expired',
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        if ($holdId !== null) {
            $message = "Hold {$holdId} has expired and cannot be confirmed";
        }

        parent::__construct($message, $holdId, $code, $previous);
    }
}
