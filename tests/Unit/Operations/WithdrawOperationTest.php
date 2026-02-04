<?php

declare(strict_types=1);

namespace Wallet\Tests\Unit\Operations;

use PHPUnit\Framework\TestCase;
use Wallet\Exceptions\InvalidAmountException;
use Wallet\Models\Wallet;
use Wallet\Operations\WithdrawOperation;

/**
 * Unit tests for WithdrawOperation.
 * Tests constructor validation, fluent API, ignoreHolds option, and trait methods.
 */
class WithdrawOperationTest extends TestCase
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
        ]);
        $this->wallet->id = 1;
    }

    // =========================================================================
    // Constructor Validation
    // =========================================================================

    public function test_constructor_accepts_positive_amount(): void
    {
        $operation = new WithdrawOperation($this->wallet, 1000);

        $this->assertInstanceOf(WithdrawOperation::class, $operation);
    }

    public function test_constructor_accepts_minimum_positive_amount(): void
    {
        $operation = new WithdrawOperation($this->wallet, 1);

        $this->assertInstanceOf(WithdrawOperation::class, $operation);
    }

    public function test_constructor_throws_for_zero_amount(): void
    {
        $this->expectException(InvalidAmountException::class);
        $this->expectExceptionMessage('Withdraw amount must be positive');

        new WithdrawOperation($this->wallet, 0);
    }

    public function test_constructor_throws_for_negative_amount(): void
    {
        $this->expectException(InvalidAmountException::class);
        $this->expectExceptionMessage('Withdraw amount must be positive');

        new WithdrawOperation($this->wallet, -100);
    }

    // =========================================================================
    // Ignore Holds Option
    // =========================================================================

    public function test_ignore_holds_returns_self(): void
    {
        $operation = new WithdrawOperation($this->wallet, 1000);
        $result = $operation->ignoreHolds();

        $this->assertSame($operation, $result);
    }

    public function test_ignore_holds_with_true_returns_self(): void
    {
        $operation = new WithdrawOperation($this->wallet, 1000);
        $result = $operation->ignoreHolds(true);

        $this->assertSame($operation, $result);
    }

    public function test_ignore_holds_with_false_returns_self(): void
    {
        $operation = new WithdrawOperation($this->wallet, 1000);
        $result = $operation->ignoreHolds(false);

        $this->assertSame($operation, $result);
    }

    // =========================================================================
    // Fluent API - withMeta
    // =========================================================================

    public function test_with_meta_returns_self(): void
    {
        $operation = new WithdrawOperation($this->wallet, 1000);
        $result = $operation->withMeta(['reason' => 'refund']);

        $this->assertSame($operation, $result);
    }

    // =========================================================================
    // Fluent API - withReference
    // =========================================================================

    public function test_with_reference_returns_self(): void
    {
        $operation = new WithdrawOperation($this->wallet, 1000);
        $result = $operation->withReference($this->wallet);

        $this->assertSame($operation, $result);
    }

    public function test_with_reference_string_returns_self(): void
    {
        $operation = new WithdrawOperation($this->wallet, 1000);
        $result = $operation->withReferenceString('refund-12345');

        $this->assertSame($operation, $result);
    }

    // =========================================================================
    // Fluent API - withDescription
    // =========================================================================

    public function test_with_description_returns_self(): void
    {
        $operation = new WithdrawOperation($this->wallet, 1000);
        $result = $operation->withDescription('Refund for order');

        $this->assertSame($operation, $result);
    }

    // =========================================================================
    // Fluent API - performedBy
    // =========================================================================

    public function test_performed_by_with_integer_returns_self(): void
    {
        $operation = new WithdrawOperation($this->wallet, 1000);
        $result = $operation->performedBy(42);

        $this->assertSame($operation, $result);
    }

    public function test_performed_by_with_model_returns_self(): void
    {
        $operation = new WithdrawOperation($this->wallet, 1000);
        $result = $operation->performedBy($this->wallet);

        $this->assertSame($operation, $result);
    }

    // =========================================================================
    // Fluent API Chain
    // =========================================================================

    public function test_fluent_api_chain_works(): void
    {
        $operation = (new WithdrawOperation($this->wallet, 5000))
            ->ignoreHolds()
            ->withMeta(['reason' => 'refund'])
            ->withReferenceString('ref-12345')
            ->withDescription('Customer refund')
            ->performedBy(1);

        $this->assertInstanceOf(WithdrawOperation::class, $operation);
    }

    public function test_fluent_api_with_ignore_holds_false(): void
    {
        $operation = (new WithdrawOperation($this->wallet, 5000))
            ->ignoreHolds(false)
            ->withMeta(['type' => 'withdrawal']);

        $this->assertInstanceOf(WithdrawOperation::class, $operation);
    }

    // =========================================================================
    // Additional Trait Tests
    // =========================================================================

    public function test_merge_meta_returns_self(): void
    {
        $operation = new WithdrawOperation($this->wallet, 1000);
        $result = $operation->mergeMeta(['extra' => 'info']);

        $this->assertSame($operation, $result);
    }
}
