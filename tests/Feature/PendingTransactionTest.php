<?php

declare(strict_types=1);

namespace Wallet\Tests\Feature;

use Illuminate\Support\Carbon;
use Wallet\Exceptions\HoldAlreadyProcessedException;
use Wallet\Exceptions\HoldExpiredException;
use Wallet\Models\PendingTransaction;
use Wallet\Models\WalletTransaction;
use Wallet\Tests\TestCase;

class PendingTransactionTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // =========================================================================
    // Confirm - Basic Tests
    // =========================================================================

    public function test_confirm_deducts_balance(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $hold->confirm();

        $this->assertEquals(7000, $wallet->fresh()->getBalance());
    }

    public function test_confirm_releases_held_amount(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $hold->confirm();

        $this->assertEquals(0, $wallet->fresh()->getHeldAmount());
    }

    public function test_confirm_updates_hold_status_to_completed(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $hold->confirm();

        $updatedHold = WalletTransaction::withoutGlobalScopes()->find($hold->id);
        $this->assertEquals(WalletTransaction::STATUS_COMPLETED, $updatedHold->status);
    }

    public function test_confirm_creates_confirm_transaction(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $confirmTx = $hold->confirm();

        $this->assertEquals(WalletTransaction::TYPE_CONFIRM, $confirmTx->type);
        $this->assertEquals(WalletTransaction::STATUS_COMPLETED, $confirmTx->status);
    }

    public function test_confirm_transaction_linked_to_hold(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $confirmTx = $hold->confirm();

        $this->assertEquals($hold->id, $confirmTx->related_transaction_id);
    }

    // =========================================================================
    // Confirm - Transaction Details Tests
    // =========================================================================

    public function test_confirm_transaction_has_correct_type(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $confirmTx = $hold->confirm();

        $this->assertEquals(WalletTransaction::TYPE_CONFIRM, $confirmTx->type);
    }

    public function test_confirm_transaction_has_correct_amount(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $confirmTx = $hold->confirm();

        $this->assertEquals(3000, $confirmTx->amount);
    }

    public function test_confirm_transaction_records_balance_change(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $confirmTx = $hold->confirm();

        $this->assertEquals(10000, $confirmTx->balance_before);
        $this->assertEquals(7000, $confirmTx->balance_after);
    }

    public function test_confirm_transaction_preserves_reference(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)
            ->withReferenceString('ORDER-123')
            ->execute();

        $confirmTx = $hold->confirm();

        $this->assertEquals('ORDER-123', $confirmTx->reference_string);
    }

    // =========================================================================
    // Confirm - With Options Tests
    // =========================================================================

    public function test_confirm_with_description_override(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $confirmTx = $hold->confirm(['description' => 'Payment completed']);

        $this->assertEquals('Payment completed', $confirmTx->description);
    }

    public function test_confirm_with_performed_by(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $confirmTx = $hold->confirm(['performed_by' => 99]);

        $this->assertEquals(99, $confirmTx->performed_by);
    }

    // =========================================================================
    // Confirm - Validation Tests
    // =========================================================================

    public function test_confirm_throws_when_already_confirmed(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();
        $hold->confirm();

        $this->expectException(HoldAlreadyProcessedException::class);

        // Re-fetch to simulate different process
        $staleHold = PendingTransaction::withoutGlobalScopes()->find($hold->id);
        $staleHold->confirm();
    }

    public function test_confirm_throws_when_already_cancelled(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();
        $hold->cancel();

        $this->expectException(HoldAlreadyProcessedException::class);

        $staleHold = PendingTransaction::withoutGlobalScopes()->find($hold->id);
        $staleHold->confirm();
    }

    /**
     * @group datetime
     */
    public function test_confirm_throws_when_expired(): void
    {
        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)
            ->expiresInMinutes(30)
            ->execute();

        // Move time past expiry
        Carbon::setTestNow('2026-02-05 11:00:00');

        $this->expectException(HoldExpiredException::class);

        // Re-fetch to simulate fresh access
        $expiredHold = PendingTransaction::find($hold->id);
        $expiredHold->confirm();
    }

    // =========================================================================
    // Confirm - Balance Integrity Tests
    // =========================================================================

    public function test_confirm_final_balance_correct(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $hold->confirm();

        $freshWallet = $wallet->fresh();
        $this->assertEquals(7000, $freshWallet->getBalance());
        $this->assertEquals(0, $freshWallet->getHeldAmount());
        $this->assertEquals(7000, $freshWallet->getAvailableBalance());
    }

    public function test_confirm_available_balance_increases(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        // Create two holds
        $hold1 = $wallet->hold(2000)->execute();
        $hold2 = $wallet->hold(3000)->execute();

        // Available is 5000 (10000 - 2000 - 3000)
        $this->assertEquals(5000, $wallet->fresh()->getAvailableBalance());

        // Confirm first hold
        $hold1->confirm();

        // Balance is now 8000, held is 3000, available is 5000
        $freshWallet = $wallet->fresh();
        $this->assertEquals(8000, $freshWallet->getBalance());
        $this->assertEquals(3000, $freshWallet->getHeldAmount());
        $this->assertEquals(5000, $freshWallet->getAvailableBalance());
    }

    // =========================================================================
    // Cancel - Basic Tests
    // =========================================================================

    public function test_cancel_releases_held_amount(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $hold->cancel();

        $this->assertEquals(0, $wallet->fresh()->getHeldAmount());
    }

    public function test_cancel_does_not_change_balance(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $hold->cancel();

        $this->assertEquals(10000, $wallet->fresh()->getBalance());
    }

    public function test_cancel_updates_hold_status_to_cancelled(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $hold->cancel();

        $updatedHold = WalletTransaction::withoutGlobalScopes()->find($hold->id);
        $this->assertEquals(WalletTransaction::STATUS_CANCELLED, $updatedHold->status);
    }

    public function test_cancel_creates_cancel_transaction(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $cancelTx = $hold->cancel();

        $this->assertEquals(WalletTransaction::TYPE_CANCEL, $cancelTx->type);
        $this->assertEquals(WalletTransaction::STATUS_COMPLETED, $cancelTx->status);
    }

    public function test_cancel_transaction_linked_to_hold(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $cancelTx = $hold->cancel();

        $this->assertEquals($hold->id, $cancelTx->related_transaction_id);
    }

    // =========================================================================
    // Cancel - Transaction Details Tests
    // =========================================================================

    public function test_cancel_transaction_has_correct_type(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $cancelTx = $hold->cancel();

        $this->assertEquals(WalletTransaction::TYPE_CANCEL, $cancelTx->type);
    }

    public function test_cancel_transaction_balance_unchanged(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $cancelTx = $hold->cancel();

        $this->assertEquals(10000, $cancelTx->balance_before);
        $this->assertEquals(10000, $cancelTx->balance_after);
    }

    public function test_cancel_transaction_preserves_reference(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)
            ->withReferenceString('ORDER-456')
            ->execute();

        $cancelTx = $hold->cancel();

        $this->assertEquals('ORDER-456', $cancelTx->reference_string);
    }

    // =========================================================================
    // Cancel - Validation Tests
    // =========================================================================

    public function test_cancel_throws_when_already_confirmed(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();
        $hold->confirm();

        $this->expectException(HoldAlreadyProcessedException::class);

        $staleHold = PendingTransaction::withoutGlobalScopes()->find($hold->id);
        $staleHold->cancel();
    }

    public function test_cancel_throws_when_already_cancelled(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();
        $hold->cancel();

        $this->expectException(HoldAlreadyProcessedException::class);

        $staleHold = PendingTransaction::withoutGlobalScopes()->find($hold->id);
        $staleHold->cancel();
    }

    public function test_cancel_can_cancel_expired_hold(): void
    {
        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)
            ->expiresInMinutes(30)
            ->execute();

        // Move time past expiry
        Carbon::setTestNow('2026-02-05 11:00:00');

        // Cancel should still work for expired holds
        $cancelTx = $hold->cancel();

        $this->assertEquals(WalletTransaction::TYPE_CANCEL, $cancelTx->type);
        $this->assertEquals(0, $wallet->fresh()->getHeldAmount());
    }

    // =========================================================================
    // Cancel - Balance Integrity Tests
    // =========================================================================

    public function test_cancel_restores_available_balance(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $this->assertEquals(7000, $wallet->fresh()->getAvailableBalance());

        $hold->cancel();

        $this->assertEquals(10000, $wallet->fresh()->getAvailableBalance());
    }

    // =========================================================================
    // Status Methods Tests
    // =========================================================================

    public function test_is_pending_true_for_new_hold(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $this->assertTrue($hold->isPending());
    }

    public function test_is_pending_false_after_confirm(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();
        $hold->confirm();

        $updatedHold = WalletTransaction::withoutGlobalScopes()->find($hold->id);
        $this->assertFalse($updatedHold->status === WalletTransaction::STATUS_PENDING);
    }

    public function test_is_confirmed_true_after_confirm(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();
        $hold->confirm();

        $updatedHold = WalletTransaction::withoutGlobalScopes()->find($hold->id);
        $this->assertEquals(WalletTransaction::STATUS_COMPLETED, $updatedHold->status);
    }

    public function test_is_cancelled_true_after_cancel(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();
        $hold->cancel();

        $updatedHold = WalletTransaction::withoutGlobalScopes()->find($hold->id);
        $this->assertEquals(WalletTransaction::STATUS_CANCELLED, $updatedHold->status);
    }

    // =========================================================================
    // Expiry Methods Tests
    // =========================================================================

    public function test_is_expired_false_when_no_expiry(): void
    {
        config(['wallet.holds.default_expiry_hours' => null]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $this->assertFalse($hold->isExpired());
    }

    public function test_is_expired_false_when_future_expiry(): void
    {
        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)
            ->expiresInMinutes(30)
            ->execute();

        $this->assertFalse($hold->isExpired());
    }

    public function test_is_expired_true_when_past_expiry(): void
    {
        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)
            ->expiresInMinutes(30)
            ->execute();

        Carbon::setTestNow('2026-02-05 11:00:00');

        $this->assertTrue($hold->isExpired());
    }

    public function test_get_remaining_time_returns_interval(): void
    {
        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)
            ->expiresInMinutes(30)
            ->execute();

        $remaining = $hold->getRemainingTime();

        $this->assertInstanceOf(\DateInterval::class, $remaining);
    }

    public function test_get_remaining_time_null_when_no_expiry(): void
    {
        config(['wallet.holds.default_expiry_hours' => null]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $this->assertNull($hold->getRemainingTime());
    }

    public function test_get_remaining_time_null_when_expired(): void
    {
        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)
            ->expiresInMinutes(30)
            ->execute();

        Carbon::setTestNow('2026-02-05 11:00:00');

        $this->assertNull($hold->getRemainingTime());
    }

    // =========================================================================
    // Global Scope Tests
    // =========================================================================

    public function test_pending_transaction_only_returns_pending_holds(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $hold1 = $wallet->hold(2000)->execute();
        $hold2 = $wallet->hold(3000)->execute();
        $hold2->confirm();

        // Only pending holds returned
        $pendingHolds = PendingTransaction::where('wallet_id', $wallet->id)->get();
        $this->assertCount(1, $pendingHolds);
        $this->assertEquals($hold1->id, $pendingHolds->first()->id);
    }

    public function test_can_query_without_global_scope(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $hold = $wallet->hold(3000)->execute();
        $hold->confirm();

        // With global scope - not found
        $this->assertNull(PendingTransaction::find($hold->id));

        // Without global scope - found
        $found = WalletTransaction::withoutGlobalScopes()->find($hold->id);
        $this->assertNotNull($found);
    }

    // =========================================================================
    // Complex Scenarios Tests
    // =========================================================================

    public function test_multiple_holds_on_same_wallet(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $hold1 = $wallet->hold(2000)->execute();
        $hold2 = $wallet->hold(3000)->execute();
        $hold3 = $wallet->hold(1000)->execute();

        $freshWallet = $wallet->fresh();
        $this->assertEquals(6000, $freshWallet->getHeldAmount());
        $this->assertEquals(4000, $freshWallet->getAvailableBalance());
    }

    public function test_confirm_one_hold_others_remain(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $hold1 = $wallet->hold(2000)->execute();
        $hold2 = $wallet->hold(3000)->execute();

        $hold1->confirm();

        $freshWallet = $wallet->fresh();
        $this->assertEquals(8000, $freshWallet->getBalance());
        $this->assertEquals(3000, $freshWallet->getHeldAmount());
        $this->assertEquals(5000, $freshWallet->getAvailableBalance());
    }

    public function test_cancel_one_hold_others_remain(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $hold1 = $wallet->hold(2000)->execute();
        $hold2 = $wallet->hold(3000)->execute();

        $hold1->cancel();

        $freshWallet = $wallet->fresh();
        $this->assertEquals(10000, $freshWallet->getBalance());
        $this->assertEquals(3000, $freshWallet->getHeldAmount());
        $this->assertEquals(7000, $freshWallet->getAvailableBalance());
    }

    public function test_deposit_after_hold_increases_available(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $wallet->hold(6000)->execute();

        $this->assertEquals(4000, $wallet->fresh()->getAvailableBalance());

        $wallet->deposit(5000)->execute();

        $this->assertEquals(9000, $wallet->fresh()->getAvailableBalance());
    }

    public function test_cannot_withdraw_held_amount(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $wallet->hold(6000)->execute();

        $this->expectException(\Wallet\Exceptions\InsufficientBalanceException::class);

        // Available is 4000, trying to withdraw 5000
        $wallet->withdraw(5000)->execute();
    }

    public function test_can_withdraw_available_after_hold(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $wallet->hold(6000)->execute();

        // Available is 4000, withdraw 3000
        $wallet->withdraw(3000)->execute();

        $freshWallet = $wallet->fresh();
        $this->assertEquals(7000, $freshWallet->getBalance());
        $this->assertEquals(6000, $freshWallet->getHeldAmount());
        $this->assertEquals(1000, $freshWallet->getAvailableBalance());
    }
}
