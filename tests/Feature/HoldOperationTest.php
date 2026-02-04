<?php

declare(strict_types=1);

namespace Wallet\Tests\Feature;

use Illuminate\Support\Carbon;
use Wallet\Exceptions\InsufficientBalanceException;
use Wallet\Models\PendingTransaction;
use Wallet\Models\WalletTransaction;
use Wallet\Tests\TestCase;

class HoldOperationTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // =========================================================================
    // Basic Hold Tests
    // =========================================================================

    public function test_hold_increases_held_amount(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $wallet->hold(3000)->execute();

        $this->assertEquals(3000, $wallet->fresh()->getHeldAmount());
    }

    public function test_hold_does_not_change_balance(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $wallet->hold(3000)->execute();

        $this->assertEquals(10000, $wallet->fresh()->getBalance());
    }

    public function test_hold_creates_pending_transaction(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $hold = $wallet->hold(3000)->execute();

        $this->assertInstanceOf(PendingTransaction::class, $hold);
        $this->assertEquals(WalletTransaction::TYPE_HOLD, $hold->type);
    }

    public function test_hold_transaction_has_correct_type(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $hold = $wallet->hold(3000)->execute();

        $this->assertEquals(WalletTransaction::TYPE_HOLD, $hold->type);
    }

    public function test_hold_transaction_status_is_pending(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $hold = $wallet->hold(3000)->execute();

        $this->assertEquals(WalletTransaction::STATUS_PENDING, $hold->status);
    }

    // =========================================================================
    // Available Balance Tests
    // =========================================================================

    public function test_hold_reduces_available_balance(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $wallet->hold(3000)->execute();

        $this->assertEquals(7000, $wallet->fresh()->getAvailableBalance());
    }

    public function test_cannot_hold_more_than_available_balance(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $this->expectException(InsufficientBalanceException::class);

        $wallet->hold(15000)->execute();
    }

    public function test_can_hold_exact_available_balance(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $hold = $wallet->hold(10000)->execute();

        $this->assertEquals(10000, $wallet->fresh()->getHeldAmount());
        $this->assertEquals(0, $wallet->fresh()->getAvailableBalance());
    }

    public function test_multiple_holds_accumulate_held_amount(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $wallet->hold(2000)->execute();
        $wallet->hold(3000)->execute();

        $this->assertEquals(5000, $wallet->fresh()->getHeldAmount());
        $this->assertEquals(5000, $wallet->fresh()->getAvailableBalance());
    }

    // =========================================================================
    // Expiry Configuration Tests
    // =========================================================================

    public function test_hold_with_expires_at(): void
    {
        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $expiryTime = Carbon::parse('2026-02-05 12:00:00');
        $hold = $wallet->hold(3000)
            ->expiresAt($expiryTime)
            ->execute();

        $this->assertEquals($expiryTime->toDateTimeString(), $hold->expires_at->toDateTimeString());
    }

    public function test_hold_with_expires_in_hours(): void
    {
        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $hold = $wallet->hold(3000)
            ->expiresInHours(2)
            ->execute();

        $this->assertEquals('2026-02-05 12:00:00', $hold->expires_at->toDateTimeString());
    }

    public function test_hold_with_expires_in_minutes(): void
    {
        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $hold = $wallet->hold(3000)
            ->expiresInMinutes(30)
            ->execute();

        $this->assertEquals('2026-02-05 10:30:00', $hold->expires_at->toDateTimeString());
    }

    public function test_hold_without_expiry(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        // Ensure no default expiry in config
        config(['wallet.holds.default_expiry_hours' => null]);

        $hold = $wallet->hold(3000)->execute();

        $this->assertNull($hold->expires_at);
    }

    // =========================================================================
    // Fluent API Tests
    // =========================================================================

    public function test_hold_with_description(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $hold = $wallet->hold(3000)
            ->withDescription('Order reservation')
            ->execute();

        $this->assertEquals('Order reservation', $hold->description);
    }

    public function test_hold_with_reference_model(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $refUser = $this->createUser(['email' => 'ref@example.com']);

        $hold = $wallet->hold(3000)
            ->withReference($refUser)
            ->execute();

        $this->assertEquals($refUser->getMorphClass(), $hold->reference_type);
        $this->assertEquals($refUser->id, $hold->reference_id);
    }

    public function test_hold_with_reference_string(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $hold = $wallet->hold(3000)
            ->withReferenceString('ORDER-12345')
            ->execute();

        $this->assertEquals('ORDER-12345', $hold->reference_string);
    }

    public function test_hold_with_performed_by(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $hold = $wallet->hold(3000)
            ->performedBy(42)
            ->execute();

        $this->assertEquals(42, $hold->performed_by);
    }

    // =========================================================================
    // Validation Tests
    // =========================================================================

    public function test_hold_throws_insufficient_balance(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 5000]);

        $this->expectException(InsufficientBalanceException::class);

        $wallet->hold(10000)->execute();
    }

    public function test_hold_respects_existing_holds(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        // First hold
        $wallet->hold(6000)->execute();

        // Second hold should fail - only 4000 available
        $this->expectException(InsufficientBalanceException::class);
        $wallet->hold(5000)->execute();
    }

    // =========================================================================
    // Wallet Refresh Tests
    // =========================================================================

    public function test_original_wallet_instance_refreshed_after_hold(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $this->assertEquals(0, $wallet->getHeldAmount());

        $wallet->hold(3000)->execute();

        $this->assertEquals(3000, $wallet->getHeldAmount());
    }

    // =========================================================================
    // Hold Amount Tests
    // =========================================================================

    public function test_hold_records_correct_amount(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $hold = $wallet->hold(3000)->execute();

        $this->assertEquals(3000, $hold->amount);
    }

    public function test_hold_records_balance_unchanged(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $hold = $wallet->hold(3000)->execute();

        // Balance doesn't change for holds
        $this->assertEquals(10000, $hold->balance_before);
        $this->assertEquals(10000, $hold->balance_after);
    }
}
