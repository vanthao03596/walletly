<?php

declare(strict_types=1);

namespace Wallet\Tests\Unit\Operations;

use PHPUnit\Framework\TestCase;
use Wallet\Exceptions\CurrencyMismatchException;
use Wallet\Exceptions\DecimalMismatchException;
use Wallet\Exceptions\InvalidAmountException;
use Wallet\Exceptions\SameWalletException;
use Wallet\Exceptions\TransferException;
use Wallet\Models\Wallet;
use Wallet\Operations\TransferOperation;

/**
 * Unit tests for TransferOperation.
 * Tests constructor validation, target wallet, fee handling, and validation logic.
 */
class TransferOperationTest extends TestCase
{
    private Wallet $sourceWallet;

    private Wallet $targetWallet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sourceWallet = new Wallet([
            'balance' => 10000,
            'held_amount' => 0,
            'currency' => 'USD',
            'decimal_places' => 2,
        ]);
        $this->sourceWallet->id = 1;

        $this->targetWallet = new Wallet([
            'balance' => 5000,
            'held_amount' => 0,
            'currency' => 'USD',
            'decimal_places' => 2,
        ]);
        $this->targetWallet->id = 2;
    }

    // =========================================================================
    // Constructor Validation
    // =========================================================================

    public function test_constructor_accepts_positive_amount(): void
    {
        $operation = new TransferOperation($this->sourceWallet, 1000);

        $this->assertInstanceOf(TransferOperation::class, $operation);
    }

    public function test_constructor_accepts_minimum_positive_amount(): void
    {
        $operation = new TransferOperation($this->sourceWallet, 1);

        $this->assertInstanceOf(TransferOperation::class, $operation);
    }

    public function test_constructor_throws_for_zero_amount(): void
    {
        $this->expectException(InvalidAmountException::class);
        $this->expectExceptionMessage('Transfer amount must be positive');

        new TransferOperation($this->sourceWallet, 0);
    }

    public function test_constructor_throws_for_negative_amount(): void
    {
        $this->expectException(InvalidAmountException::class);
        $this->expectExceptionMessage('Transfer amount must be positive');

        new TransferOperation($this->sourceWallet, -100);
    }

    // =========================================================================
    // Target Wallet - to()
    // =========================================================================

    public function test_to_returns_self(): void
    {
        $operation = new TransferOperation($this->sourceWallet, 1000);
        $result = $operation->to($this->targetWallet);

        $this->assertSame($operation, $result);
    }

    public function test_to_sets_target_wallet(): void
    {
        $operation = (new TransferOperation($this->sourceWallet, 1000))
            ->to($this->targetWallet);

        $this->assertInstanceOf(TransferOperation::class, $operation);
    }

    // =========================================================================
    // Fee Handling - withFee()
    // =========================================================================

    public function test_with_fee_returns_self(): void
    {
        $feeWallet = new Wallet(['currency' => 'USD', 'decimal_places' => 2]);
        $feeWallet->id = 3;

        $operation = new TransferOperation($this->sourceWallet, 1000);
        $result = $operation->withFee(100, $feeWallet);

        $this->assertSame($operation, $result);
    }

    public function test_with_fee_accepts_zero_fee(): void
    {
        $feeWallet = new Wallet(['currency' => 'USD', 'decimal_places' => 2]);
        $feeWallet->id = 3;

        $operation = (new TransferOperation($this->sourceWallet, 1000))
            ->withFee(0, $feeWallet);

        $this->assertInstanceOf(TransferOperation::class, $operation);
    }

    public function test_with_fee_throws_for_negative_fee(): void
    {
        $feeWallet = new Wallet(['currency' => 'USD', 'decimal_places' => 2]);
        $feeWallet->id = 3;

        $this->expectException(InvalidAmountException::class);
        $this->expectExceptionMessage('Fee cannot be negative');

        (new TransferOperation($this->sourceWallet, 1000))
            ->withFee(-50, $feeWallet);
    }

    // =========================================================================
    // Fluent API - withMeta
    // =========================================================================

    public function test_with_meta_returns_self(): void
    {
        $operation = new TransferOperation($this->sourceWallet, 1000);
        $result = $operation->withMeta(['reason' => 'payment']);

        $this->assertSame($operation, $result);
    }

    // =========================================================================
    // Fluent API - withReference
    // =========================================================================

    public function test_with_reference_returns_self(): void
    {
        $operation = new TransferOperation($this->sourceWallet, 1000);
        $result = $operation->withReference($this->sourceWallet);

        $this->assertSame($operation, $result);
    }

    public function test_with_reference_string_returns_self(): void
    {
        $operation = new TransferOperation($this->sourceWallet, 1000);
        $result = $operation->withReferenceString('invoice-12345');

        $this->assertSame($operation, $result);
    }

    // =========================================================================
    // Fluent API - withDescription
    // =========================================================================

    public function test_with_description_returns_self(): void
    {
        $operation = new TransferOperation($this->sourceWallet, 1000);
        $result = $operation->withDescription('Payment for services');

        $this->assertSame($operation, $result);
    }

    // =========================================================================
    // Fluent API - performedBy
    // =========================================================================

    public function test_performed_by_with_integer_returns_self(): void
    {
        $operation = new TransferOperation($this->sourceWallet, 1000);
        $result = $operation->performedBy(42);

        $this->assertSame($operation, $result);
    }

    // =========================================================================
    // Fluent API Chain
    // =========================================================================

    public function test_fluent_api_chain_works(): void
    {
        $feeWallet = new Wallet(['currency' => 'USD', 'decimal_places' => 2]);
        $feeWallet->id = 3;

        $operation = (new TransferOperation($this->sourceWallet, 5000))
            ->to($this->targetWallet)
            ->withFee(100, $feeWallet)
            ->withMeta(['invoice_id' => 123])
            ->withReferenceString('inv-123')
            ->withDescription('Invoice payment')
            ->performedBy(1);

        $this->assertInstanceOf(TransferOperation::class, $operation);
    }

    // =========================================================================
    // Validation Tests (using reflection to call protected validate method)
    // =========================================================================

    private function invokeValidate(TransferOperation $operation): void
    {
        $reflection = new \ReflectionClass($operation);
        $method = $reflection->getMethod('validate');
        $method->setAccessible(true);
        $method->invoke($operation);
    }

    public function test_validate_throws_without_target_wallet(): void
    {
        $operation = new TransferOperation($this->sourceWallet, 1000);

        $this->expectException(TransferException::class);
        $this->expectExceptionMessage('Target wallet not specified');

        $this->invokeValidate($operation);
    }

    public function test_validate_throws_for_same_wallet(): void
    {
        $operation = (new TransferOperation($this->sourceWallet, 1000))
            ->to($this->sourceWallet);

        $this->expectException(SameWalletException::class);

        $this->invokeValidate($operation);
    }

    public function test_validate_throws_for_currency_mismatch(): void
    {
        $eurWallet = new Wallet([
            'currency' => 'EUR',
            'decimal_places' => 2,
        ]);
        $eurWallet->id = 3;

        $operation = (new TransferOperation($this->sourceWallet, 1000))
            ->to($eurWallet);

        $this->expectException(CurrencyMismatchException::class);

        $this->invokeValidate($operation);
    }

    public function test_validate_throws_for_decimal_mismatch(): void
    {
        $threeDecimalWallet = new Wallet([
            'currency' => 'USD',
            'decimal_places' => 3,
        ]);
        $threeDecimalWallet->id = 3;

        $operation = (new TransferOperation($this->sourceWallet, 1000))
            ->to($threeDecimalWallet);

        $this->expectException(DecimalMismatchException::class);

        $this->invokeValidate($operation);
    }

    public function test_validate_passes_with_valid_wallets(): void
    {
        $operation = (new TransferOperation($this->sourceWallet, 1000))
            ->to($this->targetWallet);

        // Should not throw
        $this->invokeValidate($operation);
        $this->assertTrue(true);
    }
}
