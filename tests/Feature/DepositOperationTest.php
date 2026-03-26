<?php

declare(strict_types=1);

namespace Wallet\Tests\Feature;

use Wallet\Models\Wallet;
use Wallet\Models\WalletTransaction;
use Wallet\Tests\TestCase;

class DepositOperationTest extends TestCase
{
    // =========================================================================
    // Basic Deposit Tests
    // =========================================================================

    public function test_deposit_increases_wallet_balance(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $wallet->deposit(5000)->execute();

        $this->assertEquals(5000, $wallet->fresh()->getBalance());
    }

    public function test_deposit_creates_transaction_record(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $wallet->deposit(5000)->execute();

        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id' => $wallet->id,
            'type' => WalletTransaction::TYPE_DEPOSIT,
            'amount' => 5000,
        ]);
    }

    public function test_deposit_transaction_has_correct_type(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $transaction = $wallet->deposit(5000)->execute();

        $this->assertEquals(WalletTransaction::TYPE_DEPOSIT, $transaction->type);
    }

    public function test_deposit_transaction_has_correct_amount(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $transaction = $wallet->deposit(5000)->execute();

        $this->assertEquals(5000, $transaction->amount);
    }

    public function test_deposit_transaction_records_balance_before_and_after(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 3000]);

        $transaction = $wallet->deposit(5000)->execute();

        $this->assertEquals(3000, $transaction->balance_before);
        $this->assertEquals(8000, $transaction->balance_after);
    }

    public function test_deposit_transaction_status_is_completed(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $transaction = $wallet->deposit(5000)->execute();

        $this->assertEquals(WalletTransaction::STATUS_COMPLETED, $transaction->status);
    }

    // =========================================================================
    // Fluent API Tests
    // =========================================================================

    public function test_deposit_with_description(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $transaction = $wallet->deposit(5000)
            ->withDescription('Payment received')
            ->execute();

        $this->assertEquals('Payment received', $transaction->description);
    }

    /**
     * @group meta
     */
    public function test_deposit_with_meta(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $transaction = $wallet->deposit(5000)
            ->withMeta(['source' => 'api', 'gateway' => 'stripe'])
            ->execute();

        $this->assertEquals(['source' => 'api', 'gateway' => 'stripe'], $transaction->meta);
    }

    public function test_deposit_with_reference_model(): void
    {
        $user = $this->createUser();
        $anotherUser = $this->createUser(['email' => 'another@example.com']);
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $transaction = $wallet->deposit(5000)
            ->withReference($anotherUser)
            ->execute();

        $this->assertEquals($anotherUser->getMorphClass(), $transaction->reference_type);
        $this->assertEquals($anotherUser->id, $transaction->reference_id);
    }

    public function test_deposit_with_reference_string(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $transaction = $wallet->deposit(5000)
            ->withReferenceString('ORDER-12345')
            ->execute();

        $this->assertEquals('ORDER-12345', $transaction->reference_string);
    }

    public function test_deposit_with_performed_by(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $transaction = $wallet->deposit(5000)
            ->performedBy(42)
            ->execute();

        $this->assertEquals(42, $transaction->performed_by);
    }

    // =========================================================================
    // Multiple Deposits Tests
    // =========================================================================

    public function test_multiple_deposits_accumulate_balance(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $wallet->deposit(1000)->execute();
        $wallet->deposit(2000)->execute();
        $wallet->deposit(3000)->execute();

        $this->assertEquals(6000, $wallet->fresh()->getBalance());
    }

    public function test_deposits_create_separate_transactions(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $wallet->deposit(1000)->execute();
        $wallet->deposit(2000)->execute();

        $this->assertEquals(2, $wallet->transactions()->count());
    }

    // =========================================================================
    // Wallet Refresh Tests
    // =========================================================================

    public function test_original_wallet_instance_refreshed_after_deposit(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 1000]);

        $this->assertEquals(1000, $wallet->getBalance());

        $wallet->deposit(5000)->execute();

        // Original instance should be updated
        $this->assertEquals(6000, $wallet->getBalance());
    }

    // =========================================================================
    // Edge Case Tests
    // =========================================================================

    public function test_deposit_large_amount(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $largeAmount = 1_000_000_000_00; // 1 billion in cents
        $wallet->deposit($largeAmount)->execute();

        $this->assertEquals($largeAmount, $wallet->fresh()->getBalance());
    }

    public function test_deposit_minimum_amount_one_cent(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $wallet->deposit(1)->execute();

        $this->assertEquals(1, $wallet->fresh()->getBalance());
    }

    public function test_deposit_to_wallet_with_existing_balance(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $wallet->deposit(5000)->execute();

        $this->assertEquals(15000, $wallet->fresh()->getBalance());
    }

    public function test_deposit_with_all_options(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $transaction = $wallet->deposit(5000)
            ->withDescription('Complete deposit')
            ->withReferenceString('REF-001')
            ->performedBy(99)
            ->execute();

        $this->assertEquals(5000, $transaction->amount);
        $this->assertEquals('Complete deposit', $transaction->description);
        $this->assertEquals('REF-001', $transaction->reference_string);
        $this->assertEquals(99, $transaction->performed_by);
    }
}
