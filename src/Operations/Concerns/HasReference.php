<?php

declare(strict_types=1);

namespace Wallet\Operations\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Trait for operations that support references to other models.
 */
trait HasReference
{
    protected ?Model $reference = null;

    protected ?string $referenceString = null;

    /**
     * Set a model reference for this operation.
     */
    public function withReference(Model $reference): static
    {
        $this->reference = $reference;

        return $this;
    }

    /**
     * Set a string reference for this operation.
     */
    public function withReferenceString(string $referenceString): static
    {
        $this->referenceString = $referenceString;

        return $this;
    }
}
