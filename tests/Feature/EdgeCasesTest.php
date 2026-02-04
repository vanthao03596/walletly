<?php

declare(strict_types=1);

namespace Wallet\Tests\Feature;

use Wallet\Exceptions\InsufficientBalanceException;
use Wallet\Exceptions\InvalidAmountException;
use Wallet\Exceptions\SameWalletException;
use Wallet\Models\WalletTransaction;
use Wallet\Tests\TestCase;
use Wallet\Wallet;

class EdgeCasesTest extends TestCase
{
    // =========================================================================
    // Amount Boundary Tests
    // =========================================================================

    public function test_deposit_minimum_amount_one(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $wallet->deposit(1)->execute();

        $this->assertEquals(1, $wallet->fresh()->getBalance());
    }

    public function test_deposit_large_amount(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $largeAmount = 999999999999;
        $wallet->deposit($largeAmount)->execute();

        $this->assertEquals($largeAmount, $wallet->fresh()->getBalance());
    }

    public function test_withdraw_exact_balance(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 5000]);

        $wallet->withdraw(5000)->execute();

        $this->assertEquals(0, $wallet->fresh()->getBalance());
    }

    public function test_withdraw_leaves_zero_balance(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $wallet->withdraw(10000)->execute();

        $this->assertEquals(0, $wallet->fresh()->getBalance());
        $this->assertEquals(0, $wallet->fresh()->getAvailableBalance());
    }

    public function test_transfer_exact_available_balance(): void
    {
        $user1 = $this->createUser(['email' => 'u1@test.com']);
        $user2 = $this->createUser(['email' => 'u2@test.com']);
        $source = $user1->createWallet('default', ['balance' => 5000]);
        $target = $user2->createWallet('default', ['balance' => 0]);

        $source->transfer(5000)->to($target)->execute();

        $this->assertEquals(0, $source->fresh()->getBalance());
        $this->assertEquals(5000, $target->fresh()->getBalance());
    }

    public function test_deposit_zero_amount_throws(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $this->expectException(InvalidAmountException::class);

        $wallet->deposit(0)->execute();
    }

    public function test_withdraw_zero_amount_throws(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 1000]);

        $this->expectException(InvalidAmountException::class);

        $wallet->withdraw(0)->execute();
    }

    public function test_negative_amount_throws(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 1000]);

        $this->expectException(InvalidAmountException::class);

        $wallet->deposit(-100)->execute();
    }

    // =========================================================================
    // Decimal Places Tests
    // =========================================================================

    public function test_wallet_with_zero_decimal_places(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('zero-decimal', [
            'balance' => 1000,
            'decimal_places' => 0,
        ]);

        $this->assertEquals(0, $wallet->decimal_places);
        $this->assertEquals(1000.0, $wallet->getBalanceFloat());
    }

    public function test_wallet_with_four_decimal_places(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('high-precision', [
            'balance' => 123456789,
            'decimal_places' => 4,
        ]);

        $this->assertEquals(4, $wallet->decimal_places);
        $this->assertEquals(12345.6789, $wallet->getBalanceFloat());
    }

    public function test_balance_float_with_different_decimals(): void
    {
        $user = $this->createUser();

        // 2 decimal places (default USD style)
        $wallet2 = $user->createWallet('usd', ['balance' => 12345, 'decimal_places' => 2]);
        $this->assertEquals(123.45, $wallet2->getBalanceFloat());

        // 3 decimal places (some currencies)
        $wallet3 = $user->createWallet('kwd', ['balance' => 12345, 'decimal_places' => 3]);
        $this->assertEquals(12.345, $wallet3->getBalanceFloat());
    }

    // =========================================================================
    // Currency Edge Cases
    // =========================================================================

    public function test_wallet_with_three_char_currency(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', [
            'balance' => 1000,
            'currency' => 'VND',
        ]);

        $this->assertEquals('VND', $wallet->currency);
    }

    public function test_multiple_currencies_same_holder(): void
    {
        $user = $this->createUser();

        $usdWallet = $user->createWallet('usd-wallet', ['balance' => 10000, 'currency' => 'USD']);
        $eurWallet = $user->createWallet('eur-wallet', ['balance' => 8000, 'currency' => 'EUR']);
        $vndWallet = $user->createWallet('vnd-wallet', ['balance' => 25000000, 'currency' => 'VND']);

        $this->assertEquals('USD', $usdWallet->currency);
        $this->assertEquals('EUR', $eurWallet->currency);
        $this->assertEquals('VND', $vndWallet->currency);
        $this->assertEquals(3, $user->wallets()->count());
    }

    // =========================================================================
    // Description Edge Cases
    // =========================================================================

    public function test_special_characters_in_description(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $specialDesc = "Payment for <script>alert('xss')</script> & \"quotes\" 'apostrophe'";
        $tx = $wallet->deposit(1000)->withDescription($specialDesc)->execute();

        $this->assertEquals($specialDesc, $tx->description);
    }

    public function test_unicode_in_description(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $unicodeDesc = 'Thanh toan cho Nguyen Van A';
        $tx = $wallet->deposit(1000)->withDescription($unicodeDesc)->execute();

        $this->assertEquals($unicodeDesc, $tx->description);
    }

    public function test_long_description(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $longDesc = str_repeat('A', 500);
        $tx = $wallet->deposit(1000)->withDescription($longDesc)->execute();

        $this->assertEquals($longDesc, $tx->description);
    }

    public function test_empty_description(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $tx = $wallet->deposit(1000)->execute();

        $this->assertNull($tx->description);
    }

    // =========================================================================
    // Empty Wallet Tests
    // =========================================================================

    public function test_withdraw_from_empty_wallet_throws(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $this->expectException(InsufficientBalanceException::class);

        $wallet->withdraw(1)->execute();
    }

    public function test_transfer_from_empty_wallet_throws(): void
    {
        $user1 = $this->createUser(['email' => 'u1@test.com']);
        $user2 = $this->createUser(['email' => 'u2@test.com']);
        $source = $user1->createWallet('default', ['balance' => 0]);
        $target = $user2->createWallet('default', ['balance' => 1000]);

        $this->expectException(InsufficientBalanceException::class);

        $source->transfer(100)->to($target)->execute();
    }

    public function test_hold_on_empty_wallet_throws(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $this->expectException(InsufficientBalanceException::class);

        $wallet->hold(100)->execute();
    }

    public function test_deposit_to_empty_wallet_works(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $this->assertEquals(0, $wallet->getBalance());

        $wallet->deposit(5000)->execute();

        $this->assertEquals(5000, $wallet->fresh()->getBalance());
    }

    // =========================================================================
    // Fully Held Wallet Tests
    // =========================================================================

    public function test_withdraw_when_all_held_throws(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        // Hold entire balance
        $wallet->hold(10000)->execute();

        $this->assertEquals(0, $wallet->fresh()->getAvailableBalance());

        $this->expectException(InsufficientBalanceException::class);

        $wallet->withdraw(1)->execute();
    }

    public function test_transfer_when_all_held_throws(): void
    {
        $user1 = $this->createUser(['email' => 'u1@test.com']);
        $user2 = $this->createUser(['email' => 'u2@test.com']);
        $source = $user1->createWallet('default', ['balance' => 10000]);
        $target = $user2->createWallet('default', ['balance' => 0]);

        // Hold entire balance
        $source->hold(10000)->execute();

        $this->expectException(InsufficientBalanceException::class);

        $source->transfer(1)->to($target)->execute();
    }

    public function test_additional_hold_when_all_held_throws(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        // Hold entire balance
        $wallet->hold(10000)->execute();

        $this->expectException(InsufficientBalanceException::class);

        $wallet->hold(1)->execute();
    }

    public function test_deposit_when_all_held_increases_available(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        // Hold entire balance
        $wallet->hold(10000)->execute();
        $this->assertEquals(0, $wallet->fresh()->getAvailableBalance());

        // Deposit more
        $wallet->deposit(5000)->execute();

        $wallet->refresh();
        $this->assertEquals(15000, $wallet->getBalance());
        $this->assertEquals(10000, $wallet->getHeldAmount());
        $this->assertEquals(5000, $wallet->getAvailableBalance());
    }

    // =========================================================================
    // Negative Balance Prevention Tests
    // =========================================================================

    public function test_balance_cannot_go_negative(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 100]);

        $this->expectException(InsufficientBalanceException::class);

        $wallet->withdraw(101)->execute();
    }

    public function test_held_amount_cannot_exceed_balance(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 1000]);

        $this->expectException(InsufficientBalanceException::class);

        $wallet->hold(1001)->execute();
    }

    // =========================================================================
    // Validation Error Tests
    // =========================================================================

    public function test_invalid_amount_does_not_affect_balance(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        try {
            $wallet->deposit(0)->execute();
        } catch (InvalidAmountException $e) {
            // Expected
        }

        $this->assertEquals(10000, $wallet->fresh()->getBalance());
    }

    public function test_insufficient_balance_does_not_affect_wallet(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 1000]);

        try {
            $wallet->withdraw(2000)->execute();
        } catch (InsufficientBalanceException $e) {
            // Expected
        }

        $this->assertEquals(1000, $wallet->fresh()->getBalance());
    }

    public function test_same_wallet_transfer_does_not_affect_balance(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 5000]);

        try {
            $wallet->transfer(1000)->to($wallet)->execute();
        } catch (SameWalletException $e) {
            // Expected
        }

        $this->assertEquals(5000, $wallet->fresh()->getBalance());
    }

    // =========================================================================
    // Reference & Relationships Tests
    // =========================================================================

    public function test_multiple_transactions_same_reference(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $refUser = $this->createUser(['email' => 'ref@test.com']);

        $tx1 = $wallet->deposit(1000)->withReference($refUser)->execute();
        $tx2 = $wallet->deposit(2000)->withReference($refUser)->execute();
        $tx3 = $wallet->withdraw(500)->withReference($refUser)->execute();

        $txs = WalletTransaction::forReference($refUser)->get();

        $this->assertEquals(3, $txs->count());
        $this->assertTrue($txs->contains('id', $tx1->id));
        $this->assertTrue($txs->contains('id', $tx2->id));
        $this->assertTrue($txs->contains('id', $tx3->id));
    }

    public function test_query_transactions_by_reference_string(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $wallet->deposit(1000)->withReferenceString('ORDER-001')->execute();
        $wallet->deposit(2000)->withReferenceString('ORDER-001')->execute();
        $wallet->deposit(500)->withReferenceString('ORDER-002')->execute();

        $order1Txs = WalletTransaction::where('reference_string', 'ORDER-001')->get();
        $order2Txs = WalletTransaction::where('reference_string', 'ORDER-002')->get();

        $this->assertEquals(2, $order1Txs->count());
        $this->assertEquals(1, $order2Txs->count());
    }

    public function test_transfer_transactions_linked_bidirectionally(): void
    {
        $user1 = $this->createUser(['email' => 'u1@test.com']);
        $user2 = $this->createUser(['email' => 'u2@test.com']);
        $source = $user1->createWallet('default', ['balance' => 10000]);
        $target = $user2->createWallet('default', ['balance' => 0]);

        $result = $source->transfer(5000)->to($target)->execute();

        $outTx = $result->outTransaction;
        $inTx = $result->inTransaction;

        $this->assertEquals($inTx->id, $outTx->related_transaction_id);
        $this->assertEquals($outTx->id, $inTx->related_transaction_id);
    }

    public function test_confirm_transaction_linked_to_hold(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        $hold = $wallet->hold(3000)->execute();
        $confirmTx = $hold->confirm();

        $this->assertEquals($hold->id, $confirmTx->related_transaction_id);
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
    // Transaction History Tests
    // =========================================================================

    public function test_wallet_tracks_all_transaction_types(): void
    {
        $user1 = $this->createUser(['email' => 'u1@test.com']);
        $user2 = $this->createUser(['email' => 'u2@test.com']);
        $wallet1 = $user1->createWallet('default', ['balance' => 0]);
        $wallet2 = $user2->createWallet('default', ['balance' => 0]);

        // Deposit
        $wallet1->deposit(10000)->execute();

        // Withdraw
        $wallet1->withdraw(1000)->execute();

        // Transfer out
        $wallet1->transfer(2000)->to($wallet2)->execute();

        // Transfer in (from wallet2)
        $wallet2->transfer(500)->to($wallet1)->execute();

        // Hold and confirm
        $hold = $wallet1->hold(1000)->execute();
        $hold->confirm();

        $txTypes = $wallet1->transactions()->pluck('type')->toArray();

        $this->assertContains(WalletTransaction::TYPE_DEPOSIT, $txTypes);
        $this->assertContains(WalletTransaction::TYPE_WITHDRAW, $txTypes);
        $this->assertContains(WalletTransaction::TYPE_TRANSFER_OUT, $txTypes);
        $this->assertContains(WalletTransaction::TYPE_TRANSFER_IN, $txTypes);
        $this->assertContains(WalletTransaction::TYPE_HOLD, $txTypes);
        $this->assertContains(WalletTransaction::TYPE_CONFIRM, $txTypes);
    }

    public function test_transaction_balance_history_accurate(): void
    {
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);

        $tx1 = $wallet->deposit(1000)->execute();
        $this->assertEquals(0, $tx1->balance_before);
        $this->assertEquals(1000, $tx1->balance_after);

        $tx2 = $wallet->deposit(500)->execute();
        $this->assertEquals(1000, $tx2->balance_before);
        $this->assertEquals(1500, $tx2->balance_after);

        $tx3 = $wallet->withdraw(200)->execute();
        $this->assertEquals(1500, $tx3->balance_before);
        $this->assertEquals(1300, $tx3->balance_after);
    }
}
