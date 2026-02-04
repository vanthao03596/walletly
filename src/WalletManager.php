<?php

declare(strict_types=1);

namespace Wallet;

use Illuminate\Database\Eloquent\Model;
use Wallet\Models\Wallet as WalletModel;
use Wallet\Testing\FakeWalletManager;

class WalletManager
{
    /**
     * The fake wallet manager instance for testing.
     */
    protected static ?FakeWalletManager $fakeManager = null;

    /**
     * Create a new WalletManager instance.
     *
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        protected array $config = []
    ) {}

    /**
     * Get or create a wallet for the given holder.
     */
    public function of(Model $holder, string $name = 'default'): WalletModel
    {
        $wallet = WalletModel::query()
            ->where('holder_type', $holder->getMorphClass())
            ->where('holder_id', $holder->getKey())
            ->where('name', $name)
            ->first();

        if ($wallet) {
            return $wallet;
        }

        // Auto-create default wallet if configured
        if ($name === ($this->config['default']['name'] ?? 'default')
            && ($this->config['auto_create_default'] ?? true)) {
            return $this->createWallet($holder, $name);
        }

        throw new Exceptions\WalletNotFoundException(
            "Wallet '{$name}' not found for holder"
        );
    }

    /**
     * Create a new wallet for the holder.
     *
     * @param  array<string, mixed>  $options
     */
    public function createWallet(Model $holder, string $name = 'default', array $options = []): WalletModel
    {
        return WalletModel::create([
            'holder_type' => $holder->getMorphClass(),
            'holder_id' => $holder->getKey(),
            'name' => $name,
            'currency' => $options['currency'] ?? $this->config['default']['currency'] ?? 'USD',
            'decimal_places' => $options['decimal_places'] ?? $this->config['default']['decimal_places'] ?? 2,
            'balance' => $options['balance'] ?? 0,
            'held_amount' => 0,
            'meta' => $options['meta'] ?? null,
        ]);
    }

    /**
     * Create a batch operation builder.
     * Implementation will be added in Phase 5.
     */
    public function batch(): Operations\BatchOperationBuilder
    {
        return new Operations\BatchOperationBuilder;
    }

    /**
     * Enable fake mode for testing.
     */
    public static function fake(): FakeWalletManager
    {
        static::$fakeManager = new FakeWalletManager;

        return static::$fakeManager;
    }

    /**
     * Reset fake mode.
     */
    public static function resetFake(): void
    {
        static::$fakeManager = null;
    }

    /**
     * Check if fake mode is enabled.
     */
    public static function isFake(): bool
    {
        return static::$fakeManager !== null;
    }

    /**
     * Get the fake manager instance.
     */
    public static function getFakeManager(): ?FakeWalletManager
    {
        return static::$fakeManager;
    }

    /**
     * Get configuration value.
     */
    public function getConfig(string $key, mixed $default = null): mixed
    {
        return data_get($this->config, $key, $default);
    }
}
