<?php

declare(strict_types=1);

namespace Wallet\Operations;

use Wallet\Models\Wallet;

/**
 * Represents a single operation in a batch.
 * Full implementation will be added in Phase 5.
 */
class BatchOperation
{
    /**
     * Create a new BatchOperation instance.
     */
    public function __construct(
        public readonly string $type,
        public readonly Wallet $wallet,
        public readonly int $amount,
    ) {}
}
