<?php

declare(strict_types=1);

namespace Wallet\Operations\Concerns;

/**
 * Trait for operations that support descriptions.
 */
trait HasDescription
{
    protected ?string $description = null;

    /**
     * Set a description for this operation.
     */
    public function withDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }
}
