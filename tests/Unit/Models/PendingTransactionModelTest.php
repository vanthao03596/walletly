<?php

declare(strict_types=1);

namespace Wallet\Tests\Unit\Models;

use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;
use Wallet\Models\PendingTransaction;
use Wallet\Models\WalletTransaction;

/**
 * Unit tests for PendingTransaction model.
 * Tests status checks, expiry methods, and time calculations.
 */
class PendingTransactionModelTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Set a fixed test time for consistent results
        Carbon::setTestNow(Carbon::parse('2026-02-05 12:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // =========================================================================
    // Status Checks - isPending
    // =========================================================================

    public function test_is_pending_returns_true_for_pending_status(): void
    {
        $transaction = new PendingTransaction([
            'status' => WalletTransaction::STATUS_PENDING,
        ]);

        $this->assertTrue($transaction->isPending());
    }

    public function test_is_pending_returns_false_for_completed_status(): void
    {
        $transaction = new PendingTransaction([
            'status' => WalletTransaction::STATUS_COMPLETED,
        ]);

        $this->assertFalse($transaction->isPending());
    }

    public function test_is_pending_returns_false_for_cancelled_status(): void
    {
        $transaction = new PendingTransaction([
            'status' => WalletTransaction::STATUS_CANCELLED,
        ]);

        $this->assertFalse($transaction->isPending());
    }

    // =========================================================================
    // Status Checks - isConfirmed
    // =========================================================================

    public function test_is_confirmed_returns_true_for_completed_status(): void
    {
        $transaction = new PendingTransaction([
            'status' => WalletTransaction::STATUS_COMPLETED,
        ]);

        $this->assertTrue($transaction->isConfirmed());
    }

    public function test_is_confirmed_returns_false_for_pending_status(): void
    {
        $transaction = new PendingTransaction([
            'status' => WalletTransaction::STATUS_PENDING,
        ]);

        $this->assertFalse($transaction->isConfirmed());
    }

    public function test_is_confirmed_returns_false_for_cancelled_status(): void
    {
        $transaction = new PendingTransaction([
            'status' => WalletTransaction::STATUS_CANCELLED,
        ]);

        $this->assertFalse($transaction->isConfirmed());
    }

    // =========================================================================
    // Status Checks - isCancelled
    // =========================================================================

    public function test_is_cancelled_returns_true_for_cancelled_status(): void
    {
        $transaction = new PendingTransaction([
            'status' => WalletTransaction::STATUS_CANCELLED,
        ]);

        $this->assertTrue($transaction->isCancelled());
    }

    public function test_is_cancelled_returns_false_for_pending_status(): void
    {
        $transaction = new PendingTransaction([
            'status' => WalletTransaction::STATUS_PENDING,
        ]);

        $this->assertFalse($transaction->isCancelled());
    }

    public function test_is_cancelled_returns_false_for_completed_status(): void
    {
        $transaction = new PendingTransaction([
            'status' => WalletTransaction::STATUS_COMPLETED,
        ]);

        $this->assertFalse($transaction->isCancelled());
    }

    // =========================================================================
    // Expiry Checks - isExpired
    // =========================================================================

    public function test_is_expired_returns_false_with_null_expiry(): void
    {
        $transaction = new PendingTransaction([
            'expires_at' => null,
        ]);

        $this->assertFalse($transaction->isExpired());
    }

    public function test_is_expired_returns_false_with_future_expiry(): void
    {
        $transaction = new PendingTransaction([
            'expires_at' => Carbon::now()->addHours(2),
        ]);

        $this->assertFalse($transaction->isExpired());
    }

    public function test_is_expired_returns_true_with_past_expiry(): void
    {
        $transaction = new PendingTransaction([
            'expires_at' => Carbon::now()->subHours(1),
        ]);

        $this->assertTrue($transaction->isExpired());
    }

    public function test_is_expired_returns_true_with_exact_past_moment(): void
    {
        $transaction = new PendingTransaction([
            'expires_at' => Carbon::now()->subSecond(),
        ]);

        $this->assertTrue($transaction->isExpired());
    }

    // =========================================================================
    // Time Methods - getRemainingTime
    // =========================================================================

    public function test_get_remaining_time_with_null_expiry_returns_null(): void
    {
        $transaction = new PendingTransaction([
            'expires_at' => null,
        ]);

        $this->assertNull($transaction->getRemainingTime());
    }

    public function test_get_remaining_time_with_past_expiry_returns_null(): void
    {
        $transaction = new PendingTransaction([
            'expires_at' => Carbon::now()->subHours(1),
        ]);

        $this->assertNull($transaction->getRemainingTime());
    }

    public function test_get_remaining_time_with_future_expiry_returns_date_interval(): void
    {
        $transaction = new PendingTransaction([
            'expires_at' => Carbon::now()->addHours(2),
        ]);

        $remaining = $transaction->getRemainingTime();

        $this->assertInstanceOf(\DateInterval::class, $remaining);
        $this->assertSame(2, $remaining->h);
    }

    public function test_get_remaining_time_with_minutes_precision(): void
    {
        $transaction = new PendingTransaction([
            'expires_at' => Carbon::now()->addMinutes(30),
        ]);

        $remaining = $transaction->getRemainingTime();

        $this->assertInstanceOf(\DateInterval::class, $remaining);
        $this->assertSame(30, $remaining->i);
    }

    // =========================================================================
    // Inheritance from WalletTransaction
    // =========================================================================

    public function test_pending_transaction_extends_wallet_transaction(): void
    {
        $transaction = new PendingTransaction;

        $this->assertInstanceOf(WalletTransaction::class, $transaction);
    }

    public function test_pending_transaction_inherits_casts_from_wallet_transaction(): void
    {
        $pending = new PendingTransaction;
        $transaction = new WalletTransaction;

        $this->assertSame($transaction->getCasts(), $pending->getCasts());
    }

    // =========================================================================
    // Attribute Casting Configuration
    // =========================================================================

    /**
     * Get casts from protected method via reflection.
     */
    private function getModelCasts(PendingTransaction $transaction): array
    {
        $reflection = new \ReflectionClass($transaction);
        $method = $reflection->getMethod('casts');
        $method->setAccessible(true);

        return $method->invoke($transaction);
    }

    public function test_casts_include_expires_at_as_datetime(): void
    {
        $transaction = new PendingTransaction;
        $casts = $this->getModelCasts($transaction);

        $this->assertArrayHasKey('expires_at', $casts);
        $this->assertSame('datetime', $casts['expires_at']);
    }

    public function test_expires_at_null_is_preserved(): void
    {
        $transaction = new PendingTransaction([
            'expires_at' => null,
        ]);

        $this->assertNull($transaction->expires_at);
    }
}
