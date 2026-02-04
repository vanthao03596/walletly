<?php

declare(strict_types=1);

namespace Wallet\Tests\Unit\Operations;

use PHPUnit\Framework\TestCase;
use Wallet\Exceptions\InvalidAmountException;
use Wallet\Models\Wallet;
use Wallet\Operations\DepositOperation;

/**
 * Unit tests for DepositOperation.
 * Tests constructor validation, fluent API, and trait methods.
 */
class DepositOperationTest extends TestCase
{
    private Wallet $wallet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->wallet = new Wallet([
            'balance' => 10000,
            'held_amount' => 0,
            'currency' => 'USD',
            'decimal_places' => 2,
        ]);
        $this->wallet->id = 1;
    }

    // =========================================================================
    // Constructor Validation
    // =========================================================================

    public function test_constructor_accepts_positive_amount(): void
    {
        $operation = new DepositOperation($this->wallet, 1000);

        $this->assertInstanceOf(DepositOperation::class, $operation);
    }

    public function test_constructor_accepts_minimum_positive_amount(): void
    {
        $operation = new DepositOperation($this->wallet, 1);

        $this->assertInstanceOf(DepositOperation::class, $operation);
    }

    public function test_constructor_throws_for_zero_amount(): void
    {
        $this->expectException(InvalidAmountException::class);
        $this->expectExceptionMessage('Deposit amount must be positive');

        new DepositOperation($this->wallet, 0);
    }

    public function test_constructor_throws_for_negative_amount(): void
    {
        $this->expectException(InvalidAmountException::class);
        $this->expectExceptionMessage('Deposit amount must be positive');

        new DepositOperation($this->wallet, -100);
    }

    // =========================================================================
    // Fluent API - withMeta
    // =========================================================================

    public function test_with_meta_returns_self(): void
    {
        $operation = new DepositOperation($this->wallet, 1000);
        $result = $operation->withMeta(['key' => 'value']);

        $this->assertSame($operation, $result);
    }

    public function test_with_meta_accepts_array(): void
    {
        $operation = new DepositOperation($this->wallet, 1000);
        $operation->withMeta(['source' => 'api', 'order_id' => 123]);

        // Just verify it doesn't throw
        $this->assertInstanceOf(DepositOperation::class, $operation);
    }

    // =========================================================================
    // Fluent API - withReference
    // =========================================================================

    public function test_with_reference_returns_self(): void
    {
        $operation = new DepositOperation($this->wallet, 1000);
        $result = $operation->withReference($this->wallet);

        $this->assertSame($operation, $result);
    }

    public function test_with_reference_string_returns_self(): void
    {
        $operation = new DepositOperation($this->wallet, 1000);
        $result = $operation->withReferenceString('order-12345');

        $this->assertSame($operation, $result);
    }

    // =========================================================================
    // Fluent API - withDescription
    // =========================================================================

    public function test_with_description_returns_self(): void
    {
        $operation = new DepositOperation($this->wallet, 1000);
        $result = $operation->withDescription('Deposit from payment gateway');

        $this->assertSame($operation, $result);
    }

    // =========================================================================
    // Fluent API - performedBy
    // =========================================================================

    public function test_performed_by_with_integer_returns_self(): void
    {
        $operation = new DepositOperation($this->wallet, 1000);
        $result = $operation->performedBy(42);

        $this->assertSame($operation, $result);
    }

    public function test_performed_by_with_model_returns_self(): void
    {
        $operation = new DepositOperation($this->wallet, 1000);
        // Use wallet as a model substitute
        $result = $operation->performedBy($this->wallet);

        $this->assertSame($operation, $result);
    }

    // =========================================================================
    // Fluent API Chain
    // =========================================================================

    public function test_fluent_api_chain_works(): void
    {
        $operation = (new DepositOperation($this->wallet, 5000))
            ->withMeta(['source' => 'stripe'])
            ->withReferenceString('pi_12345')
            ->withDescription('Payment received')
            ->performedBy(1);

        $this->assertInstanceOf(DepositOperation::class, $operation);
    }

    public function test_fluent_api_order_does_not_matter(): void
    {
        $operation = (new DepositOperation($this->wallet, 5000))
            ->performedBy(1)
            ->withDescription('Payment received')
            ->withMeta(['source' => 'stripe'])
            ->withReferenceString('pi_12345');

        $this->assertInstanceOf(DepositOperation::class, $operation);
    }

    // =========================================================================
    // Additional Trait Tests - mergeMeta
    // =========================================================================

    public function test_merge_meta_returns_self(): void
    {
        $operation = new DepositOperation($this->wallet, 1000);
        $result = $operation->mergeMeta(['additional' => 'data']);

        $this->assertSame($operation, $result);
    }

    public function test_merge_meta_can_chain_with_with_meta(): void
    {
        $operation = (new DepositOperation($this->wallet, 1000))
            ->withMeta(['initial' => 'value'])
            ->mergeMeta(['merged' => 'data']);

        $this->assertInstanceOf(DepositOperation::class, $operation);
    }
}
