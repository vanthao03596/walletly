<?php

declare(strict_types=1);

namespace Wallet\Tests\Unit\Models;

use PHPUnit\Framework\TestCase;
use Wallet\Models\WalletTransaction;

/**
 * Unit tests for WalletTransaction model.
 * Tests constants, attribute casting, and model configuration.
 */
class WalletTransactionModelTest extends TestCase
{
    private WalletTransaction $transaction;

    protected function setUp(): void
    {
        parent::setUp();

        $this->transaction = new WalletTransaction([
            'wallet_id' => 1,
            'type' => WalletTransaction::TYPE_DEPOSIT,
            'status' => WalletTransaction::STATUS_COMPLETED,
            'amount' => 5000,
            'balance_before' => 10000,
            'balance_after' => 15000,
            'meta' => ['source' => 'api'],
        ]);
    }

    // =========================================================================
    // Type Constants
    // =========================================================================

    public function test_type_deposit_constant_exists(): void
    {
        $this->assertSame('deposit', WalletTransaction::TYPE_DEPOSIT);
    }

    public function test_type_withdraw_constant_exists(): void
    {
        $this->assertSame('withdraw', WalletTransaction::TYPE_WITHDRAW);
    }

    public function test_type_transfer_in_constant_exists(): void
    {
        $this->assertSame('transfer_in', WalletTransaction::TYPE_TRANSFER_IN);
    }

    public function test_type_transfer_out_constant_exists(): void
    {
        $this->assertSame('transfer_out', WalletTransaction::TYPE_TRANSFER_OUT);
    }

    public function test_type_hold_constant_exists(): void
    {
        $this->assertSame('hold', WalletTransaction::TYPE_HOLD);
    }

    public function test_type_confirm_constant_exists(): void
    {
        $this->assertSame('confirm', WalletTransaction::TYPE_CONFIRM);
    }

    public function test_type_cancel_constant_exists(): void
    {
        $this->assertSame('cancel', WalletTransaction::TYPE_CANCEL);
    }

    // =========================================================================
    // Status Constants
    // =========================================================================

    public function test_status_pending_constant_exists(): void
    {
        $this->assertSame('pending', WalletTransaction::STATUS_PENDING);
    }

    public function test_status_completed_constant_exists(): void
    {
        $this->assertSame('completed', WalletTransaction::STATUS_COMPLETED);
    }

    public function test_status_cancelled_constant_exists(): void
    {
        $this->assertSame('cancelled', WalletTransaction::STATUS_CANCELLED);
    }

    // =========================================================================
    // Attribute Casting Configuration
    // =========================================================================

    /**
     * Get casts from protected method via reflection.
     */
    private function getModelCasts(WalletTransaction $transaction): array
    {
        $reflection = new \ReflectionClass($transaction);
        $method = $reflection->getMethod('casts');
        $method->setAccessible(true);

        return $method->invoke($transaction);
    }

    public function test_casts_include_amount_as_integer(): void
    {
        $transaction = new WalletTransaction;
        $casts = $this->getModelCasts($transaction);

        $this->assertArrayHasKey('amount', $casts);
        $this->assertSame('integer', $casts['amount']);
    }

    public function test_casts_include_balance_before_as_integer(): void
    {
        $transaction = new WalletTransaction;
        $casts = $this->getModelCasts($transaction);

        $this->assertArrayHasKey('balance_before', $casts);
        $this->assertSame('integer', $casts['balance_before']);
    }

    public function test_casts_include_balance_after_as_integer(): void
    {
        $transaction = new WalletTransaction;
        $casts = $this->getModelCasts($transaction);

        $this->assertArrayHasKey('balance_after', $casts);
        $this->assertSame('integer', $casts['balance_after']);
    }

    public function test_casts_include_meta_as_array(): void
    {
        $transaction = new WalletTransaction;
        $casts = $this->getModelCasts($transaction);

        $this->assertArrayHasKey('meta', $casts);
        $this->assertSame('array', $casts['meta']);
    }

    public function test_casts_include_expires_at_as_datetime(): void
    {
        $transaction = new WalletTransaction;
        $casts = $this->getModelCasts($transaction);

        $this->assertArrayHasKey('expires_at', $casts);
        $this->assertSame('datetime', $casts['expires_at']);
    }

    public function test_meta_attribute_is_fillable(): void
    {
        $transaction = new WalletTransaction(['meta' => ['source' => 'api']]);

        $this->assertSame(['source' => 'api'], $transaction->meta);
    }

    public function test_meta_null_is_preserved(): void
    {
        $transaction = new WalletTransaction(['meta' => null]);

        $this->assertNull($transaction->meta);
    }

    // =========================================================================
    // Table Name Configuration
    // =========================================================================

    public function test_get_table_method_exists(): void
    {
        $this->assertTrue(method_exists($this->transaction, 'getTable'));
    }

    // =========================================================================
    // Fillable Attributes
    // =========================================================================

    public function test_fillable_attributes_are_mass_assignable(): void
    {
        $transaction = new WalletTransaction([
            'wallet_id' => 5,
            'type' => WalletTransaction::TYPE_WITHDRAW,
            'status' => WalletTransaction::STATUS_PENDING,
            'amount' => 2500,
            'balance_before' => 8000,
            'balance_after' => 5500,
            'reference_type' => 'App\\Models\\Order',
            'reference_id' => 123,
            'reference_string' => 'order-123',
            'description' => 'Withdrawal for order',
            'meta' => ['order_id' => 123],
            'related_transaction_id' => 10,
            'performed_by' => 42,
        ]);

        $this->assertSame(5, $transaction->wallet_id);
        $this->assertSame(WalletTransaction::TYPE_WITHDRAW, $transaction->type);
        $this->assertSame(WalletTransaction::STATUS_PENDING, $transaction->status);
        $this->assertSame(2500, $transaction->amount);
        $this->assertSame('App\\Models\\Order', $transaction->reference_type);
        $this->assertSame(123, $transaction->reference_id);
        $this->assertSame('order-123', $transaction->reference_string);
        $this->assertSame('Withdrawal for order', $transaction->description);
        $this->assertSame(42, $transaction->performed_by);
    }

    // =========================================================================
    // Default Values
    // =========================================================================

    public function test_new_transaction_has_null_reference_fields(): void
    {
        $transaction = new WalletTransaction([
            'wallet_id' => 1,
            'type' => WalletTransaction::TYPE_DEPOSIT,
            'amount' => 1000,
        ]);

        $this->assertNull($transaction->reference_type);
        $this->assertNull($transaction->reference_id);
        $this->assertNull($transaction->reference_string);
    }

    public function test_new_transaction_has_null_related_transaction(): void
    {
        $transaction = new WalletTransaction([
            'wallet_id' => 1,
            'type' => WalletTransaction::TYPE_DEPOSIT,
            'amount' => 1000,
        ]);

        $this->assertNull($transaction->related_transaction_id);
    }

    public function test_new_transaction_has_null_performed_by(): void
    {
        $transaction = new WalletTransaction([
            'wallet_id' => 1,
            'type' => WalletTransaction::TYPE_DEPOSIT,
            'amount' => 1000,
        ]);

        $this->assertNull($transaction->performed_by);
    }
}
