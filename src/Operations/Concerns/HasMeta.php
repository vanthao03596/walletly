<?php

declare(strict_types=1);

namespace Wallet\Operations\Concerns;

/**
 * Trait for operations that support metadata.
 */
trait HasMeta
{
    /**
     * @var array<string, mixed>|null
     */
    protected ?array $meta = null;

    /**
     * Set metadata for the operation.
     *
     * @param  array<string, mixed>  $meta
     */
    public function withMeta(array $meta): static
    {
        $this->meta = $meta;

        return $this;
    }

    /**
     * Merge additional metadata.
     *
     * @param  array<string, mixed>  $meta
     */
    public function mergeMeta(array $meta): static
    {
        $this->meta = array_merge($this->meta ?? [], $meta);

        return $this;
    }
}
