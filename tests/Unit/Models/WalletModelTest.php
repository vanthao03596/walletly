<?php

declare(strict_types=1);

namespace Wallet\Tests\Unit\Models;

use PHPUnit\Framework\TestCase;
use Wallet\Models\Wallet;
use Wallet\Operations\DepositOperation;
use Wallet\Operations\HoldOperation;
use Wallet\Operations\TransferOperation;
use Wallet\Operations\WithdrawOperation;

/**
 * Unit tests for Wallet model.
 * Tests balance methods, attribute casting, and operation starters.
 */
class WalletModelTest extends TestCase
{
    private Wallet $wallet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->wallet = new Wallet([
            'balance' => 10000,
            'held_amount' => 2000,
            'currency' => 'USD',
            'decimal_places' => 2,
            'meta' => ['key' => 'value'],
        ]);
        $this->wallet->id = 1;
    }

    // =========================================================================
    // Balance Methods
    // =========================================================================

    public function test_get_balance_returns_integer(): void
    {
        $this->assertSame(10000, $this->wallet->getBalance());
    }

    public function test_get_balance_float_formats_correctly(): void
    {
        $this->assertSame('100.00', $this->wallet->getBalanceFloat());
    }

    public function test_get_balance_float_with_three_decimal_places(): void
    {
        $wallet = new Wallet([
            'balance' => 12345,
            'decimal_places' => 3,
        ]);

        $this->assertSame('12.345', $wallet->getBalanceFloat());
    }

    public function test_get_held_amount_returns_integer(): void
    {
        $this->assertSame(2000, $this->wallet->getHeldAmount());
    }

    public function test_get_available_balance_subtracts_held_amount(): void
    {
        $this->assertSame(8000, $this->wallet->getAvailableBalance());
    }

    public function test_get_available_balance_with_zero_held(): void
    {
        $wallet = new Wallet([
            'balance' => 5000,
            'held_amount' => 0,
        ]);

        $this->assertSame(5000, $wallet->getAvailableBalance());
    }

    public function test_get_available_balance_float_formats_correctly(): void
    {
        $this->assertSame('80.00', $this->wallet->getAvailableBalanceFloat());
    }

    // =========================================================================
    // Can Withdraw Checks
    // =========================================================================

    public function test_can_withdraw_with_sufficient_balance(): void
    {
        $this->assertTrue($this->wallet->canWithdraw(5000));
    }

    public function test_can_withdraw_exact_available_balance(): void
    {
        $this->assertTrue($this->wallet->canWithdraw(8000));
    }

    public function test_can_withdraw_with_insufficient_balance(): void
    {
        $this->assertFalse($this->wallet->canWithdraw(9000));
    }

    public function test_can_withdraw_respects_held_amount(): void
    {
        // Available is 8000 (10000 - 2000 held)
        $this->assertFalse($this->wallet->canWithdraw(8500));
    }

    public function test_can_withdraw_ignoring_holds(): void
    {
        // When ignoring holds, full balance (10000) is available
        $this->assertTrue($this->wallet->canWithdraw(9500, ignoreHolds: true));
    }

    public function test_can_withdraw_ignoring_holds_with_exact_balance(): void
    {
        $this->assertTrue($this->wallet->canWithdraw(10000, ignoreHolds: true));
    }

    public function test_can_withdraw_ignoring_holds_exceeds_balance(): void
    {
        $this->assertFalse($this->wallet->canWithdraw(10001, ignoreHolds: true));
    }

    // =========================================================================
    // Attribute Casting Configuration
    // =========================================================================

    /**
     * Get casts from protected method via reflection.
     */
    private function getModelCasts(Wallet $wallet): array
    {
        $reflection = new \ReflectionClass($wallet);
        $method = $reflection->getMethod('casts');
        $method->setAccessible(true);

        return $method->invoke($wallet);
    }

    public function test_casts_include_balance_as_integer(): void
    {
        $wallet = new Wallet;
        $casts = $this->getModelCasts($wallet);

        $this->assertArrayHasKey('balance', $casts);
        $this->assertSame('integer', $casts['balance']);
    }

    public function test_casts_include_held_amount_as_integer(): void
    {
        $wallet = new Wallet;
        $casts = $this->getModelCasts($wallet);

        $this->assertArrayHasKey('held_amount', $casts);
        $this->assertSame('integer', $casts['held_amount']);
    }

    public function test_casts_include_decimal_places_as_integer(): void
    {
        $wallet = new Wallet;
        $casts = $this->getModelCasts($wallet);

        $this->assertArrayHasKey('decimal_places', $casts);
        $this->assertSame('integer', $casts['decimal_places']);
    }

    public function test_casts_include_meta_as_array(): void
    {
        $wallet = new Wallet;
        $casts = $this->getModelCasts($wallet);

        $this->assertArrayHasKey('meta', $casts);
        $this->assertSame('array', $casts['meta']);
    }

    public function test_meta_attribute_is_fillable(): void
    {
        $wallet = new Wallet(['meta' => ['key' => 'value']]);

        $this->assertSame(['key' => 'value'], $wallet->meta);
    }

    public function test_meta_null_is_preserved(): void
    {
        $wallet = new Wallet(['meta' => null]);

        $this->assertNull($wallet->meta);
    }

    // =========================================================================
    // Operation Starters (Fluent API)
    // =========================================================================

    public function test_deposit_returns_deposit_operation(): void
    {
        $operation = $this->wallet->deposit(1000);

        $this->assertInstanceOf(DepositOperation::class, $operation);
    }

    public function test_withdraw_returns_withdraw_operation(): void
    {
        $operation = $this->wallet->withdraw(500);

        $this->assertInstanceOf(WithdrawOperation::class, $operation);
    }

    public function test_transfer_returns_transfer_operation(): void
    {
        $operation = $this->wallet->transfer(1000);

        $this->assertInstanceOf(TransferOperation::class, $operation);
    }

    public function test_hold_returns_hold_operation(): void
    {
        $operation = $this->wallet->hold(500);

        $this->assertInstanceOf(HoldOperation::class, $operation);
    }

    // =========================================================================
    // Table Name Configuration
    // =========================================================================

    public function test_get_table_method_exists(): void
    {
        $this->assertTrue(method_exists($this->wallet, 'getTable'));
    }

    // =========================================================================
    // Fillable Attributes
    // =========================================================================

    public function test_fillable_attributes_are_mass_assignable(): void
    {
        $wallet = new Wallet([
            'holder_type' => 'App\\Models\\User',
            'holder_id' => 1,
            'name' => 'main',
            'currency' => 'EUR',
            'decimal_places' => 2,
            'balance' => 5000,
            'held_amount' => 100,
            'meta' => ['custom' => 'data'],
        ]);

        $this->assertSame('App\\Models\\User', $wallet->holder_type);
        $this->assertSame(1, $wallet->holder_id);
        $this->assertSame('main', $wallet->name);
        $this->assertSame('EUR', $wallet->currency);
        $this->assertSame(5000, $wallet->balance);
        $this->assertSame(100, $wallet->held_amount);
    }
}
