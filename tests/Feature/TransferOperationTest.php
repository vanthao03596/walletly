<?php

declare(strict_types=1);

namespace Wallet\Tests\Feature;

use Wallet\Exceptions\CurrencyMismatchException;
use Wallet\Exceptions\DecimalMismatchException;
use Wallet\Exceptions\InsufficientBalanceException;
use Wallet\Exceptions\SameWalletException;
use Wallet\Exceptions\TransferException;
use Wallet\Models\WalletTransaction;
use Wallet\Tests\TestCase;

class TransferOperationTest extends TestCase
{
    // =========================================================================
    // Basic Transfer Tests
    // =========================================================================

    public function test_transfer_decreases_source_balance(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $senderWallet->transfer(3000)->to($receiverWallet)->execute();

        $this->assertEquals(7000, $senderWallet->fresh()->getBalance());
    }

    public function test_transfer_increases_target_balance(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 5000]);

        $senderWallet->transfer(3000)->to($receiverWallet)->execute();

        $this->assertEquals(8000, $receiverWallet->fresh()->getBalance());
    }

    public function test_transfer_creates_two_transactions(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $senderWallet->transfer(3000)->to($receiverWallet)->execute();

        // +1 for initial deposit from createWallet with non-zero balance
        $this->assertEquals(2, $senderWallet->transactions()->count());
        $this->assertEquals(1, $receiverWallet->transactions()->count());
    }

    public function test_transfer_out_transaction_correct(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $result = $senderWallet->transfer(3000)->to($receiverWallet)->execute();

        $outTx = $result->outTransaction;
        $this->assertEquals(WalletTransaction::TYPE_TRANSFER_OUT, $outTx->type);
        $this->assertEquals(3000, $outTx->amount);
        $this->assertEquals($senderWallet->id, $outTx->wallet_id);
    }

    public function test_transfer_in_transaction_correct(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $result = $senderWallet->transfer(3000)->to($receiverWallet)->execute();

        $inTx = $result->inTransaction;
        $this->assertEquals(WalletTransaction::TYPE_TRANSFER_IN, $inTx->type);
        $this->assertEquals(3000, $inTx->amount);
        $this->assertEquals($receiverWallet->id, $inTx->wallet_id);
    }

    public function test_transactions_are_linked(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $result = $senderWallet->transfer(3000)->to($receiverWallet)->execute();

        $this->assertEquals($result->inTransaction->id, $result->outTransaction->related_transaction_id);
        $this->assertEquals($result->outTransaction->id, $result->inTransaction->related_transaction_id);
    }

    // =========================================================================
    // Validation Tests
    // =========================================================================

    public function test_transfer_throws_without_target(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);

        $this->expectException(TransferException::class);

        $senderWallet->transfer(3000)->execute();
    }

    public function test_transfer_throws_for_same_wallet(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $this->expectException(SameWalletException::class);

        $wallet->transfer(3000)->to($wallet)->execute();
    }

    public function test_transfer_throws_for_currency_mismatch(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $usdWallet = $sender->createWallet('default', ['balance' => 10000, 'currency' => 'USD']);
        $eurWallet = $receiver->createWallet('default', ['balance' => 0, 'currency' => 'EUR']);

        $this->expectException(CurrencyMismatchException::class);

        $usdWallet->transfer(3000)->to($eurWallet)->execute();
    }

    public function test_transfer_throws_for_decimal_mismatch(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $wallet2dp = $sender->createWallet('default', ['balance' => 10000, 'decimal_places' => 2]);
        $wallet4dp = $receiver->createWallet('default', ['balance' => 0, 'decimal_places' => 4]);

        $this->expectException(DecimalMismatchException::class);

        $wallet2dp->transfer(3000)->to($wallet4dp)->execute();
    }

    public function test_transfer_throws_for_insufficient_balance(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 2000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $this->expectException(InsufficientBalanceException::class);

        $senderWallet->transfer(5000)->to($receiverWallet)->execute();
    }

    // =========================================================================
    // Transfer With Fee Tests
    // =========================================================================

    /**
     * @group meta
     */
    public function test_transfer_with_fee_deducts_extra_from_source(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $feeHolder = $this->createUser(['email' => 'fee@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);
        $feeWallet = $feeHolder->createWallet('default', ['balance' => 0]);

        // Transfer 3000 with 100 fee
        $senderWallet->transfer(3000)
            ->to($receiverWallet)
            ->withFee(100, $feeWallet)
            ->execute();

        // Source should have 10000 - 3000 - 100 = 6900
        $this->assertEquals(6900, $senderWallet->fresh()->getBalance());
    }

    /**
     * @group meta
     */
    public function test_transfer_with_fee_credits_fee_wallet(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $feeHolder = $this->createUser(['email' => 'fee@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);
        $feeWallet = $feeHolder->createWallet('default', ['balance' => 0]);

        $senderWallet->transfer(3000)
            ->to($receiverWallet)
            ->withFee(100, $feeWallet)
            ->execute();

        $this->assertEquals(100, $feeWallet->fresh()->getBalance());
    }

    /**
     * @group meta
     */
    public function test_transfer_with_fee_creates_fee_transaction(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $feeHolder = $this->createUser(['email' => 'fee@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);
        $feeWallet = $feeHolder->createWallet('default', ['balance' => 0]);

        $result = $senderWallet->transfer(3000)
            ->to($receiverWallet)
            ->withFee(100, $feeWallet)
            ->execute();

        $this->assertNotNull($result->feeTransaction);
        $this->assertEquals(100, $result->feeTransaction->amount);
        $this->assertEquals($feeWallet->id, $result->feeTransaction->wallet_id);
    }

    /**
     * @group meta
     */
    public function test_transfer_result_contains_fee_transaction(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $feeHolder = $this->createUser(['email' => 'fee@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);
        $feeWallet = $feeHolder->createWallet('default', ['balance' => 0]);

        $result = $senderWallet->transfer(3000)
            ->to($receiverWallet)
            ->withFee(100, $feeWallet)
            ->execute();

        $this->assertNotNull($result->feeTransaction);
        $this->assertEquals(WalletTransaction::TYPE_DEPOSIT, $result->feeTransaction->type);
    }

    // =========================================================================
    // Fluent API Tests
    // =========================================================================

    public function test_transfer_with_description(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $result = $senderWallet->transfer(3000)
            ->to($receiverWallet)
            ->withDescription('Payment for services')
            ->execute();

        $this->assertEquals('Payment for services', $result->outTransaction->description);
        $this->assertEquals('Payment for services', $result->inTransaction->description);
    }

    /**
     * @group meta
     */
    public function test_transfer_with_meta(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $result = $senderWallet->transfer(3000)
            ->to($receiverWallet)
            ->withMeta(['order_id' => 123, 'reason' => 'payment'])
            ->execute();

        $this->assertEquals(['order_id' => 123, 'reason' => 'payment'], $result->outTransaction->meta);
        $this->assertEquals(['order_id' => 123, 'reason' => 'payment'], $result->inTransaction->meta);
    }

    public function test_transfer_with_reference(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $result = $senderWallet->transfer(3000)
            ->to($receiverWallet)
            ->withReference($sender)
            ->execute();

        $this->assertEquals($sender->getMorphClass(), $result->outTransaction->reference_type);
        $this->assertEquals($sender->id, $result->outTransaction->reference_id);
    }

    public function test_transfer_with_performed_by(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $result = $senderWallet->transfer(3000)
            ->to($receiverWallet)
            ->performedBy(55)
            ->execute();

        $this->assertEquals(55, $result->outTransaction->performed_by);
        $this->assertEquals(55, $result->inTransaction->performed_by);
    }

    // =========================================================================
    // TransferResult Tests
    // =========================================================================

    public function test_transfer_result_contains_out_transaction(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $result = $senderWallet->transfer(3000)->to($receiverWallet)->execute();

        $this->assertInstanceOf(WalletTransaction::class, $result->outTransaction);
    }

    public function test_transfer_result_contains_in_transaction(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $result = $senderWallet->transfer(3000)->to($receiverWallet)->execute();

        $this->assertInstanceOf(WalletTransaction::class, $result->inTransaction);
    }

    public function test_transfer_result_fee_transaction_null_without_fee(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $result = $senderWallet->transfer(3000)->to($receiverWallet)->execute();

        $this->assertNull($result->feeTransaction);
    }

    // =========================================================================
    // Atomicity Tests
    // =========================================================================

    public function test_transfer_is_atomic_balances_always_consistent(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 5000]);

        $senderWallet->transfer(3000)->to($receiverWallet)->execute();

        // Total should remain constant
        $totalBefore = 10000 + 5000;
        $totalAfter = $senderWallet->fresh()->getBalance() + $receiverWallet->fresh()->getBalance();
        $this->assertEquals($totalBefore, $totalAfter);
    }

    public function test_transfer_exact_available_balance(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 5000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $senderWallet->transfer(5000)->to($receiverWallet)->execute();

        $this->assertEquals(0, $senderWallet->fresh()->getBalance());
        $this->assertEquals(5000, $receiverWallet->fresh()->getBalance());
    }

    // =========================================================================
    // Wallet Refresh Tests
    // =========================================================================

    public function test_wallet_instances_refreshed_after_transfer(): void
    {
        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 5000]);

        $senderWallet->transfer(3000)->to($receiverWallet)->execute();

        // Original instances should be updated
        $this->assertEquals(7000, $senderWallet->getBalance());
        $this->assertEquals(8000, $receiverWallet->getBalance());
    }
}
