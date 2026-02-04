<?php

declare(strict_types=1);

namespace Wallet\Operations\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Trait for operations that track who performed them.
 */
trait HasPerformedBy
{
    protected ?int $performedBy = null;

    /**
     * Set who performed this operation.
     */
    public function performedBy(Model|int $performer): static
    {
        $this->performedBy = $performer instanceof Model
            ? (int) $performer->getKey()
            : $performer;

        return $this;
    }
}
