<?php

declare(strict_types=1);

namespace Wallet\Tests\Unit;

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;
use Wallet\Testing\FakeWallet;
use Wallet\WalletManager;

/**
 * Unit tests for WalletManager static assertion methods.
 * Tests fake mode lifecycle and all assertion methods.
 */
class WalletManagerAssertionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Ensure clean state
        WalletManager::resetFake();
    }

    protected function tearDown(): void
    {
        WalletManager::resetFake();
        parent::tearDown();
    }

    // =========================================================================
    // Fake Mode Lifecycle
    // =========================================================================

    public function test_fake_enables_fake_mode(): void
    {
        WalletManager::fake();

        $this->assertTrue(WalletManager::isFake());
    }

    public function test_is_fake_returns_true_when_enabled(): void
    {
        WalletManager::fake();

        $this->assertTrue(WalletManager::isFake());
    }

    public function test_is_fake_returns_false_when_disabled(): void
    {
        $this->assertFalse(WalletManager::isFake());
    }

    public function test_reset_fake_disables_fake_mode(): void
    {
        WalletManager::fake();
        WalletManager::resetFake();

        $this->assertFalse(WalletManager::isFake());
    }

    public function test_get_fake_manager_returns_instance(): void
    {
        $fake = WalletManager::fake();

        $this->assertSame($fake, WalletManager::getFakeManager());
    }

    public function test_get_fake_manager_returns_null_when_not_fake(): void
    {
        $this->assertNull(WalletManager::getFakeManager());
    }

    // =========================================================================
    // Assertions Require Fake Mode
    // =========================================================================

    public function test_assert_deposited_throws_without_fake(): void
    {
        $wallet = new FakeWallet(['id' => 1]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Wallet::fake() must be called before using assertions');

        WalletManager::assertDeposited($wallet, 1000);
    }

    public function test_assert_withdrawn_throws_without_fake(): void
    {
        $wallet = new FakeWallet(['id' => 1]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Wallet::fake() must be called before using assertions');

        WalletManager::assertWithdrawn($wallet, 1000);
    }

    public function test_assert_transferred_throws_without_fake(): void
    {
        $wallet1 = new FakeWallet(['id' => 1]);
        $wallet2 = new FakeWallet(['id' => 2]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Wallet::fake() must be called before using assertions');

        WalletManager::assertTransferred($wallet1, $wallet2, 1000);
    }

    // =========================================================================
    // Assert Deposited
    // =========================================================================

    public function test_assert_deposited_passes_for_matching_deposit(): void
    {
        $fake = WalletManager::fake();
        $wallet = $fake->createWallet(['balance' => 0]);

        $fake->deposit($wallet, 5000);

        WalletManager::assertDeposited($wallet, 5000);
        $this->assertTrue(true); // Verify no exception
    }

    public function test_assert_deposited_fails_for_wrong_amount(): void
    {
        $fake = WalletManager::fake();
        $wallet = $fake->createWallet(['balance' => 0]);

        $fake->deposit($wallet, 5000);

        $this->expectException(AssertionFailedError::class);

        WalletManager::assertDeposited($wallet, 3000);
    }

    public function test_assert_deposited_fails_for_wrong_wallet(): void
    {
        $fake = WalletManager::fake();
        $wallet1 = $fake->createWallet(['balance' => 0]);
        $wallet2 = $fake->createWallet(['balance' => 0]);

        $fake->deposit($wallet1, 5000);

        $this->expectException(AssertionFailedError::class);

        WalletManager::assertDeposited($wallet2, 5000);
    }

    public function test_assert_deposited_with_meta_matching(): void
    {
        $fake = WalletManager::fake();
        $wallet = $fake->createWallet(['balance' => 0]);

        $fake->deposit($wallet, 5000, ['meta' => ['source' => 'stripe']]);

        WalletManager::assertDeposited($wallet, 5000, ['source' => 'stripe']);
        $this->assertTrue(true);
    }

    public function test_assert_deposited_fails_with_wrong_meta(): void
    {
        $fake = WalletManager::fake();
        $wallet = $fake->createWallet(['balance' => 0]);

        $fake->deposit($wallet, 5000, ['meta' => ['source' => 'stripe']]);

        $this->expectException(AssertionFailedError::class);

        WalletManager::assertDeposited($wallet, 5000, ['source' => 'paypal']);
    }

    // =========================================================================
    // Assert Withdrawn
    // =========================================================================

    public function test_assert_withdrawn_passes_for_matching_withdraw(): void
    {
        $fake = WalletManager::fake();
        $wallet = $fake->createWallet(['balance' => 10000]);

        $fake->withdraw($wallet, 3000);

        WalletManager::assertWithdrawn($wallet, 3000);
        $this->assertTrue(true);
    }

    public function test_assert_withdrawn_fails_for_wrong_amount(): void
    {
        $fake = WalletManager::fake();
        $wallet = $fake->createWallet(['balance' => 10000]);

        $fake->withdraw($wallet, 3000);

        $this->expectException(AssertionFailedError::class);

        WalletManager::assertWithdrawn($wallet, 5000);
    }

    public function test_assert_withdrawn_with_meta_matching(): void
    {
        $fake = WalletManager::fake();
        $wallet = $fake->createWallet(['balance' => 10000]);

        $fake->withdraw($wallet, 3000, ['meta' => ['reason' => 'refund']]);

        WalletManager::assertWithdrawn($wallet, 3000, ['reason' => 'refund']);
        $this->assertTrue(true);
    }

    // =========================================================================
    // Assert Transferred
    // =========================================================================

    public function test_assert_transferred_passes_for_matching_transfer(): void
    {
        $fake = WalletManager::fake();
        $source = $fake->createWallet(['balance' => 10000]);
        $target = $fake->createWallet(['balance' => 0]);

        $fake->transfer($source, $target, 5000);

        WalletManager::assertTransferred($source, $target, 5000);
        $this->assertTrue(true);
    }

    public function test_assert_transferred_fails_for_wrong_amount(): void
    {
        $fake = WalletManager::fake();
        $source = $fake->createWallet(['balance' => 10000]);
        $target = $fake->createWallet(['balance' => 0]);

        $fake->transfer($source, $target, 5000);

        $this->expectException(AssertionFailedError::class);

        WalletManager::assertTransferred($source, $target, 3000);
    }

    public function test_assert_transferred_fails_for_wrong_wallets(): void
    {
        $fake = WalletManager::fake();
        $wallet1 = $fake->createWallet(['balance' => 10000]);
        $wallet2 = $fake->createWallet(['balance' => 10000]);
        $wallet3 = $fake->createWallet(['balance' => 0]);

        $fake->transfer($wallet1, $wallet3, 5000);

        $this->expectException(AssertionFailedError::class);

        WalletManager::assertTransferred($wallet2, $wallet3, 5000);
    }

    // =========================================================================
    // Assert Held
    // =========================================================================

    public function test_assert_held_passes_for_matching_hold(): void
    {
        $fake = WalletManager::fake();
        $wallet = $fake->createWallet(['balance' => 10000]);

        $fake->hold($wallet, 3000);

        WalletManager::assertHeld($wallet, 3000);
        $this->assertTrue(true);
    }

    public function test_assert_held_fails_for_wrong_amount(): void
    {
        $fake = WalletManager::fake();
        $wallet = $fake->createWallet(['balance' => 10000]);

        $fake->hold($wallet, 3000);

        $this->expectException(AssertionFailedError::class);

        WalletManager::assertHeld($wallet, 5000);
    }

    // =========================================================================
    // Assert Hold Confirmed/Cancelled
    // =========================================================================

    public function test_assert_hold_confirmed_passes_when_confirmed(): void
    {
        $fake = WalletManager::fake();
        $wallet = $fake->createWallet(['balance' => 10000]);

        $hold = $fake->hold($wallet, 3000);
        $hold->confirm();

        WalletManager::assertHoldConfirmed($hold);
        $this->assertTrue(true);
    }

    public function test_assert_hold_confirmed_fails_when_pending(): void
    {
        $fake = WalletManager::fake();
        $wallet = $fake->createWallet(['balance' => 10000]);

        $hold = $fake->hold($wallet, 3000);

        $this->expectException(AssertionFailedError::class);

        WalletManager::assertHoldConfirmed($hold);
    }

    public function test_assert_hold_cancelled_passes_when_cancelled(): void
    {
        $fake = WalletManager::fake();
        $wallet = $fake->createWallet(['balance' => 10000]);

        $hold = $fake->hold($wallet, 3000);
        $hold->cancel();

        WalletManager::assertHoldCancelled($hold);
        $this->assertTrue(true);
    }

    public function test_assert_hold_cancelled_fails_when_pending(): void
    {
        $fake = WalletManager::fake();
        $wallet = $fake->createWallet(['balance' => 10000]);

        $hold = $fake->hold($wallet, 3000);

        $this->expectException(AssertionFailedError::class);

        WalletManager::assertHoldCancelled($hold);
    }

    // =========================================================================
    // Balance Assertions
    // =========================================================================

    public function test_assert_balance_is_passes_for_correct_balance(): void
    {
        $fake = WalletManager::fake();
        $wallet = $fake->createWallet(['balance' => 5000]);

        WalletManager::assertBalanceIs($wallet, 5000);
        $this->assertTrue(true);
    }

    public function test_assert_balance_is_fails_for_wrong_balance(): void
    {
        $fake = WalletManager::fake();
        $wallet = $fake->createWallet(['balance' => 5000]);

        $this->expectException(AssertionFailedError::class);

        WalletManager::assertBalanceIs($wallet, 3000);
    }

    public function test_assert_available_balance_is_passes(): void
    {
        $fake = WalletManager::fake();
        $wallet = $fake->createWallet([
            'balance' => 10000,
            'held_amount' => 3000,
        ]);

        WalletManager::assertAvailableBalanceIs($wallet, 7000);
        $this->assertTrue(true);
    }

    public function test_assert_held_amount_is_passes(): void
    {
        $fake = WalletManager::fake();
        $wallet = $fake->createWallet([
            'balance' => 10000,
            'held_amount' => 2500,
        ]);

        WalletManager::assertHeldAmountIs($wallet, 2500);
        $this->assertTrue(true);
    }

    // =========================================================================
    // Nothing Assertions
    // =========================================================================

    public function test_assert_nothing_deposited_passes_when_no_deposits(): void
    {
        WalletManager::fake();

        WalletManager::assertNothingDeposited();
        $this->assertTrue(true);
    }

    public function test_assert_nothing_deposited_fails_when_deposits_exist(): void
    {
        $fake = WalletManager::fake();
        $wallet = $fake->createWallet(['balance' => 0]);

        $fake->deposit($wallet, 1000);

        $this->expectException(AssertionFailedError::class);

        WalletManager::assertNothingDeposited();
    }

    public function test_assert_nothing_withdrawn_passes(): void
    {
        WalletManager::fake();

        WalletManager::assertNothingWithdrawn();
        $this->assertTrue(true);
    }

    public function test_assert_nothing_transferred_passes(): void
    {
        WalletManager::fake();

        WalletManager::assertNothingTransferred();
        $this->assertTrue(true);
    }

    public function test_assert_no_operations_passes_when_empty(): void
    {
        WalletManager::fake();

        WalletManager::assertNoOperations();
        $this->assertTrue(true);
    }

    public function test_assert_no_operations_fails_when_operations_exist(): void
    {
        $fake = WalletManager::fake();
        $wallet = $fake->createWallet(['balance' => 10000]);

        $fake->deposit($wallet, 1000);

        $this->expectException(AssertionFailedError::class);

        WalletManager::assertNoOperations();
    }

    // =========================================================================
    // Operation Count Assertions
    // =========================================================================

    public function test_assert_operation_count_passes_for_correct_count(): void
    {
        $fake = WalletManager::fake();
        $wallet = $fake->createWallet(['balance' => 10000]);

        $fake->deposit($wallet, 1000);
        $fake->withdraw($wallet, 500);

        WalletManager::assertOperationCount(2);
        $this->assertTrue(true);
    }

    public function test_assert_operation_count_fails_for_wrong_count(): void
    {
        $fake = WalletManager::fake();
        $wallet = $fake->createWallet(['balance' => 10000]);

        $fake->deposit($wallet, 1000);

        $this->expectException(AssertionFailedError::class);

        WalletManager::assertOperationCount(5);
    }

    public function test_assert_operation_count_zero_passes_when_empty(): void
    {
        WalletManager::fake();

        WalletManager::assertOperationCount(0);
        $this->assertTrue(true);
    }
}
