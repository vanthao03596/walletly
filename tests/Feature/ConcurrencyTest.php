<?php

declare(strict_types=1);

namespace Wallet\Tests\Feature;

use Wallet\Exceptions\HoldAlreadyProcessedException;
use Wallet\Exceptions\InsufficientBalanceException;
use Wallet\Models\PendingTransaction;
use Wallet\Models\WalletTransaction;
use Wallet\Tests\TestCase;
use Wallet\Wallet;

/**
 * Tests for concurrent operation safety and race condition prevention.
 *
 * Note: True concurrency testing requires multiple processes/threads.
 * These tests simulate concurrent access patterns and verify that
 * the locking mechanisms prevent invalid states.
 */
class ConcurrencyTest extends TestCase
{
    // =========================================================================
    // Sequential Operation Tests (Simulated Concurrency)
    // =========================================================================

    public function test_concurrent_holds_respect_available_balance(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        // First hold takes 6000
        $wallet->hold(6000)->execute();

        // Second hold should fail - only 4000 available
        $this->expectException(InsufficientBalanceException::class);

        $wallet->hold(6000)->execute();
    }

    public function test_concurrent_withdraws_respect_balance(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        // First withdraw takes 6000
        $wallet->withdraw(6000)->execute();

        // Second withdraw should fail - only 4000 left
        $this->expectException(InsufficientBalanceException::class);

        $wallet->withdraw(6000)->execute();
    }

    public function test_concurrent_transfers_respect_balance(): void
    {
        $user1 = $this->createUser(['email' => 'u1@test.com']);
        $user2 = $this->createUser(['email' => 'u2@test.com']);
        $source = $user1->createWallet('default', ['balance' => 10000]);
        $target = $user2->createWallet('default', ['balance' => 0]);

        // First transfer takes 6000
        $source->transfer(6000)->to($target)->execute();

        // Second transfer should fail
        $this->expectException(InsufficientBalanceException::class);

        $source->transfer(6000)->to($target)->execute();
    }

    // =========================================================================
    // Double Processing Prevention Tests
    // =========================================================================

    public function test_cannot_confirm_hold_twice(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(5000)->execute();

        // First confirm succeeds
        $hold->confirm();

        // Second confirm should fail
        $this->expectException(HoldAlreadyProcessedException::class);

        // Re-fetch to simulate different process
        $staleHold = PendingTransaction::withoutGlobalScopes()->find($hold->id);
        $staleHold->confirm();
    }

    public function test_cannot_cancel_hold_twice(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(5000)->execute();

        // First cancel succeeds
        $hold->cancel();

        // Second cancel should fail
        $this->expectException(HoldAlreadyProcessedException::class);

        $staleHold = PendingTransaction::withoutGlobalScopes()->find($hold->id);
        $staleHold->cancel();
    }

    public function test_cannot_confirm_cancelled_hold(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(5000)->execute();

        // Cancel the hold
        $hold->cancel();

        // Confirm should fail
        $this->expectException(HoldAlreadyProcessedException::class);

        $staleHold = PendingTransaction::withoutGlobalScopes()->find($hold->id);
        $staleHold->confirm();
    }

    public function test_cannot_cancel_confirmed_hold(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(5000)->execute();

        // Confirm the hold
        $hold->confirm();

        // Cancel should fail
        $this->expectException(HoldAlreadyProcessedException::class);

        $staleHold = PendingTransaction::withoutGlobalScopes()->find($hold->id);
        $staleHold->cancel();
    }

    // =========================================================================
    // Balance Consistency Tests
    // =========================================================================

    public function test_balance_always_matches_transaction_sum(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        // Perform many operations
        $wallet->deposit(10000)->execute();
        $wallet->withdraw(2000)->execute();
        $wallet->deposit(5000)->execute();
        $wallet->withdraw(1500)->execute();

        $expectedBalance = 10000 - 2000 + 5000 - 1500;

        $this->assertEquals($expectedBalance, $wallet->fresh()->getBalance());

        // Verify last transaction has correct balance
        $lastTx = $wallet->transactions()->latest('id')->first();
        $this->assertEquals($expectedBalance, $lastTx->balance_after);
    }

    public function test_held_amount_matches_pending_holds(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        // Create multiple holds
        $wallet->hold(1000)->execute();
        $wallet->hold(2000)->execute();
        $hold3 = $wallet->hold(1500)->execute();

        $this->assertEquals(4500, $wallet->fresh()->getHeldAmount());

        // Confirm one hold
        $hold3->confirm();

        // Only 3000 should be held now
        $this->assertEquals(3000, $wallet->fresh()->getHeldAmount());
    }

    public function test_available_balance_accurate_after_operations(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        // Hold some funds
        $wallet->hold(3000)->execute();

        // Withdraw from available
        $wallet->withdraw(2000)->execute();

        // Balance: 8000, Held: 3000, Available: 5000
        $wallet->refresh();
        $this->assertEquals(8000, $wallet->getBalance());
        $this->assertEquals(3000, $wallet->getHeldAmount());
        $this->assertEquals(5000, $wallet->getAvailableBalance());
    }

    // =========================================================================
    // Stress Tests - Many Sequential Operations
    // =========================================================================

    public function test_many_sequential_deposits(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $depositCount = 50;
        $depositAmount = 100;

        for ($i = 0; $i < $depositCount; $i++) {
            $wallet->deposit($depositAmount)->execute();
        }

        $this->assertEquals(
            $depositCount * $depositAmount,
            $wallet->fresh()->getBalance()
        );

        $this->assertEquals(
            $depositCount,
            $wallet->transactions()->where('type', WalletTransaction::TYPE_DEPOSIT)->count()
        );
    }

    public function test_many_sequential_withdraws(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $withdrawCount = 50;
        $withdrawAmount = 100;

        for ($i = 0; $i < $withdrawCount; $i++) {
            $wallet->withdraw($withdrawAmount)->execute();
        }

        $this->assertEquals(
            10000 - ($withdrawCount * $withdrawAmount),
            $wallet->fresh()->getBalance()
        );
    }

    public function test_many_sequential_transfers(): void
    {
        $user1 = $this->createUser(['email' => 'u1@test.com']);
        $user2 = $this->createUser(['email' => 'u2@test.com']);
        $wallet1 = $user1->createWallet('default', ['balance' => 100000]);
        $wallet2 = $user2->createWallet('default', ['balance' => 0]);

        $transferCount = 50;
        $transferAmount = 100;

        for ($i = 0; $i < $transferCount; $i++) {
            $wallet1->transfer($transferAmount)->to($wallet2)->execute();
        }

        $this->assertEquals(
            100000 - ($transferCount * $transferAmount),
            $wallet1->fresh()->getBalance()
        );

        $this->assertEquals(
            $transferCount * $transferAmount,
            $wallet2->fresh()->getBalance()
        );
    }

    public function test_rapid_deposit_withdraw_cycles(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $cycles = 25;
        $amount = 500;

        for ($i = 0; $i < $cycles; $i++) {
            $wallet->deposit($amount)->execute();
            $wallet->withdraw($amount)->execute();
        }

        // Balance should be unchanged
        $this->assertEquals(10000, $wallet->fresh()->getBalance());

        // Should have 51 transactions (1 initial deposit + 25 deposits + 25 withdraws)
        $this->assertEquals(51, $wallet->transactions()->count());
    }

    public function test_hold_confirm_cycle_repeated(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 100000]);

        $cycles = 20;
        $holdAmount = 1000;

        for ($i = 0; $i < $cycles; $i++) {
            $hold = $wallet->hold($holdAmount)->execute();
            $hold->confirm();
        }

        // Balance should be reduced by cycles * holdAmount
        $this->assertEquals(
            100000 - ($cycles * $holdAmount),
            $wallet->fresh()->getBalance()
        );

        // No pending holds should remain
        $this->assertEquals(0, $wallet->fresh()->getHeldAmount());
    }

    public function test_hold_cancel_cycle_repeated(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $cycles = 20;
        $holdAmount = 500;

        for ($i = 0; $i < $cycles; $i++) {
            $hold = $wallet->hold($holdAmount)->execute();
            $hold->cancel();
        }

        // Balance should be unchanged (all holds cancelled)
        $this->assertEquals(10000, $wallet->fresh()->getBalance());

        // No pending holds should remain
        $this->assertEquals(0, $wallet->fresh()->getHeldAmount());
    }

    // =========================================================================
    // Large Batch Operation Tests
    // =========================================================================

    public function test_large_batch_deposits(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $batch = Wallet::batch();

        $operationCount = 30;
        $amount = 100;

        for ($i = 0; $i < $operationCount; $i++) {
            $batch->deposit($wallet, $amount);
        }

        $result = $batch->execute();

        $this->assertEquals($operationCount, $result->count());
        $this->assertEquals($operationCount * $amount, $wallet->fresh()->getBalance());
    }

    public function test_large_batch_mixed_operations(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 50000]);

        $batch = Wallet::batch();

        // Add 10 deposits of 1000 each = +10000
        for ($i = 0; $i < 10; $i++) {
            $batch->deposit($wallet, 1000);
        }

        // Add 5 withdraws of 500 each = -2500
        for ($i = 0; $i < 5; $i++) {
            $batch->withdraw($wallet, 500);
        }

        $result = $batch->execute();

        $this->assertEquals(15, $result->count());
        $this->assertEquals(50000 + 10000 - 2500, $wallet->fresh()->getBalance());
    }

    public function test_multiple_wallets_rapid_transfers(): void
    {
        $users = [];
        $wallets = [];

        // Create 5 users with wallets
        for ($i = 0; $i < 5; $i++) {
            $users[$i] = $this->createUser(['email' => "user{$i}@test.com"]);
            $wallets[$i] = $users[$i]->createWallet('default', ['balance' => 10000]);
        }

        // Each wallet transfers to next wallet in circle
        $transferCount = 10;
        $transferAmount = 100;

        for ($round = 0; $round < $transferCount; $round++) {
            for ($i = 0; $i < 5; $i++) {
                $source = $wallets[$i];
                $target = $wallets[($i + 1) % 5];
                $source->transfer($transferAmount)->to($target)->execute();
            }
        }

        // Each wallet sent 10*100 = 1000 and received 10*100 = 1000
        // So all balances should still be 10000
        foreach ($wallets as $wallet) {
            $this->assertEquals(10000, $wallet->fresh()->getBalance());
        }
    }

    // =========================================================================
    // Lock Ordering Tests
    // =========================================================================

    public function test_transfer_between_same_wallets_different_order(): void
    {
        $user1 = $this->createUser(['email' => 'u1@test.com']);
        $user2 = $this->createUser(['email' => 'u2@test.com']);
        $walletA = $user1->createWallet('default', ['balance' => 10000]);
        $walletB = $user2->createWallet('default', ['balance' => 10000]);

        // Transfer A -> B
        $walletA->transfer(1000)->to($walletB)->execute();

        // Transfer B -> A (reverse direction)
        $walletB->transfer(500)->to($walletA)->execute();

        $walletA->refresh();
        $walletB->refresh();

        // A: started 10000, sent 1000, received 500 = 9500
        // B: started 10000, received 1000, sent 500 = 10500
        $this->assertEquals(9500, $walletA->getBalance());
        $this->assertEquals(10500, $walletB->getBalance());
    }

    // =========================================================================
    // State Verification Tests
    // =========================================================================

    public function test_wallet_state_consistent_after_failed_operation(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 1000]);

        $initialBalance = $wallet->getBalance();
        $initialTxCount = $wallet->transactions()->count();

        try {
            $wallet->withdraw(2000)->execute();
        } catch (InsufficientBalanceException $e) {
            // Expected
        }

        $wallet->refresh();

        $this->assertEquals($initialBalance, $wallet->getBalance());
        $this->assertEquals($initialTxCount, $wallet->transactions()->count());
    }

    public function test_hold_state_consistent_after_failed_confirm(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(5000)->execute();

        // Confirm the hold
        $hold->confirm();

        $balanceAfterConfirm = $wallet->fresh()->getBalance();

        // Try to confirm again (should fail)
        try {
            $staleHold = PendingTransaction::withoutGlobalScopes()->find($hold->id);
            $staleHold->confirm();
        } catch (HoldAlreadyProcessedException $e) {
            // Expected
        }

        // Balance should be unchanged
        $this->assertEquals($balanceAfterConfirm, $wallet->fresh()->getBalance());
    }

    // =========================================================================
    // Multiple Holds on Same Wallet Tests
    // =========================================================================

    public function test_multiple_holds_processed_independently(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $hold1 = $wallet->hold(2000)->execute();
        $hold2 = $wallet->hold(3000)->execute();
        $hold3 = $wallet->hold(1000)->execute();

        // Total held: 6000, Available: 4000
        $this->assertEquals(6000, $wallet->fresh()->getHeldAmount());

        // Confirm hold2
        $hold2->confirm();

        // Balance: 7000, Held: 3000 (hold1 + hold3)
        $wallet->refresh();
        $this->assertEquals(7000, $wallet->getBalance());
        $this->assertEquals(3000, $wallet->getHeldAmount());

        // Cancel hold1
        $hold1->cancel();

        // Balance: 7000, Held: 1000 (only hold3)
        $wallet->refresh();
        $this->assertEquals(7000, $wallet->getBalance());
        $this->assertEquals(1000, $wallet->getHeldAmount());

        // Confirm hold3
        $hold3->confirm();

        // Balance: 6000, Held: 0
        $wallet->refresh();
        $this->assertEquals(6000, $wallet->getBalance());
        $this->assertEquals(0, $wallet->getHeldAmount());
    }
}
