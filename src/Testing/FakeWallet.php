<?php

declare(strict_types=1);

namespace Wallet\Testing;

/**
 * In-memory wallet for testing without database.
 */
class FakeWallet
{
    public int $id;

    public int $balance;

    public int $held_amount;

    public string $currency;

    public int $decimal_places;

    public string $name;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $meta;

    public ?string $holder_type;

    public ?int $holder_id;

    /**
     * Create a new fake wallet.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(array $attributes = [])
    {
        $this->id = $attributes['id'] ?? 1;
        $this->balance = $attributes['balance'] ?? 0;
        $this->held_amount = $attributes['held_amount'] ?? 0;
        $this->currency = $attributes['currency'] ?? 'USD';
        $this->decimal_places = $attributes['decimal_places'] ?? 2;
        $this->name = $attributes['name'] ?? 'default';
        $this->meta = $attributes['meta'] ?? null;
        $this->holder_type = $attributes['holder_type'] ?? null;
        $this->holder_id = $attributes['holder_id'] ?? null;
    }

    /**
     * Get the current balance.
     */
    public function getBalance(): int
    {
        return $this->balance;
    }

    /**
     * Get the held amount.
     */
    public function getHeldAmount(): int
    {
        return $this->held_amount;
    }

    /**
     * Get the available balance (balance - held).
     */
    public function getAvailableBalance(): int
    {
        return $this->balance - $this->held_amount;
    }

    /**
     * Get the balance as a formatted decimal string.
     */
    public function getBalanceFloat(): string
    {
        return number_format(
            $this->balance / (10 ** $this->decimal_places),
            $this->decimal_places,
            '.',
            ''
        );
    }

    /**
     * Check if wallet can withdraw the given amount.
     */
    public function canWithdraw(int $amount, bool $ignoreHolds = false): bool
    {
        $available = $ignoreHolds ? $this->balance : $this->getAvailableBalance();

        return $available >= $amount;
    }
}
