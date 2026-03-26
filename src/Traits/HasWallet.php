<?php

declare(strict_types=1);

namespace Wallet\Traits;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Wallet\Events\WalletCreated;
use Wallet\Exceptions\WalletNotFoundException;
use Wallet\Models\Wallet;

/**
 * Trait for models that can have wallets.
 *
 * @mixin \Illuminate\Database\Eloquent\Model
 */
trait HasWallet
{
    /**
     * Get all wallets for this holder.
     *
     * @return MorphMany<Wallet, $this>
     */
    public function wallets(): MorphMany
    {
        return $this->morphMany(Wallet::class, 'holder');
    }

    /**
     * Get a wallet by name. Auto-creates default wallet if configured.
     *
     * @throws WalletNotFoundException
     */
    public function getWallet(string $name = 'default'): Wallet
    {
        /** @var Wallet|null $wallet */
        $wallet = $this->wallets()->where('name', $name)->first();

        if ($wallet) {
            return $wallet;
        }

        // Auto-create default wallet if configured
        $defaultName = config('wallet.default.name', 'default');
        if ($name === $defaultName && config('wallet.auto_create_default', true)) {
            return $this->createWallet($name);
        }

        throw new WalletNotFoundException(
            "Wallet '{$name}' not found for this holder"
        );
    }

    /**
     * Get or create a wallet by name.
     *
     * @param  array<string, mixed>  $options
     */
    public function getOrCreateWallet(string $name = 'default', array $options = []): Wallet
    {
        /** @var Wallet $wallet */
        $wallet = $this->wallets()->firstOrCreate(
            ['name' => $name],
            [
                'currency' => $options['currency'] ?? config('wallet.default.currency', 'USD'),
                'decimal_places' => $options['decimal_places'] ?? config('wallet.default.decimal_places', 2),
                'meta' => $options['meta'] ?? null,
            ]
        );

        if ($wallet->wasRecentlyCreated) {
            event(new WalletCreated($wallet, $options['performed_by'] ?? null));

            // Create auditable initial deposit if non-zero balance requested
            $initialBalance = $options['balance'] ?? 0;
            if ($initialBalance > 0) {
                $wallet->deposit($initialBalance)
                    ->withDescription('Initial balance')
                    ->execute();
                $wallet->refresh();
            }
        }

        return $wallet;
    }

    /**
     * Create a new wallet.
     *
     * @param  array<string, mixed>  $options
     */
    public function createWallet(string $name = 'default', array $options = []): Wallet
    {
        /** @var Wallet $wallet */
        $wallet = $this->wallets()->create([
            'name' => $name,
            'currency' => $options['currency'] ?? config('wallet.default.currency', 'USD'),
            'decimal_places' => $options['decimal_places'] ?? config('wallet.default.decimal_places', 2),
            'meta' => $options['meta'] ?? null,
        ]);

        // Fire event
        event(new WalletCreated($wallet, $options['performed_by'] ?? null));

        // Create auditable initial deposit if non-zero balance requested
        $initialBalance = $options['balance'] ?? 0;
        if ($initialBalance > 0) {
            $wallet->deposit($initialBalance)
                ->withDescription('Initial balance')
                ->execute();
            $wallet->refresh();
        }

        return $wallet;
    }

    /**
     * Check if holder has a wallet with given name.
     */
    public function hasWallet(string $name = 'default'): bool
    {
        return $this->wallets()->where('name', $name)->exists();
    }

    /**
     * Get all wallets, optionally filtered by currency.
     *
     * @return Collection<int, Wallet>
     */
    public function getWallets(?string $currency = null): Collection
    {
        $query = $this->wallets();

        if ($currency !== null) {
            $query->where('currency', $currency);
        }

        return $query->get();
    }

    /**
     * Get total balance across all wallets (same currency only).
     */
    public function getTotalBalance(?string $currency = null): int
    {
        $query = $this->wallets();

        if ($currency !== null) {
            $query->where('currency', $currency);
        }

        return (int) $query->sum('balance');
    }

    /**
     * Get total available balance across all wallets (same currency only).
     */
    public function getTotalAvailableBalance(?string $currency = null): int
    {
        $query = $this->wallets();

        if ($currency !== null) {
            $query->where('currency', $currency);
        }

        return (int) $query->selectRaw('SUM(balance - held_amount) as available')
            ->value('available');
    }
}
