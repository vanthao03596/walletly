<?php

declare(strict_types=1);

namespace Wallet\Exceptions;

/**
 * Thrown when a requested hold does not exist.
 */
class HoldNotFoundException extends HoldException
{
    /**
     * Create a new HoldNotFoundException instance.
     */
    public function __construct(
        ?int $holdId = null,
        string $message = 'Hold not found',
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        if ($holdId !== null) {
            $message = "Hold with ID {$holdId} not found";
        }

        parent::__construct($message, $holdId, $code, $previous);
    }
}
