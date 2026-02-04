<?php

declare(strict_types=1);

namespace Wallet\Tests\Feature;

use Wallet\Exceptions\BatchOperationException;
use Wallet\Exceptions\CurrencyMismatchException;
use Wallet\Exceptions\InsufficientBalanceException;
use Wallet\Exceptions\InvalidAmountException;
use Wallet\Exceptions\SameWalletException;
use Wallet\Models\WalletTransaction;
use Wallet\Operations\BatchResult;
use Wallet\Tests\TestCase;
use Wallet\Wallet;

class BatchOperationTest extends TestCase
{
    // =========================================================================
    // Empty Batch Tests
    // =========================================================================

    public function test_empty_batch_returns_empty_result(): void
    {
        $result = Wallet::batch()->execute();

        $this->assertInstanceOf(BatchResult::class, $result);
        $this->assertEquals(0, $result->count());
    }

    // =========================================================================
    // Single Operation Tests
    // =========================================================================

    public function test_batch_single_deposit(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $result = Wallet::batch()
            ->deposit($wallet, 5000)
            ->execute();

        $this->assertEquals(5000, $wallet->fresh()->getBalance());
        $this->assertEquals(1, $result->count());
    }

    public function test_batch_single_withdraw(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $result = Wallet::batch()
            ->withdraw($wallet, 3000)
            ->execute();

        $this->assertEquals(7000, $wallet->fresh()->getBalance());
        $this->assertEquals(1, $result->count());
    }

    public function test_batch_single_transfer(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $result = Wallet::batch()
            ->transfer($senderWallet, $receiverWallet, 3000)
            ->execute();

        $this->assertEquals(7000, $senderWallet->fresh()->getBalance());
        $this->assertEquals(3000, $receiverWallet->fresh()->getBalance());
        // Transfer creates 1 operation but 2 transactions
        $this->assertEquals(1, $result->count());
    }

    // =========================================================================
    // Multiple Same Type Tests
    // =========================================================================

    public function test_batch_multiple_deposits(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $result = Wallet::batch()
            ->deposit($wallet, 1000)
            ->deposit($wallet, 2000)
            ->deposit($wallet, 3000)
            ->execute();

        $this->assertEquals(6000, $wallet->fresh()->getBalance());
        $this->assertEquals(3, $result->count());
    }

    public function test_batch_multiple_withdraws(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $result = Wallet::batch()
            ->withdraw($wallet, 1000)
            ->withdraw($wallet, 2000)
            ->withdraw($wallet, 3000)
            ->execute();

        $this->assertEquals(4000, $wallet->fresh()->getBalance());
        $this->assertEquals(3, $result->count());
    }

    public function test_batch_multiple_transfers(): void
    {
        $user1 = $this->createUser(['email' => 'u1@test.com']);
        $user2 = $this->createUser(['email' => 'u2@test.com']);
        $user3 = $this->createUser(['email' => 'u3@test.com']);
        $wallet1 = $user1->createWallet('default', ['balance' => 10000]);
        $wallet2 = $user2->createWallet('default', ['balance' => 5000]);
        $wallet3 = $user3->createWallet('default', ['balance' => 0]);

        $result = Wallet::batch()
            ->transfer($wallet1, $wallet2, 2000)
            ->transfer($wallet2, $wallet3, 3000)
            ->execute();

        $this->assertEquals(8000, $wallet1->fresh()->getBalance());
        $this->assertEquals(4000, $wallet2->fresh()->getBalance());
        $this->assertEquals(3000, $wallet3->fresh()->getBalance());
        $this->assertEquals(2, $result->count());
    }

    // =========================================================================
    // Mixed Operations Tests
    // =========================================================================

    public function test_batch_deposit_and_withdraw_same_wallet(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 5000]);

        $result = Wallet::batch()
            ->deposit($wallet, 3000)
            ->withdraw($wallet, 2000)
            ->execute();

        $this->assertEquals(6000, $wallet->fresh()->getBalance());
        $this->assertEquals(2, $result->count());
    }

    public function test_batch_deposit_and_transfer(): void
    {
        $user1 = $this->createUser(['email' => 'u1@test.com']);
        $user2 = $this->createUser(['email' => 'u2@test.com']);
        $wallet1 = $user1->createWallet('default', ['balance' => 5000]);
        $wallet2 = $user2->createWallet('default', ['balance' => 0]);

        $result = Wallet::batch()
            ->deposit($wallet1, 3000)
            ->transfer($wallet1, $wallet2, 4000)
            ->execute();

        $this->assertEquals(4000, $wallet1->fresh()->getBalance());
        $this->assertEquals(4000, $wallet2->fresh()->getBalance());
    }

    public function test_batch_complex_mixed_operations(): void
    {
        $userA = $this->createUser(['email' => 'a@test.com']);
        $userB = $this->createUser(['email' => 'b@test.com']);
        $userC = $this->createUser(['email' => 'c@test.com']);

        $walletA = $userA->createWallet('default', ['balance' => 10000]);
        $walletB = $userB->createWallet('default', ['balance' => 5000]);
        $walletC = $userC->createWallet('default', ['balance' => 0]);

        $result = Wallet::batch()
            ->deposit($walletA, 2000)                    // A: 10000 -> 12000
            ->transfer($walletA, $walletB, 4000)         // A: 12000 -> 8000, B: 5000 -> 9000
            ->withdraw($walletB, 3000)                   // B: 9000 -> 6000
            ->transfer($walletB, $walletC, 2000)         // B: 6000 -> 4000, C: 0 -> 2000
            ->execute();

        $this->assertEquals(8000, $walletA->fresh()->getBalance());
        $this->assertEquals(4000, $walletB->fresh()->getBalance());
        $this->assertEquals(2000, $walletC->fresh()->getBalance());
    }

    // =========================================================================
    // Validation Tests - Amount
    // =========================================================================

    public function test_batch_throws_for_zero_amount_deposit(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $this->expectException(InvalidAmountException::class);

        Wallet::batch()
            ->deposit($wallet, 0)
            ->execute();
    }

    public function test_batch_throws_for_negative_amount_withdraw(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $this->expectException(InvalidAmountException::class);

        Wallet::batch()
            ->withdraw($wallet, -100)
            ->execute();
    }

    // =========================================================================
    // Validation Tests - Balance
    // =========================================================================

    public function test_batch_throws_for_insufficient_balance_withdraw(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 5000]);

        $this->expectException(InsufficientBalanceException::class);

        Wallet::batch()
            ->withdraw($wallet, 10000)
            ->execute();
    }

    public function test_batch_throws_for_insufficient_balance_transfer(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 5000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $this->expectException(InsufficientBalanceException::class);

        Wallet::batch()
            ->transfer($senderWallet, $receiverWallet, 10000)
            ->execute();
    }

    // =========================================================================
    // Validation Tests - Transfer
    // =========================================================================

    public function test_batch_throws_for_same_wallet_transfer(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $this->expectException(SameWalletException::class);

        Wallet::batch()
            ->transfer($wallet, $wallet, 3000)
            ->execute();
    }

    public function test_batch_throws_for_currency_mismatch_transfer(): void
    {
        $user1 = $this->createUser(['email' => 'u1@test.com']);
        $user2 = $this->createUser(['email' => 'u2@test.com']);
        $usdWallet = $user1->createWallet('usd', ['balance' => 10000, 'currency' => 'USD']);
        $eurWallet = $user2->createWallet('eur', ['balance' => 0, 'currency' => 'EUR']);

        $this->expectException(CurrencyMismatchException::class);

        Wallet::batch()
            ->transfer($usdWallet, $eurWallet, 3000)
            ->execute();
    }

    // =========================================================================
    // Projected Balance Validation Tests
    // =========================================================================

    public function test_batch_validates_projected_balance_across_operations(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        // This should succeed: deposit enables withdraw
        $result = Wallet::batch()
            ->deposit($wallet, 5000)  // Balance: 10000 -> 15000
            ->withdraw($wallet, 12000) // Balance: 15000 -> 3000
            ->execute();

        $this->assertEquals(3000, $wallet->fresh()->getBalance());
    }

    public function test_batch_deposit_enables_subsequent_withdraw(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 5000]);

        // Without deposit, withdraw would fail
        $result = Wallet::batch()
            ->deposit($wallet, 10000)  // Projected: 15000
            ->withdraw($wallet, 12000) // Projected: 3000
            ->execute();

        $this->assertEquals(3000, $wallet->fresh()->getBalance());
    }

    public function test_batch_withdraw_affects_subsequent_transfer_validation(): void
    {
        $user1 = $this->createUser(['email' => 'u1@test.com']);
        $user2 = $this->createUser(['email' => 'u2@test.com']);
        $wallet1 = $user1->createWallet('default', ['balance' => 10000]);
        $wallet2 = $user2->createWallet('default', ['balance' => 0]);

        $this->expectException(InsufficientBalanceException::class);

        // Withdraw first reduces projected balance
        Wallet::batch()
            ->withdraw($wallet1, 6000)  // Projected: 4000
            ->transfer($wallet1, $wallet2, 5000) // Projected: -1000 (FAIL)
            ->execute();
    }

    // =========================================================================
    // Atomicity Tests
    // =========================================================================

    public function test_batch_rolls_back_all_on_validation_failure(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 5000]);
        $originalBalance = $wallet->getBalance();

        try {
            Wallet::batch()
                ->deposit($wallet, 3000)  // Would succeed
                ->withdraw($wallet, 20000) // Will fail validation
                ->execute();
        } catch (InsufficientBalanceException $e) {
            // Expected
        }

        // Verify no changes made
        $this->assertEquals($originalBalance, $wallet->fresh()->getBalance());
    }

    public function test_batch_no_partial_updates_on_failure(): void
    {
        $wallet1 = $this->createUser(['email' => 'u1@test.com'])
            ->createWallet('default', ['balance' => 10000]);
        $wallet2 = $this->createUser(['email' => 'u2@test.com'])
            ->createWallet('default', ['balance' => 5000]);

        $original1 = $wallet1->getBalance();
        $original2 = $wallet2->getBalance();

        try {
            Wallet::batch()
                ->deposit($wallet1, 5000)   // Would succeed
                ->withdraw($wallet2, 10000) // Will fail
                ->execute();
        } catch (InsufficientBalanceException $e) {
            // Expected
        }

        // Both wallets unchanged
        $this->assertEquals($original1, $wallet1->fresh()->getBalance());
        $this->assertEquals($original2, $wallet2->fresh()->getBalance());
    }

    public function test_batch_success_updates_all_wallets(): void
    {
        $wallet1 = $this->createUser(['email' => 'u1@test.com'])
            ->createWallet('default', ['balance' => 10000]);
        $wallet2 = $this->createUser(['email' => 'u2@test.com'])
            ->createWallet('default', ['balance' => 5000]);

        Wallet::batch()
            ->deposit($wallet1, 3000)
            ->withdraw($wallet2, 2000)
            ->execute();

        $this->assertEquals(13000, $wallet1->fresh()->getBalance());
        $this->assertEquals(3000, $wallet2->fresh()->getBalance());
    }

    public function test_batch_failure_creates_no_transactions(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 5000]);

        $txCountBefore = WalletTransaction::count();

        try {
            Wallet::batch()
                ->deposit($wallet, 3000)
                ->withdraw($wallet, 20000)
                ->execute();
        } catch (InsufficientBalanceException $e) {
            // Expected
        }

        $this->assertEquals($txCountBefore, WalletTransaction::count());
    }

    // =========================================================================
    // Operation Options Tests
    // =========================================================================

    public function test_batch_deposit_with_description(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        Wallet::batch()
            ->deposit($wallet, 5000, ['description' => 'Batch deposit'])
            ->execute();

        $tx = $wallet->transactions()->first();
        $this->assertEquals('Batch deposit', $tx->description);
    }

    public function test_batch_deposit_with_reference_string(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        Wallet::batch()
            ->deposit($wallet, 5000, ['reference_string' => 'REF-001'])
            ->execute();

        $tx = $wallet->transactions()->first();
        $this->assertEquals('REF-001', $tx->reference_string);
    }

    public function test_batch_deposit_with_performed_by_integer(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        Wallet::batch()
            ->deposit($wallet, 5000, ['performed_by' => 42])
            ->execute();

        $tx = $wallet->transactions()->first();
        $this->assertEquals(42, $tx->performed_by);
    }

    // =========================================================================
    // BatchResult Tests
    // =========================================================================

    public function test_batch_result_count_matches_operations(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $result = Wallet::batch()
            ->deposit($wallet, 1000)
            ->withdraw($wallet, 500)
            ->deposit($wallet, 2000)
            ->execute();

        $this->assertEquals(3, $result->count());
    }

    public function test_batch_result_is_successful(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $result = Wallet::batch()
            ->deposit($wallet, 1000)
            ->execute();

        $this->assertTrue($result->successful());
        $this->assertFalse($result->failed());
    }

    public function test_batch_result_get_operations(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $result = Wallet::batch()
            ->deposit($wallet, 1000)
            ->withdraw($wallet, 500)
            ->execute();

        $operations = $result->getOperations();
        $this->assertCount(2, $operations);
    }

    public function test_batch_result_total_deposited(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $result = Wallet::batch()
            ->deposit($wallet, 1000)
            ->deposit($wallet, 2000)
            ->deposit($wallet, 3000)
            ->execute();

        $this->assertEquals(6000, $result->getTotalDeposited());
    }

    public function test_batch_result_total_withdrawn(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $result = Wallet::batch()
            ->withdraw($wallet, 1000)
            ->withdraw($wallet, 2000)
            ->execute();

        $this->assertEquals(3000, $result->getTotalWithdrawn());
    }

    public function test_batch_result_total_transferred(): void
    {
        $user1 = $this->createUser(['email' => 'u1@test.com']);
        $user2 = $this->createUser(['email' => 'u2@test.com']);
        $wallet1 = $user1->createWallet('default', ['balance' => 10000]);
        $wallet2 = $user2->createWallet('default', ['balance' => 5000]);

        $result = Wallet::batch()
            ->transfer($wallet1, $wallet2, 2000)
            ->transfer($wallet2, $wallet1, 1000)
            ->execute();

        $this->assertEquals(3000, $result->getTotalTransferred());
    }

    // =========================================================================
    // Batch Limits Tests
    // =========================================================================

    public function test_batch_throws_when_exceeding_max_operations(): void
    {
        config(['wallet.batch.max_operations' => 5]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 100000]);

        $batch = Wallet::batch();
        for ($i = 0; $i < 6; $i++) {
            $batch->deposit($wallet, 100);
        }

        $this->expectException(BatchOperationException::class);

        $batch->execute();
    }

    public function test_batch_at_max_operations_succeeds(): void
    {
        config(['wallet.batch.max_operations' => 5]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $batch = Wallet::batch();
        for ($i = 0; $i < 5; $i++) {
            $batch->deposit($wallet, 100);
        }

        $result = $batch->execute();

        $this->assertEquals(5, $result->count());
        $this->assertEquals(500, $wallet->fresh()->getBalance());
    }

    // =========================================================================
    // Wallet Locking Order Tests
    // =========================================================================

    public function test_batch_handles_same_wallet_multiple_times(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $result = Wallet::batch()
            ->deposit($wallet, 1000)
            ->withdraw($wallet, 500)
            ->deposit($wallet, 2000)
            ->withdraw($wallet, 1500)
            ->execute();

        $this->assertEquals(11000, $wallet->fresh()->getBalance());
        $this->assertEquals(4, $result->count());
    }

    // =========================================================================
    // Complex Scenarios Tests
    // =========================================================================

    public function test_batch_chain_transfers(): void
    {
        $users = collect(['a', 'b', 'c', 'd'])->map(fn ($n) =>
            $this->createUser(['email' => "{$n}@test.com"])
        );

        $wallets = $users->map(fn ($u, $i) =>
            $u->createWallet('default', ['balance' => $i === 0 ? 10000 : 0])
        );

        // Chain: A -> B -> C -> D
        $result = Wallet::batch()
            ->transfer($wallets[0], $wallets[1], 8000)
            ->transfer($wallets[1], $wallets[2], 6000)
            ->transfer($wallets[2], $wallets[3], 4000)
            ->execute();

        $this->assertEquals(2000, $wallets[0]->fresh()->getBalance());
        $this->assertEquals(2000, $wallets[1]->fresh()->getBalance());
        $this->assertEquals(2000, $wallets[2]->fresh()->getBalance());
        $this->assertEquals(4000, $wallets[3]->fresh()->getBalance());
    }

    public function test_batch_with_many_wallets(): void
    {
        $wallets = collect(range(1, 10))->map(fn ($i) =>
            $this->createUser(['email' => "u{$i}@test.com"])
                ->createWallet('default', ['balance' => 10000])
        );

        $batch = Wallet::batch();
        foreach ($wallets as $wallet) {
            $batch->deposit($wallet, 500);
        }

        $result = $batch->execute();

        $this->assertEquals(10, $result->count());
        foreach ($wallets as $wallet) {
            $this->assertEquals(10500, $wallet->fresh()->getBalance());
        }
    }
}
