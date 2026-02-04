<?php

declare(strict_types=1);

namespace Wallet\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Wallet\Models\Wallet;

/**
 * Factory for creating test Wallet instances.
 *
 * @extends Factory<Wallet>
 */
class WalletFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<Wallet>
     */
    protected $model = Wallet::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'default',
            'currency' => 'USD',
            'decimal_places' => 2,
            'balance' => 0,
            'held_amount' => 0,
            'meta' => null,
        ];
    }

    /**
     * Set the wallet balance.
     */
    public function withBalance(int $balance): static
    {
        return $this->state(['balance' => $balance]);
    }

    /**
     * Set the wallet currency.
     */
    public function withCurrency(string $currency): static
    {
        return $this->state(['currency' => $currency]);
    }

    /**
     * Set the decimal places.
     */
    public function withDecimalPlaces(int $places): static
    {
        return $this->state(['decimal_places' => $places]);
    }

    /**
     * Set the wallet name.
     */
    public function named(string $name): static
    {
        return $this->state(['name' => $name]);
    }

    /**
     * Set the wallet holder.
     */
    public function forHolder(Model $holder): static
    {
        return $this->state([
            'holder_type' => $holder->getMorphClass(),
            'holder_id' => $holder->getKey(),
        ]);
    }

    /**
     * Set the wallet metadata.
     *
     * @param  array<string, mixed>  $meta
     */
    public function withMeta(array $meta): static
    {
        return $this->state(['meta' => $meta]);
    }

    /**
     * Set some held amount.
     */
    public function withHeldAmount(int $amount): static
    {
        return $this->state(['held_amount' => $amount]);
    }

    /**
     * Create a wallet with a specific balance in dollars (convenience method).
     */
    public function withDollars(float $dollars): static
    {
        return $this->state([
            'balance' => (int) ($dollars * 100),
            'decimal_places' => 2,
        ]);
    }

    /**
     * Create a EUR wallet.
     */
    public function eur(): static
    {
        return $this->state(['currency' => 'EUR']);
    }

    /**
     * Create a GBP wallet.
     */
    public function gbp(): static
    {
        return $this->state(['currency' => 'GBP']);
    }

    /**
     * Create a wallet for crypto (8 decimal places).
     */
    public function crypto(string $currency = 'BTC'): static
    {
        return $this->state([
            'currency' => $currency,
            'decimal_places' => 8,
        ]);
    }
}
