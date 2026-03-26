<?php

declare(strict_types=1);

namespace Wallet;

use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Assert as PHPUnit;
use Wallet\Models\Wallet as WalletModel;
use Wallet\Testing\FakeHold;
use Wallet\Testing\FakeWallet;
use Wallet\Testing\FakeWalletManager;

final class WalletManager
{
    /**
     * The fake wallet manager instance for testing.
     */
    protected static ?FakeWalletManager $fakeManager = null;

    /**
     * Create a new WalletManager instance.
     *
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        protected array $config = []
    ) {}

    /**
     * Get or create a wallet for the given holder.
     */
    public function of(Model $holder, string $name = 'default'): WalletModel
    {
        $wallet = WalletModel::query()
            ->where('holder_type', $holder->getMorphClass())
            ->where('holder_id', $holder->getKey())
            ->where('name', $name)
            ->first();

        if ($wallet) {
            return $wallet;
        }

        // Auto-create default wallet if configured
        if ($name === ($this->config['default']['name'] ?? 'default')
            && ($this->config['auto_create_default'] ?? true)) {
            return $this->createWallet($holder, $name);
        }

        throw new Exceptions\WalletNotFoundException(
            "Wallet '{$name}' not found for holder"
        );
    }

    /**
     * Create a new wallet for the holder.
     *
     * @param  array<string, mixed>  $options
     */
    public function createWallet(Model $holder, string $name = 'default', array $options = []): WalletModel
    {
        $wallet = WalletModel::create([
            'holder_type' => $holder->getMorphClass(),
            'holder_id' => $holder->getKey(),
            'name' => $name,
            'currency' => $options['currency'] ?? $this->config['default']['currency'] ?? 'USD',
            'decimal_places' => $options['decimal_places'] ?? $this->config['default']['decimal_places'] ?? 2,
            'meta' => $options['meta'] ?? null,
        ]);

        // Create auditable initial deposit if non-zero balance requested
        $initialBalance = $options['balance'] ?? 0;
        if ($initialBalance > 0) {
            $wallet->deposit($initialBalance)
                ->withDescription('Initial balance')
                ->execute();
            $wallet->refresh();
        }

        return $wallet;
    }

    /**
     * Create a batch operation builder.
     */
    public function batch(): Operations\BatchOperationBuilder
    {
        return new Operations\BatchOperationBuilder;
    }

    /**
     * Enable fake mode for testing.
     */
    public static function fake(): FakeWalletManager
    {
        self::$fakeManager = new FakeWalletManager;

        return self::$fakeManager;
    }

    /**
     * Reset fake mode.
     */
    public static function resetFake(): void
    {
        self::$fakeManager?->reset();
        self::$fakeManager = null;
    }

    /**
     * Check if fake mode is enabled.
     */
    public static function isFake(): bool
    {
        return self::$fakeManager !== null;
    }

    /**
     * Get the fake manager instance.
     */
    public static function getFakeManager(): ?FakeWalletManager
    {
        return self::$fakeManager;
    }

    /**
     * Get configuration value.
     */
    public function getConfig(string $key, mixed $default = null): mixed
    {
        return data_get($this->config, $key, $default);
    }

    // =========================================================================
    // Static Assertion Methods (for Wallet::assertDeposited() syntax)
    // =========================================================================

    /**
     * Ensure fake mode is enabled.
     *
     * @throws \RuntimeException
     */
    protected static function ensureFake(): void
    {
        if (! self::isFake()) {
            throw new \RuntimeException('Wallet::fake() must be called before using assertions');
        }
    }

    /**
     * Assert that a deposit was made.
     *
     * @param  array<string, mixed>|null  $meta
     */
    public static function assertDeposited(FakeWallet|WalletModel $wallet, int $amount, ?array $meta = null): void
    {
        self::ensureFake();

        $walletId = $wallet instanceof FakeWallet ? $wallet->id : $wallet->id;

        $found = collect(self::$fakeManager->getOperations())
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
    public static function assertWithdrawn(FakeWallet|WalletModel $wallet, int $amount, ?array $meta = null): void
    {
        self::ensureFake();

        $walletId = $wallet instanceof FakeWallet ? $wallet->id : $wallet->id;

        $found = collect(self::$fakeManager->getOperations())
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
    public static function assertTransferred(FakeWallet|WalletModel $from, FakeWallet|WalletModel $to, int $amount): void
    {
        self::ensureFake();

        $fromId = $from instanceof FakeWallet ? $from->id : $from->id;
        $toId = $to instanceof FakeWallet ? $to->id : $to->id;

        $found = collect(self::$fakeManager->getOperations())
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
    public static function assertHeld(FakeWallet|WalletModel $wallet, int $amount): void
    {
        self::ensureFake();

        $walletId = $wallet instanceof FakeWallet ? $wallet->id : $wallet->id;

        $found = collect(self::$fakeManager->getOperations())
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
    public static function assertHoldConfirmed(FakeHold $hold): void
    {
        PHPUnit::assertTrue(
            $hold->isConfirmed(),
            "Failed asserting that hold #{$hold->id} was confirmed"
        );
    }

    /**
     * Assert that a hold was cancelled.
     */
    public static function assertHoldCancelled(FakeHold $hold): void
    {
        PHPUnit::assertTrue(
            $hold->isCancelled(),
            "Failed asserting that hold #{$hold->id} was cancelled"
        );
    }

    /**
     * Assert wallet balance equals expected value.
     */
    public static function assertBalanceIs(FakeWallet|WalletModel $wallet, int $expected): void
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
    public static function assertAvailableBalanceIs(FakeWallet|WalletModel $wallet, int $expected): void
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
    public static function assertHeldAmountIs(FakeWallet|WalletModel $wallet, int $expected): void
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
    public static function assertNothingDeposited(): void
    {
        self::ensureFake();

        $deposits = collect(self::$fakeManager->getOperations())
            ->filter(fn ($op) => $op->type === 'deposit');

        PHPUnit::assertTrue(
            $deposits->isEmpty(),
            "Failed asserting that no deposits were made. Found {$deposits->count()} deposit(s)."
        );
    }

    /**
     * Assert no withdrawals were made.
     */
    public static function assertNothingWithdrawn(): void
    {
        self::ensureFake();

        $withdrawals = collect(self::$fakeManager->getOperations())
            ->filter(fn ($op) => $op->type === 'withdraw');

        PHPUnit::assertTrue(
            $withdrawals->isEmpty(),
            "Failed asserting that no withdrawals were made. Found {$withdrawals->count()} withdrawal(s)."
        );
    }

    /**
     * Assert no transfers were made.
     */
    public static function assertNothingTransferred(): void
    {
        self::ensureFake();

        $transfers = collect(self::$fakeManager->getOperations())
            ->filter(fn ($op) => $op->type === 'transfer');

        PHPUnit::assertTrue(
            $transfers->isEmpty(),
            "Failed asserting that no transfers were made. Found {$transfers->count()} transfer(s)."
        );
    }

    /**
     * Assert no operations were performed.
     */
    public static function assertNoOperations(): void
    {
        self::ensureFake();

        $operations = self::$fakeManager->getOperations();

        PHPUnit::assertEmpty(
            $operations,
            'Failed asserting that no wallet operations were performed. Found '.count($operations).' operation(s).'
        );
    }

    /**
     * Assert a specific number of operations were performed.
     */
    public static function assertOperationCount(int $expected): void
    {
        self::ensureFake();

        $actual = count(self::$fakeManager->getOperations());

        PHPUnit::assertEquals(
            $expected,
            $actual,
            "Failed asserting that {$expected} operations were performed, got {$actual}"
        );
    }
}
