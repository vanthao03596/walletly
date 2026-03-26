<?php

declare(strict_types=1);

namespace Wallet\Tests\Feature;

use Wallet\Exceptions\InsufficientBalanceException;
use Wallet\Models\WalletTransaction;
use Wallet\Tests\TestCase;

class WithdrawOperationTest extends TestCase
{
    // =========================================================================
    // Basic Withdraw Tests
    // =========================================================================

    public function test_withdraw_decreases_wallet_balance(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $wallet->withdraw(3000)->execute();

        $this->assertEquals(7000, $wallet->fresh()->getBalance());
    }

    public function test_withdraw_creates_transaction_record(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $wallet->withdraw(3000)->execute();

        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id' => $wallet->id,
            'type' => WalletTransaction::TYPE_WITHDRAW,
            'amount' => 3000,
        ]);
    }

    public function test_withdraw_transaction_has_correct_type(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $transaction = $wallet->withdraw(3000)->execute();

        $this->assertEquals(WalletTransaction::TYPE_WITHDRAW, $transaction->type);
    }

    public function test_withdraw_transaction_records_balance_before_and_after(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $transaction = $wallet->withdraw(3000)->execute();

        $this->assertEquals(10000, $transaction->balance_before);
        $this->assertEquals(7000, $transaction->balance_after);
    }

    // =========================================================================
    // Balance Validation Tests
    // =========================================================================

    public function test_withdraw_throws_insufficient_balance_exception(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 5000]);

        $this->expectException(InsufficientBalanceException::class);

        $wallet->withdraw(10000)->execute();
    }

    public function test_withdraw_exact_balance_succeeds(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 5000]);

        $wallet->withdraw(5000)->execute();

        $this->assertEquals(0, $wallet->fresh()->getBalance());
    }

    public function test_withdraw_respects_held_amount(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        // Create a hold
        $wallet->hold(6000)->execute();

        // Available: 10000 - 6000 = 4000
        $this->expectException(InsufficientBalanceException::class);
        $wallet->withdraw(5000)->execute();
    }

    public function test_withdraw_with_ignore_holds_bypasses_held_amount(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        // Create a hold
        $wallet->hold(6000)->execute();

        // Can withdraw more than available when ignoring holds
        $wallet->withdraw(8000)->ignoreHolds()->execute();

        $this->assertEquals(2000, $wallet->fresh()->getBalance());
    }

    // =========================================================================
    // Fluent API Tests
    // =========================================================================

    public function test_withdraw_with_description(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $transaction = $wallet->withdraw(3000)
            ->withDescription('Payment for order')
            ->execute();

        $this->assertEquals('Payment for order', $transaction->description);
    }

    /**
     * @group meta
     */
    public function test_withdraw_with_meta(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $transaction = $wallet->withdraw(3000)
            ->withMeta(['reason' => 'payout', 'method' => 'bank'])
            ->execute();

        $this->assertEquals(['reason' => 'payout', 'method' => 'bank'], $transaction->meta);
    }

    public function test_withdraw_with_reference_model(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $anotherUser = $this->createUser(['email' => 'ref@example.com']);

        $transaction = $wallet->withdraw(3000)
            ->withReference($anotherUser)
            ->execute();

        $this->assertEquals($anotherUser->getMorphClass(), $transaction->reference_type);
        $this->assertEquals($anotherUser->id, $transaction->reference_id);
    }

    public function test_withdraw_with_performed_by(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $transaction = $wallet->withdraw(3000)
            ->performedBy(123)
            ->execute();

        $this->assertEquals(123, $transaction->performed_by);
    }

    // =========================================================================
    // Exception Details Tests
    // =========================================================================

    public function test_insufficient_balance_exception_contains_wallet_id(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 5000]);

        try {
            $wallet->withdraw(10000)->execute();
            $this->fail('Expected InsufficientBalanceException');
        } catch (InsufficientBalanceException $e) {
            $this->assertEquals($wallet->id, $e->walletId);
        }
    }

    public function test_insufficient_balance_exception_contains_requested_amount(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 5000]);

        try {
            $wallet->withdraw(10000)->execute();
            $this->fail('Expected InsufficientBalanceException');
        } catch (InsufficientBalanceException $e) {
            $this->assertEquals(10000, $e->requestedAmount);
        }
    }

    public function test_insufficient_balance_exception_contains_available_balance(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 5000]);

        try {
            $wallet->withdraw(10000)->execute();
            $this->fail('Expected InsufficientBalanceException');
        } catch (InsufficientBalanceException $e) {
            $this->assertEquals(5000, $e->availableBalance);
        }
    }

    // =========================================================================
    // Wallet Refresh Tests
    // =========================================================================

    public function test_original_wallet_instance_refreshed_after_withdraw(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $this->assertEquals(10000, $wallet->getBalance());

        $wallet->withdraw(3000)->execute();

        $this->assertEquals(7000, $wallet->getBalance());
    }

    // =========================================================================
    // Edge Case Tests
    // =========================================================================

    public function test_multiple_withdraws_work_correctly(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $wallet->withdraw(2000)->execute();
        $wallet->withdraw(3000)->execute();
        $wallet->withdraw(1000)->execute();

        $this->assertEquals(4000, $wallet->fresh()->getBalance());
    }

    public function test_withdraw_with_all_options(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $transaction = $wallet->withdraw(3000)
            ->withDescription('Full withdraw')
            ->withReferenceString('WD-001')
            ->performedBy(77)
            ->execute();

        $this->assertEquals(3000, $transaction->amount);
        $this->assertEquals('Full withdraw', $transaction->description);
        $this->assertEquals('WD-001', $transaction->reference_string);
        $this->assertEquals(77, $transaction->performed_by);
    }

    public function test_withdraw_leaves_zero_balance(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 5000]);

        $wallet->withdraw(5000)->execute();

        $this->assertEquals(0, $wallet->fresh()->getBalance());
    }
}
