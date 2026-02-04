<?php

declare(strict_types=1);

namespace Wallet\Operations;

/**
 * Builder for batch wallet operations.
 * Full implementation will be added in Phase 5.
 */
class BatchOperationBuilder
{
    /**
     * Execute all queued operations.
     * Implementation will be added in Phase 5.
     *
     * @return BatchResult<BatchOperation>
     */
    public function execute(): BatchResult
    {
        return new BatchResult([]);
    }
}
