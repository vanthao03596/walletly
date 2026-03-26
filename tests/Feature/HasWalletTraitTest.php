<?php

declare(strict_types=1);

namespace Wallet\Tests\Feature;

use Illuminate\Support\Facades\Event;
use Wallet\Events\WalletCreated;
use Wallet\Exceptions\WalletNotFoundException;
use Wallet\Models\Wallet;
use Wallet\Tests\TestCase;

class HasWalletTraitTest extends TestCase
{
    // =========================================================================
    // Wallet Creation Tests
    // =========================================================================

    public function test_create_wallet_creates_wallet_for_holder(): void
    {
        $user = $this->createUser();

        $wallet = $user->createWallet('savings');

        $this->assertInstanceOf(Wallet::class, $wallet);
        $this->assertEquals('savings', $wallet->name);
        $this->assertEquals($user->id, $wallet->holder_id);
    }

    public function test_create_wallet_fires_wallet_created_event(): void
    {
        Event::fake([WalletCreated::class]);

        $user = $this->createUser();
        $user->createWallet('main');

        Event::assertDispatched(WalletCreated::class, function ($event) use ($user) {
            return $event->wallet->holder_id === $user->id;
        });
    }

    public function test_create_wallet_with_options(): void
    {
        $user = $this->createUser();

        $wallet = $user->createWallet('premium', [
            'currency' => 'EUR',
            'decimal_places' => 4,
            'balance' => 50000,
        ]);

        $this->assertEquals('EUR', $wallet->currency);
        $this->assertEquals(4, $wallet->decimal_places);
        $this->assertEquals(50000, $wallet->balance);
    }

    /**
     * @group meta
     */
    public function test_create_wallet_with_meta(): void
    {
        $user = $this->createUser();

        $wallet = $user->createWallet('premium', [
            'meta' => ['subscription' => 'gold', 'features' => ['priority', 'support']],
        ]);

        $this->assertEquals(['subscription' => 'gold', 'features' => ['priority', 'support']], $wallet->meta);
    }

    // =========================================================================
    // Wallet Retrieval Tests
    // =========================================================================

    public function test_get_wallet_returns_existing_wallet(): void
    {
        $user = $this->createUser();
        $created = $user->createWallet('main', ['balance' => 10000]);

        $retrieved = $user->getWallet('main');

        $this->assertEquals($created->id, $retrieved->id);
    }

    public function test_get_wallet_auto_creates_default(): void
    {
        $user = $this->createUser();

        // Default wallet auto-created when config allows
        $wallet = $user->getWallet('default');

        $this->assertInstanceOf(Wallet::class, $wallet);
        $this->assertEquals('default', $wallet->name);
    }

    public function test_get_wallet_throws_for_non_existent(): void
    {
        $user = $this->createUser();

        $this->expectException(WalletNotFoundException::class);

        $user->getWallet('nonexistent');
    }

    public function test_get_or_create_wallet_creates_if_missing(): void
    {
        $user = $this->createUser();

        $wallet = $user->getOrCreateWallet('new_wallet', ['balance' => 5000]);

        $this->assertEquals('new_wallet', $wallet->name);
        $this->assertEquals(5000, $wallet->balance);
    }

    public function test_get_or_create_wallet_returns_existing(): void
    {
        $user = $this->createUser();
        $existing = $user->createWallet('existing', ['balance' => 10000]);

        $wallet = $user->getOrCreateWallet('existing', ['balance' => 99999]);

        $this->assertEquals($existing->id, $wallet->id);
        $this->assertEquals(10000, $wallet->balance); // Original balance preserved
    }

    // =========================================================================
    // Wallet Check Tests
    // =========================================================================

    public function test_has_wallet_returns_true_when_exists(): void
    {
        $user = $this->createUser();
        $user->createWallet('main');

        $this->assertTrue($user->hasWallet('main'));
    }

    public function test_has_wallet_returns_false_when_missing(): void
    {
        $user = $this->createUser();

        $this->assertFalse($user->hasWallet('missing'));
    }

    // =========================================================================
    // Multiple Wallets Tests
    // =========================================================================

    public function test_get_wallets_returns_all_wallets(): void
    {
        $user = $this->createUser();
        $user->createWallet('main', ['balance' => 10000]);
        $user->createWallet('savings', ['balance' => 5000]);
        $user->createWallet('bonus', ['balance' => 1000]);

        $wallets = $user->getWallets();

        $this->assertCount(3, $wallets);
    }

    public function test_get_wallets_filters_by_currency(): void
    {
        $user = $this->createUser();
        $user->createWallet('usd1', ['currency' => 'USD']);
        $user->createWallet('usd2', ['currency' => 'USD']);
        $user->createWallet('eur1', ['currency' => 'EUR']);

        $usdWallets = $user->getWallets('USD');

        $this->assertCount(2, $usdWallets);
        $this->assertTrue($usdWallets->every(fn ($w) => $w->currency === 'USD'));
    }

    public function test_wallets_relationship_returns_morph_many(): void
    {
        $user = $this->createUser();
        $user->createWallet('main');
        $user->createWallet('savings');

        $wallets = $user->wallets;

        $this->assertCount(2, $wallets);
        $this->assertInstanceOf(Wallet::class, $wallets->first());
    }

    // =========================================================================
    // Total Balance Tests
    // =========================================================================

    public function test_get_total_balance_sums_all_wallets(): void
    {
        $user = $this->createUser();
        $user->createWallet('main', ['balance' => 10000, 'currency' => 'USD']);
        $user->createWallet('savings', ['balance' => 5000, 'currency' => 'USD']);
        $user->createWallet('bonus', ['balance' => 2000, 'currency' => 'USD']);

        $total = $user->getTotalBalance();

        $this->assertEquals(17000, $total);
    }

    public function test_get_total_balance_filters_by_currency(): void
    {
        $user = $this->createUser();
        $user->createWallet('usd', ['balance' => 10000, 'currency' => 'USD']);
        $user->createWallet('eur', ['balance' => 5000, 'currency' => 'EUR']);

        $usdTotal = $user->getTotalBalance('USD');

        $this->assertEquals(10000, $usdTotal);
    }

    public function test_get_total_available_balance_excludes_held(): void
    {
        $user = $this->createUser();
        $wallet1 = $user->createWallet('main', ['balance' => 10000]);
        $wallet2 = $user->createWallet('savings', ['balance' => 5000]);

        // Create holds
        $wallet1->hold(3000)->execute();
        $wallet2->hold(1000)->execute();

        // Total: 15000, Held: 4000, Available: 11000
        $available = $user->getTotalAvailableBalance();

        $this->assertEquals(11000, $available);
    }

    // =========================================================================
    // Holder Type Tests
    // =========================================================================

    public function test_wallet_stores_correct_holder_type(): void
    {
        $user = $this->createUser();

        $wallet = $user->createWallet('main');

        $this->assertEquals($user->getMorphClass(), $wallet->holder_type);
    }

    public function test_wallet_stores_correct_holder_id(): void
    {
        $user = $this->createUser();

        $wallet = $user->createWallet('main');

        $this->assertEquals($user->id, $wallet->holder_id);
    }

    // =========================================================================
    // Performed By Tests
    // =========================================================================

    public function test_create_wallet_with_performed_by(): void
    {
        Event::fake([WalletCreated::class]);

        $user = $this->createUser();
        $user->createWallet('main', ['performed_by' => 99]);

        Event::assertDispatched(WalletCreated::class, function ($event) {
            return $event->performedBy === 99;
        });
    }
}
