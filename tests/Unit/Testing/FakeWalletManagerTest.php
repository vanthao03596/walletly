<?php

declare(strict_types=1);

namespace Wallet\Tests\Unit\Testing;

use PHPUnit\Framework\TestCase;
use Wallet\Exceptions\InsufficientBalanceException;
use Wallet\Testing\FakeHold;
use Wallet\Testing\FakeWallet;
use Wallet\Testing\FakeWalletManager;
use Wallet\Testing\RecordedOperation;

/**
 * Unit tests for FakeWalletManager.
 * Tests wallet creation, operations, holds, and operations tracking.
 */
class FakeWalletManagerTest extends TestCase
{
    private FakeWalletManager $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = new FakeWalletManager;
    }

    protected function tearDown(): void
    {
        $this->manager->reset();
        parent::tearDown();
    }

    // =========================================================================
    // Wallet Creation
    // =========================================================================

    public function test_create_wallet_returns_fake_wallet(): void
    {
        $wallet = $this->manager->createWallet();

        $this->assertInstanceOf(FakeWallet::class, $wallet);
    }

    public function test_create_wallet_increments_id(): void
    {
        $wallet1 = $this->manager->createWallet();
        $wallet2 = $this->manager->createWallet();
        $wallet3 = $this->manager->createWallet();

        $this->assertSame(1, $wallet1->id);
        $this->assertSame(2, $wallet2->id);
        $this->assertSame(3, $wallet3->id);
    }

    public function test_create_wallet_accepts_attributes(): void
    {
        $wallet = $this->manager->createWallet([
            'balance' => 10000,
            'currency' => 'EUR',
            'decimal_places' => 3,
        ]);

        $this->assertSame(10000, $wallet->balance);
        $this->assertSame('EUR', $wallet->currency);
        $this->assertSame(3, $wallet->decimal_places);
    }

    public function test_get_wallets_returns_all_created(): void
    {
        $this->manager->createWallet();
        $this->manager->createWallet();
        $this->manager->createWallet();

        $wallets = $this->manager->getWallets();

        $this->assertCount(3, $wallets);
    }

    public function test_get_wallets_returns_empty_array_when_none_created(): void
    {
        $wallets = $this->manager->getWallets();

        $this->assertIsArray($wallets);
        $this->assertEmpty($wallets);
    }

    // =========================================================================
    // Deposit Operations
    // =========================================================================

    public function test_deposit_increases_balance(): void
    {
        $wallet = $this->manager->createWallet(['balance' => 5000]);

        $this->manager->deposit($wallet, 3000);

        $this->assertSame(8000, $wallet->balance);
    }

    public function test_deposit_records_operation(): void
    {
        $wallet = $this->manager->createWallet();

        $this->manager->deposit($wallet, 1000);

        $operations = $this->manager->getOperations();
        $this->assertCount(1, $operations);
        $this->assertSame('deposit', $operations[0]->type);
    }

    public function test_deposit_returns_recorded_operation(): void
    {
        $wallet = $this->manager->createWallet();

        $operation = $this->manager->deposit($wallet, 1000);

        $this->assertInstanceOf(RecordedOperation::class, $operation);
    }

    public function test_deposit_with_options(): void
    {
        $wallet = $this->manager->createWallet();

        $operation = $this->manager->deposit($wallet, 1000, [
            'meta' => ['source' => 'stripe'],
            'description' => 'Payment received',
            'performed_by' => 42,
        ]);

        $this->assertSame(['source' => 'stripe'], $operation->meta);
        $this->assertSame('Payment received', $operation->description);
        $this->assertSame(42, $operation->performedBy);
    }

    // =========================================================================
    // Withdraw Operations
    // =========================================================================

    public function test_withdraw_decreases_balance(): void
    {
        $wallet = $this->manager->createWallet(['balance' => 10000]);

        $this->manager->withdraw($wallet, 3000);

        $this->assertSame(7000, $wallet->balance);
    }

    public function test_withdraw_records_operation(): void
    {
        $wallet = $this->manager->createWallet(['balance' => 10000]);

        $this->manager->withdraw($wallet, 1000);

        $operations = $this->manager->getOperations();
        $this->assertCount(1, $operations);
        $this->assertSame('withdraw', $operations[0]->type);
    }

    public function test_withdraw_throws_insufficient_balance(): void
    {
        $wallet = $this->manager->createWallet(['balance' => 1000]);

        $this->expectException(InsufficientBalanceException::class);

        $this->manager->withdraw($wallet, 2000);
    }

    public function test_withdraw_respects_held_amount(): void
    {
        $wallet = $this->manager->createWallet([
            'balance' => 10000,
            'held_amount' => 8000,
        ]);

        // Available is 2000, can't withdraw 3000
        $this->expectException(InsufficientBalanceException::class);

        $this->manager->withdraw($wallet, 3000);
    }

    // =========================================================================
    // Transfer Operations
    // =========================================================================

    public function test_transfer_moves_balance_between_wallets(): void
    {
        $source = $this->manager->createWallet(['balance' => 10000]);
        $target = $this->manager->createWallet(['balance' => 5000]);

        $this->manager->transfer($source, $target, 3000);

        $this->assertSame(7000, $source->balance);
        $this->assertSame(8000, $target->balance);
    }

    public function test_transfer_records_operation(): void
    {
        $source = $this->manager->createWallet(['balance' => 10000]);
        $target = $this->manager->createWallet(['balance' => 5000]);

        $this->manager->transfer($source, $target, 3000);

        $operations = $this->manager->getOperations();
        $this->assertCount(1, $operations);
        $this->assertSame('transfer', $operations[0]->type);
    }

    public function test_transfer_throws_insufficient_balance(): void
    {
        $source = $this->manager->createWallet(['balance' => 1000]);
        $target = $this->manager->createWallet(['balance' => 5000]);

        $this->expectException(InsufficientBalanceException::class);

        $this->manager->transfer($source, $target, 2000);
    }

    public function test_transfer_records_target_wallet(): void
    {
        $source = $this->manager->createWallet(['balance' => 10000]);
        $target = $this->manager->createWallet(['balance' => 5000]);

        $this->manager->transfer($source, $target, 3000);

        $operations = $this->manager->getOperations();
        $this->assertSame($target, $operations[0]->targetWallet);
    }

    // =========================================================================
    // Hold Operations
    // =========================================================================

    public function test_hold_increases_held_amount(): void
    {
        $wallet = $this->manager->createWallet(['balance' => 10000]);

        $this->manager->hold($wallet, 3000);

        $this->assertSame(3000, $wallet->held_amount);
    }

    public function test_hold_returns_fake_hold(): void
    {
        $wallet = $this->manager->createWallet(['balance' => 10000]);

        $hold = $this->manager->hold($wallet, 3000);

        $this->assertInstanceOf(FakeHold::class, $hold);
    }

    public function test_hold_records_operation(): void
    {
        $wallet = $this->manager->createWallet(['balance' => 10000]);

        $this->manager->hold($wallet, 3000);

        $operations = $this->manager->getOperations();
        $this->assertCount(1, $operations);
        $this->assertSame('hold', $operations[0]->type);
    }

    public function test_hold_throws_insufficient_balance(): void
    {
        $wallet = $this->manager->createWallet(['balance' => 1000]);

        $this->expectException(InsufficientBalanceException::class);

        $this->manager->hold($wallet, 2000);
    }

    public function test_get_holds_returns_all_holds(): void
    {
        $wallet = $this->manager->createWallet(['balance' => 10000]);

        $this->manager->hold($wallet, 1000);
        $this->manager->hold($wallet, 2000);

        $holds = $this->manager->getHolds();

        $this->assertCount(2, $holds);
    }

    // =========================================================================
    // Operations Tracking
    // =========================================================================

    public function test_get_operations_returns_all_operations(): void
    {
        $wallet = $this->manager->createWallet(['balance' => 10000]);

        $this->manager->deposit($wallet, 1000);
        $this->manager->withdraw($wallet, 500);
        $this->manager->hold($wallet, 200);

        $operations = $this->manager->getOperations();

        $this->assertCount(3, $operations);
    }

    public function test_operations_contain_correct_type(): void
    {
        $wallet = $this->manager->createWallet(['balance' => 10000]);

        $this->manager->deposit($wallet, 1000);

        $operations = $this->manager->getOperations();
        $this->assertSame('deposit', $operations[0]->type);
    }

    public function test_operations_contain_correct_amount(): void
    {
        $wallet = $this->manager->createWallet(['balance' => 10000]);

        $this->manager->deposit($wallet, 5555);

        $operations = $this->manager->getOperations();
        $this->assertSame(5555, $operations[0]->amount);
    }

    public function test_operations_contain_meta(): void
    {
        $wallet = $this->manager->createWallet(['balance' => 10000]);

        $this->manager->deposit($wallet, 1000, [
            'meta' => ['custom' => 'data'],
        ]);

        $operations = $this->manager->getOperations();
        $this->assertSame(['custom' => 'data'], $operations[0]->meta);
    }

    public function test_operations_contain_wallet_reference(): void
    {
        $wallet = $this->manager->createWallet(['balance' => 10000]);

        $this->manager->deposit($wallet, 1000);

        $operations = $this->manager->getOperations();
        $this->assertSame($wallet, $operations[0]->wallet);
    }

    // =========================================================================
    // Reset
    // =========================================================================

    public function test_reset_clears_wallets(): void
    {
        $this->manager->createWallet();
        $this->manager->createWallet();

        $this->manager->reset();

        $this->assertEmpty($this->manager->getWallets());
    }

    public function test_reset_clears_operations(): void
    {
        $wallet = $this->manager->createWallet(['balance' => 10000]);
        $this->manager->deposit($wallet, 1000);

        $this->manager->reset();

        $this->assertEmpty($this->manager->getOperations());
    }

    public function test_reset_clears_holds(): void
    {
        $wallet = $this->manager->createWallet(['balance' => 10000]);
        $this->manager->hold($wallet, 1000);

        $this->manager->reset();

        $this->assertEmpty($this->manager->getHolds());
    }

    public function test_reset_resets_wallet_id_counter(): void
    {
        $this->manager->createWallet();
        $this->manager->createWallet();

        $this->manager->reset();

        $wallet = $this->manager->createWallet();
        $this->assertSame(1, $wallet->id);
    }
}
