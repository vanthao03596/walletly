<?php

declare(strict_types=1);

namespace Wallet\Exceptions;

/**
 * Thrown when a batch operation fails.
 */
class BatchOperationException extends WalletException
{
    /**
     * Create a new BatchOperationException instance.
     */
    public function __construct(
        string $message = 'Batch operation failed',
        public readonly ?int $failedIndex = null,
        public readonly ?string $operationType = null,
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }

    /**
     * Create exception for operation failure at specific index.
     */
    public static function atIndex(int $index, string $type, \Throwable $cause): self
    {
        return new self(
            message: "Batch operation failed at index {$index} ({$type}): {$cause->getMessage()}",
            failedIndex: $index,
            operationType: $type,
            previous: $cause
        );
    }

    /**
     * Create exception for exceeding max operations limit.
     */
    public static function tooManyOperations(int $count, int $max): self
    {
        return new self(
            message: "Batch operation count ({$count}) exceeds maximum allowed ({$max})"
        );
    }
}
