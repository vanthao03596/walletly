<?php

declare(strict_types=1);

namespace Wallet\Tests\Unit\Operations;

use PHPUnit\Framework\TestCase;
use Wallet\Models\Wallet;
use Wallet\Operations\BatchOperationBuilder;

/**
 * Unit tests for BatchOperationBuilder.
 * Tests adding operations, counting, options handling, and fluent API.
 */
class BatchOperationBuilderTest extends TestCase
{
    private Wallet $wallet1;

    private Wallet $wallet2;

    private Wallet $wallet3;

    protected function setUp(): void
    {
        parent::setUp();

        $this->wallet1 = new Wallet([
            'balance' => 10000,
            'held_amount' => 0,
            'currency' => 'USD',
            'decimal_places' => 2,
        ]);
        $this->wallet1->id = 1;

        $this->wallet2 = new Wallet([
            'balance' => 5000,
            'held_amount' => 0,
            'currency' => 'USD',
            'decimal_places' => 2,
        ]);
        $this->wallet2->id = 2;

        $this->wallet3 = new Wallet([
            'balance' => 0,
            'held_amount' => 0,
            'currency' => 'USD',
            'decimal_places' => 2,
        ]);
        $this->wallet3->id = 3;
    }

    // =========================================================================
    // Count Operations
    // =========================================================================

    public function test_count_returns_zero_for_empty_batch(): void
    {
        $builder = new BatchOperationBuilder;

        $this->assertSame(0, $builder->count());
    }

    public function test_count_returns_one_after_adding_deposit(): void
    {
        $builder = new BatchOperationBuilder;
        $builder->deposit($this->wallet1, 1000);

        $this->assertSame(1, $builder->count());
    }

    public function test_count_returns_correct_number_after_multiple_operations(): void
    {
        $builder = new BatchOperationBuilder;
        $builder->deposit($this->wallet1, 1000);
        $builder->withdraw($this->wallet2, 500);
        $builder->transfer($this->wallet1, $this->wallet2, 200);

        $this->assertSame(3, $builder->count());
    }

    // =========================================================================
    // Adding Deposit Operations
    // =========================================================================

    public function test_deposit_returns_self(): void
    {
        $builder = new BatchOperationBuilder;
        $result = $builder->deposit($this->wallet1, 1000);

        $this->assertSame($builder, $result);
    }

    public function test_deposit_adds_operation_to_queue(): void
    {
        $builder = new BatchOperationBuilder;
        $builder->deposit($this->wallet1, 1000);

        $this->assertSame(1, $builder->count());
    }

    public function test_deposit_with_meta_option(): void
    {
        $builder = new BatchOperationBuilder;
        $builder->deposit($this->wallet1, 1000, [
            'meta' => ['source' => 'stripe'],
        ]);

        $this->assertSame(1, $builder->count());
    }

    public function test_deposit_with_reference_string_option(): void
    {
        $builder = new BatchOperationBuilder;
        $builder->deposit($this->wallet1, 1000, [
            'reference_string' => 'pi_12345',
        ]);

        $this->assertSame(1, $builder->count());
    }

    public function test_deposit_with_description_option(): void
    {
        $builder = new BatchOperationBuilder;
        $builder->deposit($this->wallet1, 1000, [
            'description' => 'Deposit from payment',
        ]);

        $this->assertSame(1, $builder->count());
    }

    public function test_deposit_with_performed_by_integer(): void
    {
        $builder = new BatchOperationBuilder;
        $builder->deposit($this->wallet1, 1000, [
            'performed_by' => 42,
        ]);

        $this->assertSame(1, $builder->count());
    }

    public function test_deposit_with_performed_by_model(): void
    {
        $builder = new BatchOperationBuilder;
        $builder->deposit($this->wallet1, 1000, [
            'performed_by' => $this->wallet1, // Using wallet as model substitute
        ]);

        $this->assertSame(1, $builder->count());
    }

    public function test_deposit_with_all_options(): void
    {
        $builder = new BatchOperationBuilder;
        $builder->deposit($this->wallet1, 1000, [
            'meta' => ['key' => 'value'],
            'reference_string' => 'ref-123',
            'description' => 'Test deposit',
            'performed_by' => 1,
        ]);

        $this->assertSame(1, $builder->count());
    }

    // =========================================================================
    // Adding Withdraw Operations
    // =========================================================================

    public function test_withdraw_returns_self(): void
    {
        $builder = new BatchOperationBuilder;
        $result = $builder->withdraw($this->wallet1, 500);

        $this->assertSame($builder, $result);
    }

    public function test_withdraw_adds_operation_to_queue(): void
    {
        $builder = new BatchOperationBuilder;
        $builder->withdraw($this->wallet1, 500);

        $this->assertSame(1, $builder->count());
    }

    public function test_withdraw_with_options(): void
    {
        $builder = new BatchOperationBuilder;
        $builder->withdraw($this->wallet1, 500, [
            'meta' => ['reason' => 'refund'],
            'description' => 'Customer refund',
            'performed_by' => 1,
        ]);

        $this->assertSame(1, $builder->count());
    }

    // =========================================================================
    // Adding Transfer Operations
    // =========================================================================

    public function test_transfer_returns_self(): void
    {
        $builder = new BatchOperationBuilder;
        $result = $builder->transfer($this->wallet1, $this->wallet2, 1000);

        $this->assertSame($builder, $result);
    }

    public function test_transfer_adds_operation_to_queue(): void
    {
        $builder = new BatchOperationBuilder;
        $builder->transfer($this->wallet1, $this->wallet2, 1000);

        $this->assertSame(1, $builder->count());
    }

    public function test_transfer_with_options(): void
    {
        $builder = new BatchOperationBuilder;
        $builder->transfer($this->wallet1, $this->wallet2, 1000, [
            'meta' => ['invoice_id' => 123],
            'reference_string' => 'inv-123',
            'description' => 'Invoice payment',
            'performed_by' => 1,
        ]);

        $this->assertSame(1, $builder->count());
    }

    // =========================================================================
    // Fluent API Chain
    // =========================================================================

    public function test_fluent_api_chain_works(): void
    {
        $builder = (new BatchOperationBuilder)
            ->deposit($this->wallet1, 5000)
            ->deposit($this->wallet2, 3000)
            ->withdraw($this->wallet1, 1000)
            ->transfer($this->wallet1, $this->wallet2, 2000);

        $this->assertSame(4, $builder->count());
    }

    public function test_fluent_api_with_all_options(): void
    {
        $builder = (new BatchOperationBuilder)
            ->deposit($this->wallet1, 5000, [
                'meta' => ['source' => 'api'],
                'description' => 'Deposit 1',
            ])
            ->withdraw($this->wallet2, 1000, [
                'description' => 'Withdraw 1',
            ])
            ->transfer($this->wallet1, $this->wallet3, 1500, [
                'reference_string' => 'batch-transfer',
            ]);

        $this->assertSame(3, $builder->count());
    }

    // =========================================================================
    // Multiple Same Type Operations
    // =========================================================================

    public function test_multiple_deposits_to_same_wallet(): void
    {
        $builder = (new BatchOperationBuilder)
            ->deposit($this->wallet1, 1000)
            ->deposit($this->wallet1, 2000)
            ->deposit($this->wallet1, 3000);

        $this->assertSame(3, $builder->count());
    }

    public function test_multiple_withdraws_from_same_wallet(): void
    {
        $builder = (new BatchOperationBuilder)
            ->withdraw($this->wallet1, 100)
            ->withdraw($this->wallet1, 200)
            ->withdraw($this->wallet1, 300);

        $this->assertSame(3, $builder->count());
    }

    public function test_multiple_transfers_between_wallets(): void
    {
        $builder = (new BatchOperationBuilder)
            ->transfer($this->wallet1, $this->wallet2, 100)
            ->transfer($this->wallet2, $this->wallet3, 50)
            ->transfer($this->wallet3, $this->wallet1, 25);

        $this->assertSame(3, $builder->count());
    }

    // =========================================================================
    // Complex Scenarios
    // =========================================================================

    public function test_mixed_operations_across_multiple_wallets(): void
    {
        $builder = (new BatchOperationBuilder)
            ->deposit($this->wallet1, 10000)
            ->deposit($this->wallet2, 5000)
            ->transfer($this->wallet1, $this->wallet2, 2000)
            ->withdraw($this->wallet2, 1000)
            ->transfer($this->wallet2, $this->wallet3, 500)
            ->deposit($this->wallet3, 250);

        $this->assertSame(6, $builder->count());
    }
}
