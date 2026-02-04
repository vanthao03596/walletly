<?php

declare(strict_types=1);

namespace Wallet\Operations;

/**
 * Result of a batch operation.
 * Full implementation will be added in Phase 5.
 *
 * @template TOperation
 */
class BatchResult
{
    /**
     * Create a new BatchResult instance.
     *
     * @param  array<TOperation>  $operations
     */
    public function __construct(
        protected array $operations = []
    ) {}

    /**
     * Check if all operations succeeded.
     */
    public function successful(): bool
    {
        return true;
    }
}
