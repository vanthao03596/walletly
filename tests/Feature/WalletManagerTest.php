<?php

declare(strict_types=1);

namespace Wallet\Tests\Feature;

use Wallet\Exceptions\WalletNotFoundException;
use Wallet\Models\Wallet;
use Wallet\Operations\BatchOperationBuilder;
use Wallet\Tests\TestCase;

class WalletManagerTest extends TestCase
{
    // =========================================================================
    // of() Method Tests
    // =========================================================================

    public function test_of_returns_existing_wallet(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('main', ['balance' => 5000]);

        $manager = new \Wallet\WalletManager([
            'default' => ['name' => 'main'],
            'auto_create_default' => false,
        ]);

        $retrieved = $manager->of($user, 'main');

        $this->assertEquals($wallet->id, $retrieved->id);
    }

    public function test_of_creates_default_wallet_when_configured(): void
    {
        $user = $this->createUser();

        $manager = new \Wallet\WalletManager([
            'default' => ['name' => 'default', 'currency' => 'USD', 'decimal_places' => 2],
            'auto_create_default' => true,
        ]);

        $wallet = $manager->of($user, 'default');

        $this->assertInstanceOf(Wallet::class, $wallet);
        $this->assertEquals('default', $wallet->name);
        $this->assertEquals('USD', $wallet->currency);
    }

    public function test_of_throws_for_non_default_wallet_not_found(): void
    {
        $user = $this->createUser();

        $manager = new \Wallet\WalletManager([
            'default' => ['name' => 'default'],
            'auto_create_default' => true,
        ]);

        $this->expectException(WalletNotFoundException::class);

        $manager->of($user, 'bonus');
    }

    // =========================================================================
    // createWallet() Tests
    // =========================================================================

    public function test_create_wallet_with_defaults(): void
    {
        $user = $this->createUser();

        $manager = new \Wallet\WalletManager([
            'default' => ['currency' => 'USD', 'decimal_places' => 2],
        ]);

        $wallet = $manager->createWallet($user, 'savings');

        $this->assertEquals('savings', $wallet->name);
        $this->assertEquals('USD', $wallet->currency);
        $this->assertEquals(2, $wallet->decimal_places);
        $this->assertEquals(0, $wallet->balance);
    }

    public function test_create_wallet_with_custom_currency(): void
    {
        $user = $this->createUser();

        $manager = new \Wallet\WalletManager([]);

        $wallet = $manager->createWallet($user, 'euro', ['currency' => 'EUR']);

        $this->assertEquals('EUR', $wallet->currency);
    }

    public function test_create_wallet_with_custom_decimal_places(): void
    {
        $user = $this->createUser();

        $manager = new \Wallet\WalletManager([]);

        $wallet = $manager->createWallet($user, 'crypto', ['decimal_places' => 8]);

        $this->assertEquals(8, $wallet->decimal_places);
    }

    public function test_create_wallet_with_initial_balance(): void
    {
        $user = $this->createUser();

        $manager = new \Wallet\WalletManager([]);

        $wallet = $manager->createWallet($user, 'bonus', ['balance' => 10000]);

        $this->assertEquals(10000, $wallet->balance);
    }

    /**
     * @group meta
     */
    public function test_create_wallet_with_meta(): void
    {
        $user = $this->createUser();

        $manager = new \Wallet\WalletManager([]);

        $wallet = $manager->createWallet($user, 'premium', [
            'meta' => ['tier' => 'gold', 'limit' => 100000],
        ]);

        $this->assertEquals(['tier' => 'gold', 'limit' => 100000], $wallet->meta);
    }

    // =========================================================================
    // batch() Tests
    // =========================================================================

    public function test_batch_returns_batch_builder(): void
    {
        $manager = new \Wallet\WalletManager([]);

        $batch = $manager->batch();

        $this->assertInstanceOf(BatchOperationBuilder::class, $batch);
    }

    // =========================================================================
    // getConfig() Tests
    // =========================================================================

    public function test_get_config_returns_value(): void
    {
        $manager = new \Wallet\WalletManager([
            'default' => ['currency' => 'USD'],
            'batch' => ['max_operations' => 50],
        ]);

        $this->assertEquals('USD', $manager->getConfig('default.currency'));
        $this->assertEquals(50, $manager->getConfig('batch.max_operations'));
    }

    public function test_get_config_returns_default_for_missing(): void
    {
        $manager = new \Wallet\WalletManager([]);

        $value = $manager->getConfig('nonexistent.key', 'fallback');

        $this->assertEquals('fallback', $value);
    }

    // =========================================================================
    // Wallet Holder Association Tests
    // =========================================================================

    public function test_wallet_correctly_associates_with_holder(): void
    {
        $user = $this->createUser();

        $manager = new \Wallet\WalletManager([]);
        $wallet = $manager->createWallet($user, 'test');

        $this->assertEquals($user->getMorphClass(), $wallet->holder_type);
        $this->assertEquals($user->id, $wallet->holder_id);
    }

    public function test_multiple_wallets_for_same_holder(): void
    {
        $user = $this->createUser();

        $manager = new \Wallet\WalletManager([]);
        $wallet1 = $manager->createWallet($user, 'main');
        $wallet2 = $manager->createWallet($user, 'savings');
        $wallet3 = $manager->createWallet($user, 'bonus');

        $this->assertEquals(3, Wallet::where('holder_id', $user->id)->count());
    }

    // =========================================================================
    // Held Amount Initialization Tests
    // =========================================================================

    public function test_new_wallet_has_zero_held_amount(): void
    {
        $user = $this->createUser();

        $manager = new \Wallet\WalletManager([]);
        $wallet = $manager->createWallet($user, 'test', ['balance' => 10000]);

        $this->assertEquals(0, $wallet->held_amount);
    }
}
