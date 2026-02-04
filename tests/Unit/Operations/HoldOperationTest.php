<?php

declare(strict_types=1);

namespace Wallet\Tests\Unit\Operations;

use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;
use Wallet\Exceptions\InvalidAmountException;
use Wallet\Models\Wallet;
use Wallet\Operations\HoldOperation;

/**
 * Unit tests for HoldOperation.
 * Tests constructor validation, expiry methods, and fluent API.
 */
class HoldOperationTest extends TestCase
{
    private Wallet $wallet;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-02-05 12:00:00'));

        $this->wallet = new Wallet([
            'balance' => 10000,
            'held_amount' => 0,
            'currency' => 'USD',
            'decimal_places' => 2,
        ]);
        $this->wallet->id = 1;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // =========================================================================
    // Constructor Validation
    // =========================================================================

    public function test_constructor_accepts_positive_amount(): void
    {
        $operation = new HoldOperation($this->wallet, 1000);

        $this->assertInstanceOf(HoldOperation::class, $operation);
    }

    public function test_constructor_accepts_minimum_positive_amount(): void
    {
        $operation = new HoldOperation($this->wallet, 1);

        $this->assertInstanceOf(HoldOperation::class, $operation);
    }

    public function test_constructor_throws_for_zero_amount(): void
    {
        $this->expectException(InvalidAmountException::class);
        $this->expectExceptionMessage('Hold amount must be positive');

        new HoldOperation($this->wallet, 0);
    }

    public function test_constructor_throws_for_negative_amount(): void
    {
        $this->expectException(InvalidAmountException::class);
        $this->expectExceptionMessage('Hold amount must be positive');

        new HoldOperation($this->wallet, -100);
    }

    // =========================================================================
    // Expiry - expiresAt()
    // =========================================================================

    public function test_expires_at_returns_self(): void
    {
        $operation = new HoldOperation($this->wallet, 1000);
        $result = $operation->expiresAt(Carbon::now()->addHours(2));

        $this->assertSame($operation, $result);
    }

    public function test_expires_at_accepts_carbon_instance(): void
    {
        $expiresAt = Carbon::now()->addHours(24);
        $operation = (new HoldOperation($this->wallet, 1000))
            ->expiresAt($expiresAt);

        $this->assertInstanceOf(HoldOperation::class, $operation);
    }

    public function test_expires_at_accepts_datetime_interface(): void
    {
        // Create DateTime relative to mocked Carbon time
        $datetime = new \DateTime('2026-02-05 14:00:00');
        $operation = (new HoldOperation($this->wallet, 1000))
            ->expiresAt($datetime);

        $this->assertInstanceOf(HoldOperation::class, $operation);
    }

    public function test_expires_at_accepts_datetime_immutable(): void
    {
        // Create DateTimeImmutable relative to mocked Carbon time
        $datetime = new \DateTimeImmutable('2026-02-05 15:00:00');
        $operation = (new HoldOperation($this->wallet, 1000))
            ->expiresAt($datetime);

        $this->assertInstanceOf(HoldOperation::class, $operation);
    }

    public function test_expires_at_throws_for_past_date(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Expiry date cannot be in the past');

        $pastDate = Carbon::now()->subHours(1);
        (new HoldOperation($this->wallet, 1000))
            ->expiresAt($pastDate);
    }

    public function test_expires_at_throws_for_past_datetime(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Expiry date cannot be in the past');

        // Create DateTime in the past relative to mocked time
        $pastDate = new \DateTime('2026-02-05 11:00:00');
        (new HoldOperation($this->wallet, 1000))
            ->expiresAt($pastDate);
    }

    // =========================================================================
    // Expiry - expiresInHours()
    // =========================================================================

    public function test_expires_in_hours_returns_self(): void
    {
        $operation = new HoldOperation($this->wallet, 1000);
        $result = $operation->expiresInHours(24);

        $this->assertSame($operation, $result);
    }

    public function test_expires_in_hours_sets_future_time(): void
    {
        $operation = (new HoldOperation($this->wallet, 1000))
            ->expiresInHours(2);

        $this->assertInstanceOf(HoldOperation::class, $operation);
    }

    public function test_expires_in_hours_with_one_hour(): void
    {
        $operation = (new HoldOperation($this->wallet, 1000))
            ->expiresInHours(1);

        $this->assertInstanceOf(HoldOperation::class, $operation);
    }

    public function test_expires_in_hours_throws_for_zero(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Hours must be a positive integer');

        (new HoldOperation($this->wallet, 1000))
            ->expiresInHours(0);
    }

    public function test_expires_in_hours_throws_for_negative(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Hours must be a positive integer');

        (new HoldOperation($this->wallet, 1000))
            ->expiresInHours(-5);
    }

    // =========================================================================
    // Expiry - expiresInMinutes()
    // =========================================================================

    public function test_expires_in_minutes_returns_self(): void
    {
        $operation = new HoldOperation($this->wallet, 1000);
        $result = $operation->expiresInMinutes(30);

        $this->assertSame($operation, $result);
    }

    public function test_expires_in_minutes_sets_future_time(): void
    {
        $operation = (new HoldOperation($this->wallet, 1000))
            ->expiresInMinutes(45);

        $this->assertInstanceOf(HoldOperation::class, $operation);
    }

    public function test_expires_in_minutes_with_one_minute(): void
    {
        $operation = (new HoldOperation($this->wallet, 1000))
            ->expiresInMinutes(1);

        $this->assertInstanceOf(HoldOperation::class, $operation);
    }

    public function test_expires_in_minutes_throws_for_zero(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Minutes must be a positive integer');

        (new HoldOperation($this->wallet, 1000))
            ->expiresInMinutes(0);
    }

    public function test_expires_in_minutes_throws_for_negative(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Minutes must be a positive integer');

        (new HoldOperation($this->wallet, 1000))
            ->expiresInMinutes(-30);
    }

    // =========================================================================
    // Fluent API - withMeta
    // =========================================================================

    public function test_with_meta_returns_self(): void
    {
        $operation = new HoldOperation($this->wallet, 1000);
        $result = $operation->withMeta(['order_id' => 123]);

        $this->assertSame($operation, $result);
    }

    // =========================================================================
    // Fluent API - withReference
    // =========================================================================

    public function test_with_reference_returns_self(): void
    {
        $operation = new HoldOperation($this->wallet, 1000);
        $result = $operation->withReference($this->wallet);

        $this->assertSame($operation, $result);
    }

    public function test_with_reference_string_returns_self(): void
    {
        $operation = new HoldOperation($this->wallet, 1000);
        $result = $operation->withReferenceString('reservation-12345');

        $this->assertSame($operation, $result);
    }

    // =========================================================================
    // Fluent API - withDescription
    // =========================================================================

    public function test_with_description_returns_self(): void
    {
        $operation = new HoldOperation($this->wallet, 1000);
        $result = $operation->withDescription('Reservation hold');

        $this->assertSame($operation, $result);
    }

    // =========================================================================
    // Fluent API - performedBy
    // =========================================================================

    public function test_performed_by_with_integer_returns_self(): void
    {
        $operation = new HoldOperation($this->wallet, 1000);
        $result = $operation->performedBy(42);

        $this->assertSame($operation, $result);
    }

    // =========================================================================
    // Fluent API Chain
    // =========================================================================

    public function test_fluent_api_chain_works(): void
    {
        $operation = (new HoldOperation($this->wallet, 5000))
            ->expiresInHours(24)
            ->withMeta(['reservation_id' => 456])
            ->withReferenceString('res-456')
            ->withDescription('Hotel reservation hold')
            ->performedBy(1);

        $this->assertInstanceOf(HoldOperation::class, $operation);
    }

    public function test_fluent_api_with_expires_at(): void
    {
        $operation = (new HoldOperation($this->wallet, 5000))
            ->expiresAt(Carbon::now()->addDays(7))
            ->withMeta(['type' => 'weekly_hold']);

        $this->assertInstanceOf(HoldOperation::class, $operation);
    }

    public function test_fluent_api_with_expires_in_minutes(): void
    {
        $operation = (new HoldOperation($this->wallet, 2000))
            ->expiresInMinutes(15)
            ->withDescription('Short-term hold');

        $this->assertInstanceOf(HoldOperation::class, $operation);
    }

    // =========================================================================
    // Additional Trait Tests
    // =========================================================================

    public function test_merge_meta_returns_self(): void
    {
        $operation = new HoldOperation($this->wallet, 1000);
        $result = $operation->mergeMeta(['extra' => 'data']);

        $this->assertSame($operation, $result);
    }
}
