<?php

declare(strict_types=1);

namespace Wallet\Operations;

use Illuminate\Support\Collection;

/**
 * Result of a batch operation execution.
 */
class BatchResult
{
    /**
     * @param  array<int, BatchOperation>  $operations
     */
    public function __construct(
        protected array $operations
    ) {}

    /**
     * Check if all operations succeeded.
     */
    public function successful(): bool
    {
        return ! $this->failed();
    }

    /**
     * Check if any operation failed.
     */
    public function failed(): bool
    {
        return collect($this->operations)->contains(
            fn (BatchOperation $op) => $op->error !== null
        );
    }

    /**
     * Get all operations.
     *
     * @return Collection<int, BatchOperation>
     */
    public function getOperations(): Collection
    {
        return collect($this->operations);
    }

    /**
     * Get only successful operations.
     *
     * @return Collection<int, BatchOperation>
     */
    public function getSuccessfulOperations(): Collection
    {
        return collect($this->operations)->filter(
            fn (BatchOperation $op) => $op->succeeded()
        );
    }

    /**
     * Get the failed operation (if any).
     */
    public function getFailedOperation(): ?BatchOperation
    {
        return collect($this->operations)->first(
            fn (BatchOperation $op) => $op->error !== null
        );
    }

    /**
     * Get the count of operations.
     */
    public function count(): int
    {
        return count($this->operations);
    }

    /**
     * Get total amount deposited.
     */
    public function getTotalDeposited(): int
    {
        return collect($this->operations)
            ->filter(fn (BatchOperation $op) => $op->isDeposit() && $op->succeeded())
            ->sum('amount');
    }

    /**
     * Get total amount withdrawn.
     */
    public function getTotalWithdrawn(): int
    {
        return collect($this->operations)
            ->filter(fn (BatchOperation $op) => $op->isWithdraw() && $op->succeeded())
            ->sum('amount');
    }

    /**
     * Get total amount transferred.
     */
    public function getTotalTransferred(): int
    {
        return collect($this->operations)
            ->filter(fn (BatchOperation $op) => $op->isTransfer() && $op->succeeded())
            ->sum('amount');
    }
}
