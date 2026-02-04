<?php

declare(strict_types=1);

namespace Wallet\Tests\Unit\Testing;

use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;
use Wallet\Exceptions\HoldAlreadyProcessedException;
use Wallet\Exceptions\HoldExpiredException;
use Wallet\Testing\FakeHold;
use Wallet\Testing\FakeWallet;

/**
 * Unit tests for FakeHold.
 * Tests constructor, status checks, confirm/cancel operations, and expiry.
 */
class FakeHoldTest extends TestCase
{
    private FakeWallet $wallet;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-02-05 12:00:00'));

        // Reset ID counter before each test
        FakeHold::resetIdCounter();

        $this->wallet = new FakeWallet([
            'id' => 1,
            'balance' => 10000,
            'held_amount' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        FakeHold::resetIdCounter();
        parent::tearDown();
    }

    // =========================================================================
    // Constructor
    // =========================================================================

    public function test_constructor_sets_wallet_and_amount(): void
    {
        $hold = new FakeHold($this->wallet, 5000);

        $this->assertSame($this->wallet, $hold->wallet);
        $this->assertSame(5000, $hold->amount);
    }

    public function test_constructor_increments_id(): void
    {
        $hold1 = new FakeHold($this->wallet, 1000);
        $hold2 = new FakeHold($this->wallet, 2000);
        $hold3 = new FakeHold($this->wallet, 3000);

        $this->assertSame(1, $hold1->id);
        $this->assertSame(2, $hold2->id);
        $this->assertSame(3, $hold3->id);
    }

    public function test_status_defaults_to_pending(): void
    {
        $hold = new FakeHold($this->wallet, 5000);

        $this->assertSame('pending', $hold->status);
    }

    public function test_expires_at_defaults_to_null(): void
    {
        $hold = new FakeHold($this->wallet, 5000);

        $this->assertNull($hold->expires_at);
    }

    public function test_expires_at_accepts_carbon_instance(): void
    {
        $expiresAt = Carbon::now()->addHours(2);
        $hold = new FakeHold($this->wallet, 5000, ['expires_at' => $expiresAt]);

        $this->assertInstanceOf(Carbon::class, $hold->expires_at);
        $this->assertTrue($hold->expires_at->equalTo($expiresAt));
    }

    // =========================================================================
    // Status Checks - isPending
    // =========================================================================

    public function test_is_pending_returns_true_for_pending(): void
    {
        $hold = new FakeHold($this->wallet, 5000);

        $this->assertTrue($hold->isPending());
    }

    public function test_is_pending_returns_false_for_confirmed(): void
    {
        $this->wallet->held_amount = 5000;
        $hold = new FakeHold($this->wallet, 5000);
        $hold->confirm();

        $this->assertFalse($hold->isPending());
    }

    public function test_is_pending_returns_false_for_cancelled(): void
    {
        $this->wallet->held_amount = 5000;
        $hold = new FakeHold($this->wallet, 5000);
        $hold->cancel();

        $this->assertFalse($hold->isPending());
    }

    // =========================================================================
    // Status Checks - isConfirmed
    // =========================================================================

    public function test_is_confirmed_returns_true_for_completed(): void
    {
        $this->wallet->held_amount = 5000;
        $hold = new FakeHold($this->wallet, 5000);
        $hold->confirm();

        $this->assertTrue($hold->isConfirmed());
    }

    public function test_is_confirmed_returns_false_for_pending(): void
    {
        $hold = new FakeHold($this->wallet, 5000);

        $this->assertFalse($hold->isConfirmed());
    }

    public function test_is_confirmed_returns_false_for_cancelled(): void
    {
        $this->wallet->held_amount = 5000;
        $hold = new FakeHold($this->wallet, 5000);
        $hold->cancel();

        $this->assertFalse($hold->isConfirmed());
    }

    // =========================================================================
    // Status Checks - isCancelled
    // =========================================================================

    public function test_is_cancelled_returns_true_for_cancelled(): void
    {
        $this->wallet->held_amount = 5000;
        $hold = new FakeHold($this->wallet, 5000);
        $hold->cancel();

        $this->assertTrue($hold->isCancelled());
    }

    public function test_is_cancelled_returns_false_for_pending(): void
    {
        $hold = new FakeHold($this->wallet, 5000);

        $this->assertFalse($hold->isCancelled());
    }

    public function test_is_cancelled_returns_false_for_completed(): void
    {
        $this->wallet->held_amount = 5000;
        $hold = new FakeHold($this->wallet, 5000);
        $hold->confirm();

        $this->assertFalse($hold->isCancelled());
    }

    // =========================================================================
    // Expiry Checks - isExpired
    // =========================================================================

    public function test_is_expired_returns_false_when_no_expiry(): void
    {
        $hold = new FakeHold($this->wallet, 5000);

        $this->assertFalse($hold->isExpired());
    }

    public function test_is_expired_returns_false_when_future_expiry(): void
    {
        $hold = new FakeHold($this->wallet, 5000, [
            'expires_at' => Carbon::now()->addHours(2),
        ]);

        $this->assertFalse($hold->isExpired());
    }

    public function test_is_expired_returns_true_when_past_expiry(): void
    {
        $hold = new FakeHold($this->wallet, 5000, [
            'expires_at' => Carbon::now()->subHours(1),
        ]);

        $this->assertTrue($hold->isExpired());
    }

    // =========================================================================
    // Confirm Operation
    // =========================================================================

    public function test_confirm_changes_status_to_completed(): void
    {
        $this->wallet->held_amount = 5000;
        $hold = new FakeHold($this->wallet, 5000);

        $hold->confirm();

        $this->assertSame('completed', $hold->status);
    }

    public function test_confirm_releases_held_amount(): void
    {
        $this->wallet->held_amount = 5000;
        $hold = new FakeHold($this->wallet, 5000);

        $hold->confirm();

        $this->assertSame(0, $this->wallet->held_amount);
    }

    public function test_confirm_deducts_from_balance(): void
    {
        $this->wallet->balance = 10000;
        $this->wallet->held_amount = 3000;
        $hold = new FakeHold($this->wallet, 3000);

        $hold->confirm();

        $this->assertSame(7000, $this->wallet->balance);
    }

    public function test_confirm_returns_self(): void
    {
        $this->wallet->held_amount = 5000;
        $hold = new FakeHold($this->wallet, 5000);

        $result = $hold->confirm();

        $this->assertSame($hold, $result);
    }

    public function test_confirm_throws_when_already_confirmed(): void
    {
        $this->wallet->held_amount = 5000;
        $hold = new FakeHold($this->wallet, 5000);
        $hold->confirm();

        $this->expectException(HoldAlreadyProcessedException::class);

        $hold->confirm();
    }

    public function test_confirm_throws_when_already_cancelled(): void
    {
        $this->wallet->held_amount = 5000;
        $hold = new FakeHold($this->wallet, 5000);
        $hold->cancel();

        $this->expectException(HoldAlreadyProcessedException::class);

        $hold->confirm();
    }

    public function test_confirm_throws_when_expired(): void
    {
        $this->wallet->held_amount = 5000;
        $hold = new FakeHold($this->wallet, 5000, [
            'expires_at' => Carbon::now()->subHours(1),
        ]);

        $this->expectException(HoldExpiredException::class);

        $hold->confirm();
    }

    // =========================================================================
    // Cancel Operation
    // =========================================================================

    public function test_cancel_changes_status_to_cancelled(): void
    {
        $this->wallet->held_amount = 5000;
        $hold = new FakeHold($this->wallet, 5000);

        $hold->cancel();

        $this->assertSame('cancelled', $hold->status);
    }

    public function test_cancel_releases_held_amount(): void
    {
        $this->wallet->held_amount = 5000;
        $hold = new FakeHold($this->wallet, 5000);

        $hold->cancel();

        $this->assertSame(0, $this->wallet->held_amount);
    }

    public function test_cancel_does_not_deduct_balance(): void
    {
        $this->wallet->balance = 10000;
        $this->wallet->held_amount = 3000;
        $hold = new FakeHold($this->wallet, 3000);

        $hold->cancel();

        $this->assertSame(10000, $this->wallet->balance);
    }

    public function test_cancel_returns_self(): void
    {
        $this->wallet->held_amount = 5000;
        $hold = new FakeHold($this->wallet, 5000);

        $result = $hold->cancel();

        $this->assertSame($hold, $result);
    }

    public function test_cancel_throws_when_already_cancelled(): void
    {
        $this->wallet->held_amount = 5000;
        $hold = new FakeHold($this->wallet, 5000);
        $hold->cancel();

        $this->expectException(HoldAlreadyProcessedException::class);

        $hold->cancel();
    }

    public function test_cancel_throws_when_already_confirmed(): void
    {
        $this->wallet->held_amount = 5000;
        $hold = new FakeHold($this->wallet, 5000);
        $hold->confirm();

        $this->expectException(HoldAlreadyProcessedException::class);

        $hold->cancel();
    }

    // =========================================================================
    // Reset ID Counter
    // =========================================================================

    public function test_reset_id_counter_resets_to_zero(): void
    {
        // Create some holds
        new FakeHold($this->wallet, 1000);
        new FakeHold($this->wallet, 2000);

        // Reset
        FakeHold::resetIdCounter();

        // Next hold should be ID 1
        $hold = new FakeHold($this->wallet, 3000);
        $this->assertSame(1, $hold->id);
    }
}
