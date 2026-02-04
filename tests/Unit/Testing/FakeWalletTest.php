<?php

declare(strict_types=1);

namespace Wallet\Tests\Unit\Testing;

use PHPUnit\Framework\TestCase;
use Wallet\Testing\FakeWallet;

/**
 * Unit tests for FakeWallet.
 * Tests constructor defaults, balance methods, and canWithdraw checks.
 */
class FakeWalletTest extends TestCase
{
    // =========================================================================
    // Constructor Defaults
    // =========================================================================

    public function test_constructor_sets_default_values(): void
    {
        $wallet = new FakeWallet;

        $this->assertSame(1, $wallet->id);
        $this->assertSame(0, $wallet->balance);
        $this->assertSame(0, $wallet->held_amount);
        $this->assertSame('USD', $wallet->currency);
        $this->assertSame(2, $wallet->decimal_places);
        $this->assertSame('default', $wallet->name);
    }

    public function test_id_defaults_to_one(): void
    {
        $wallet = new FakeWallet;

        $this->assertSame(1, $wallet->id);
    }

    public function test_balance_defaults_to_zero(): void
    {
        $wallet = new FakeWallet;

        $this->assertSame(0, $wallet->balance);
    }

    public function test_held_amount_defaults_to_zero(): void
    {
        $wallet = new FakeWallet;

        $this->assertSame(0, $wallet->held_amount);
    }

    public function test_currency_defaults_to_usd(): void
    {
        $wallet = new FakeWallet;

        $this->assertSame('USD', $wallet->currency);
    }

    public function test_decimal_places_defaults_to_two(): void
    {
        $wallet = new FakeWallet;

        $this->assertSame(2, $wallet->decimal_places);
    }

    // =========================================================================
    // Constructor With Custom Attributes
    // =========================================================================

    public function test_constructor_accepts_custom_id(): void
    {
        $wallet = new FakeWallet(['id' => 42]);

        $this->assertSame(42, $wallet->id);
    }

    public function test_constructor_accepts_custom_balance(): void
    {
        $wallet = new FakeWallet(['balance' => 10000]);

        $this->assertSame(10000, $wallet->balance);
    }

    public function test_constructor_accepts_custom_held_amount(): void
    {
        $wallet = new FakeWallet(['held_amount' => 2000]);

        $this->assertSame(2000, $wallet->held_amount);
    }

    public function test_constructor_accepts_custom_currency(): void
    {
        $wallet = new FakeWallet(['currency' => 'EUR']);

        $this->assertSame('EUR', $wallet->currency);
    }

    public function test_constructor_accepts_custom_decimal_places(): void
    {
        $wallet = new FakeWallet(['decimal_places' => 3]);

        $this->assertSame(3, $wallet->decimal_places);
    }

    public function test_constructor_accepts_custom_name(): void
    {
        $wallet = new FakeWallet(['name' => 'bonus']);

        $this->assertSame('bonus', $wallet->name);
    }

    public function test_constructor_accepts_custom_meta(): void
    {
        $wallet = new FakeWallet(['meta' => ['key' => 'value']]);

        $this->assertSame(['key' => 'value'], $wallet->meta);
    }

    public function test_constructor_accepts_all_custom_attributes(): void
    {
        $wallet = new FakeWallet([
            'id' => 5,
            'balance' => 50000,
            'held_amount' => 5000,
            'currency' => 'VND',
            'decimal_places' => 0,
            'name' => 'main',
            'meta' => ['type' => 'premium'],
            'holder_type' => 'App\\Models\\User',
            'holder_id' => 123,
        ]);

        $this->assertSame(5, $wallet->id);
        $this->assertSame(50000, $wallet->balance);
        $this->assertSame(5000, $wallet->held_amount);
        $this->assertSame('VND', $wallet->currency);
        $this->assertSame(0, $wallet->decimal_places);
        $this->assertSame('main', $wallet->name);
        $this->assertSame('App\\Models\\User', $wallet->holder_type);
        $this->assertSame(123, $wallet->holder_id);
    }

    // =========================================================================
    // Balance Methods
    // =========================================================================

    public function test_get_balance_returns_balance(): void
    {
        $wallet = new FakeWallet(['balance' => 7500]);

        $this->assertSame(7500, $wallet->getBalance());
    }

    public function test_get_held_amount_returns_held_amount(): void
    {
        $wallet = new FakeWallet(['held_amount' => 1500]);

        $this->assertSame(1500, $wallet->getHeldAmount());
    }

    public function test_get_available_balance_returns_balance_minus_held(): void
    {
        $wallet = new FakeWallet([
            'balance' => 10000,
            'held_amount' => 2500,
        ]);

        $this->assertSame(7500, $wallet->getAvailableBalance());
    }

    public function test_get_available_balance_with_zero_held(): void
    {
        $wallet = new FakeWallet([
            'balance' => 10000,
            'held_amount' => 0,
        ]);

        $this->assertSame(10000, $wallet->getAvailableBalance());
    }

    public function test_get_balance_float_formats_with_two_decimal_places(): void
    {
        $wallet = new FakeWallet([
            'balance' => 12345,
            'decimal_places' => 2,
        ]);

        $this->assertSame('123.45', $wallet->getBalanceFloat());
    }

    public function test_get_balance_float_formats_with_three_decimal_places(): void
    {
        $wallet = new FakeWallet([
            'balance' => 12345,
            'decimal_places' => 3,
        ]);

        $this->assertSame('12.345', $wallet->getBalanceFloat());
    }

    public function test_get_balance_float_formats_with_zero_decimal_places(): void
    {
        $wallet = new FakeWallet([
            'balance' => 12345,
            'decimal_places' => 0,
        ]);

        $this->assertSame('12345', $wallet->getBalanceFloat());
    }

    // =========================================================================
    // Can Withdraw
    // =========================================================================

    public function test_can_withdraw_returns_true_when_sufficient(): void
    {
        $wallet = new FakeWallet(['balance' => 10000]);

        $this->assertTrue($wallet->canWithdraw(5000));
    }

    public function test_can_withdraw_returns_true_for_exact_balance(): void
    {
        $wallet = new FakeWallet(['balance' => 10000]);

        $this->assertTrue($wallet->canWithdraw(10000));
    }

    public function test_can_withdraw_returns_false_when_insufficient(): void
    {
        $wallet = new FakeWallet(['balance' => 5000]);

        $this->assertFalse($wallet->canWithdraw(6000));
    }

    public function test_can_withdraw_respects_held_amount(): void
    {
        $wallet = new FakeWallet([
            'balance' => 10000,
            'held_amount' => 4000,
        ]);

        // Available is 6000, so can't withdraw 7000
        $this->assertFalse($wallet->canWithdraw(7000));
    }

    public function test_can_withdraw_respects_held_amount_exact(): void
    {
        $wallet = new FakeWallet([
            'balance' => 10000,
            'held_amount' => 4000,
        ]);

        // Available is 6000
        $this->assertTrue($wallet->canWithdraw(6000));
    }

    public function test_can_withdraw_ignores_holds_when_flag_set(): void
    {
        $wallet = new FakeWallet([
            'balance' => 10000,
            'held_amount' => 4000,
        ]);

        // Without ignoring holds: can't withdraw 8000 (available is 6000)
        $this->assertFalse($wallet->canWithdraw(8000));

        // Ignoring holds: can withdraw 8000 (full balance is 10000)
        $this->assertTrue($wallet->canWithdraw(8000, ignoreHolds: true));
    }

    public function test_can_withdraw_ignores_holds_for_exact_balance(): void
    {
        $wallet = new FakeWallet([
            'balance' => 10000,
            'held_amount' => 4000,
        ]);

        $this->assertTrue($wallet->canWithdraw(10000, ignoreHolds: true));
    }

    public function test_can_withdraw_ignores_holds_exceeds_balance(): void
    {
        $wallet = new FakeWallet([
            'balance' => 10000,
            'held_amount' => 4000,
        ]);

        $this->assertFalse($wallet->canWithdraw(10001, ignoreHolds: true));
    }

    // =========================================================================
    // Public Properties Are Mutable
    // =========================================================================

    public function test_balance_can_be_modified(): void
    {
        $wallet = new FakeWallet(['balance' => 1000]);
        $wallet->balance = 5000;

        $this->assertSame(5000, $wallet->balance);
    }

    public function test_held_amount_can_be_modified(): void
    {
        $wallet = new FakeWallet(['held_amount' => 0]);
        $wallet->held_amount = 500;

        $this->assertSame(500, $wallet->held_amount);
    }
}
