<?php

declare(strict_types=1);

namespace Wallet\Exceptions;

/**
 * Thrown when attempting to confirm or cancel an already processed hold.
 */
class HoldAlreadyProcessedException extends HoldException
{
    /**
     * Create a new HoldAlreadyProcessedException instance.
     */
    public function __construct(
        ?int $holdId = null,
        public readonly ?string $currentStatus = null,
        string $message = 'Hold has already been processed',
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        if ($holdId !== null && $currentStatus !== null) {
            $message = "Hold {$holdId} has already been {$currentStatus}";
        }

        parent::__construct($message, $holdId, $code, $previous);
    }
}
