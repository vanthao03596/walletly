<?php

declare(strict_types=1);

namespace Wallet\Testing\Assertions;

use PHPUnit\Framework\Assert as PHPUnit;
use Wallet\Models\Wallet;
use Wallet\Testing\FakeHold;
use Wallet\Testing\FakeWallet;
use Wallet\Testing\FakeWalletManager;

/**
 * PHPUnit assertions for wallet operations.
 */
trait WalletAssertions
{
    /**
     * Get the fake wallet manager.
     */
    abstract protected function getFakeManager(): FakeWalletManager;

    /**
     * Assert that a deposit was made.
     *
     * @param  array<string, mixed>|null  $meta
     */
    public function assertDeposited(FakeWallet|Wallet $wallet, int $amount, ?array $meta = null): void
    {
        $walletId = $wallet instanceof FakeWallet ? $wallet->id : $wallet->id;

        $found = collect($this->getFakeManager()->getOperations())
            ->filter(fn ($op) => $op->type === 'deposit'
                    && $op->wallet->id === $walletId
                    && $op->amount === $amount
                    && ($meta === null || $op->meta === $meta)
            );

        PHPUnit::assertTrue(
            $found->isNotEmpty(),
            "Failed asserting that deposit of {$amount} was made to wallet #{$walletId}"
        );
    }

    /**
     * Assert that a withdrawal was made.
     *
     * @param  array<string, mixed>|null  $meta
     */
    public function assertWithdrawn(FakeWallet|Wallet $wallet, int $amount, ?array $meta = null): void
    {
        $walletId = $wallet instanceof FakeWallet ? $wallet->id : $wallet->id;

        $found = collect($this->getFakeManager()->getOperations())
            ->filter(fn ($op) => $op->type === 'withdraw'
                    && $op->wallet->id === $walletId
                    && $op->amount === $amount
                    && ($meta === null || $op->meta === $meta)
            );

        PHPUnit::assertTrue(
            $found->isNotEmpty(),
            "Failed asserting that withdrawal of {$amount} was made from wallet #{$walletId}"
        );
    }

    /**
     * Assert that a transfer was made.
     */
    public function assertTransferred(FakeWallet|Wallet $from, FakeWallet|Wallet $to, int $amount): void
    {
        $fromId = $from instanceof FakeWallet ? $from->id : $from->id;
        $toId = $to instanceof FakeWallet ? $to->id : $to->id;

        $found = collect($this->getFakeManager()->getOperations())
            ->filter(fn ($op) => $op->type === 'transfer'
                    && $op->wallet->id === $fromId
                    && $op->targetWallet?->id === $toId
                    && $op->amount === $amount
            );

        PHPUnit::assertTrue(
            $found->isNotEmpty(),
            "Failed asserting transfer of {$amount} from wallet #{$fromId} to wallet #{$toId}"
        );
    }

    /**
     * Assert that a hold was created.
     */
    public function assertHeld(FakeWallet|Wallet $wallet, int $amount): void
    {
        $walletId = $wallet instanceof FakeWallet ? $wallet->id : $wallet->id;

        $found = collect($this->getFakeManager()->getOperations())
            ->filter(fn ($op) => $op->type === 'hold'
                    && $op->wallet->id === $walletId
                    && $op->amount === $amount
            );

        PHPUnit::assertTrue(
            $found->isNotEmpty(),
            "Failed asserting that hold of {$amount} was created on wallet #{$walletId}"
        );
    }

    /**
     * Assert that a hold was confirmed.
     */
    public function assertHoldConfirmed(FakeHold $hold): void
    {
        PHPUnit::assertTrue(
            $hold->isConfirmed(),
            "Failed asserting that hold #{$hold->id} was confirmed"
        );
    }

    /**
     * Assert that a hold was cancelled.
     */
    public function assertHoldCancelled(FakeHold $hold): void
    {
        PHPUnit::assertTrue(
            $hold->isCancelled(),
            "Failed asserting that hold #{$hold->id} was cancelled"
        );
    }

    /**
     * Assert wallet balance equals expected value.
     */
    public function assertBalanceIs(FakeWallet|Wallet $wallet, int $expected): void
    {
        $actual = $wallet instanceof FakeWallet
            ? $wallet->balance
            : $wallet->getBalance();

        $walletId = $wallet instanceof FakeWallet ? $wallet->id : $wallet->id;

        PHPUnit::assertEquals(
            $expected,
            $actual,
            "Failed asserting that wallet #{$walletId} balance is {$expected}, got {$actual}"
        );
    }

    /**
     * Assert wallet available balance equals expected value.
     */
    public function assertAvailableBalanceIs(FakeWallet|Wallet $wallet, int $expected): void
    {
        $actual = $wallet->getAvailableBalance();
        $walletId = $wallet instanceof FakeWallet ? $wallet->id : $wallet->id;

        PHPUnit::assertEquals(
            $expected,
            $actual,
            "Failed asserting that wallet #{$walletId} available balance is {$expected}, got {$actual}"
        );
    }

    /**
     * Assert wallet held amount equals expected value.
     */
    public function assertHeldAmountIs(FakeWallet|Wallet $wallet, int $expected): void
    {
        $actual = $wallet instanceof FakeWallet
            ? $wallet->held_amount
            : $wallet->getHeldAmount();

        $walletId = $wallet instanceof FakeWallet ? $wallet->id : $wallet->id;

        PHPUnit::assertEquals(
            $expected,
            $actual,
            "Failed asserting that wallet #{$walletId} held amount is {$expected}, got {$actual}"
        );
    }

    /**
     * Assert no deposits were made.
     */
    public function assertNothingDeposited(): void
    {
        $deposits = collect($this->getFakeManager()->getOperations())
            ->filter(fn ($op) => $op->type === 'deposit');

        PHPUnit::assertTrue(
            $deposits->isEmpty(),
            "Failed asserting that no deposits were made. Found {$deposits->count()} deposit(s)."
        );
    }

    /**
     * Assert no withdrawals were made.
     */
    public function assertNothingWithdrawn(): void
    {
        $withdrawals = collect($this->getFakeManager()->getOperations())
            ->filter(fn ($op) => $op->type === 'withdraw');

        PHPUnit::assertTrue(
            $withdrawals->isEmpty(),
            "Failed asserting that no withdrawals were made. Found {$withdrawals->count()} withdrawal(s)."
        );
    }

    /**
     * Assert no transfers were made.
     */
    public function assertNothingTransferred(): void
    {
        $transfers = collect($this->getFakeManager()->getOperations())
            ->filter(fn ($op) => $op->type === 'transfer');

        PHPUnit::assertTrue(
            $transfers->isEmpty(),
            "Failed asserting that no transfers were made. Found {$transfers->count()} transfer(s)."
        );
    }

    /**
     * Assert no operations were performed.
     */
    public function assertNoOperations(): void
    {
        $operations = $this->getFakeManager()->getOperations();

        PHPUnit::assertEmpty(
            $operations,
            'Failed asserting that no wallet operations were performed. Found '.count($operations).' operation(s).'
        );
    }

    /**
     * Assert a specific number of operations were performed.
     */
    public function assertOperationCount(int $expected): void
    {
        $actual = count($this->getFakeManager()->getOperations());

        PHPUnit::assertEquals(
            $expected,
            $actual,
            "Failed asserting that {$expected} operations were performed, got {$actual}"
        );
    }
}
