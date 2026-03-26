# Testing Guide

Walletly ships with a full in-memory fake layer. No database is required. All operations run in memory and every call is recorded so you can assert exactly what happened.

---

## Fake Mode Overview

Call `WalletManager::fake()` before your test logic. This swaps the real manager for a `FakeWalletManager` that stores everything in plain PHP arrays.

```php
use Wallet\WalletManager;

$fake = WalletManager::fake(); // returns FakeWalletManager
```

After `fake()` is active, use `$fake` directly to create wallets and run operations. Static assertion methods on `WalletManager` also become available.

---

## Setup and Teardown

```php
use PHPUnit\Framework\TestCase;
use Wallet\WalletManager;
use Wallet\Testing\FakeWalletManager;

class OrderPaymentTest extends TestCase
{
    private FakeWalletManager $wallet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wallet = WalletManager::fake();
    }

    protected function tearDown(): void
    {
        WalletManager::resetFake(); // clears all state, resets ID counters
        parent::tearDown();
    }
}
```

`resetFake()` calls `FakeWalletManager::reset()` internally and sets the static instance to `null`. Always call it in teardown to prevent state leaking between tests.

---

## FakeWalletManager

The object returned by `WalletManager::fake()`.

### createWallet

```php
$wallet = $fake->createWallet([
    'balance'        => 10000,   // integer, smallest unit (cents)
    'currency'       => 'USD',
    'decimal_places' => 2,
    'name'           => 'main',
    'holder_type'    => 'App\\Models\\User',
    'holder_id'      => 42,
    'meta'           => ['tier' => 'gold'],
]);
```

All attributes are optional. Defaults: `balance=0`, `currency='USD'`, `decimal_places=2`, `name='default'`. Each wallet receives an auto-incremented integer `id`.

### deposit

```php
$op = $fake->deposit($wallet, 5000, [
    'meta'             => ['reason' => 'top-up'],
    'description'      => 'Monthly top-up',
    'reference'        => $eloquentModel,   // optional Model
    'reference_string' => 'order-99',       // optional string reference
    'performed_by'     => $userModel,       // Model or int
]);
```

Increments `$wallet->balance` by `$amount` and records a `RecordedOperation` of type `deposit`.

### withdraw

```php
$op = $fake->withdraw($wallet, 2000, ['meta' => ['reason' => 'purchase']]);
```

Throws `InsufficientBalanceException` if `getAvailableBalance() < $amount`. Decrements `$wallet->balance`.

### transfer

```php
$op = $fake->transfer($source, $target, 1500);
```

Throws `InsufficientBalanceException` on the source wallet if funds are insufficient. Moves the amount from `$source->balance` to `$target->balance` atomically.

### hold

```php
$hold = $fake->hold($wallet, 3000, [
    'expires_at' => now()->addHours(24),
    'meta'       => ['order_id' => 7],
]);
```

Throws `InsufficientBalanceException` if available balance is insufficient. Increments `$wallet->held_amount` and records a `RecordedOperation` of type `hold`. Returns a `FakeHold`.

### Inspection methods

```php
$fake->getOperations(); // array<int, RecordedOperation>
$fake->getWallets();    // array<int, FakeWallet>
$fake->getHolds();      // array<int, FakeHold>
$fake->reset();         // clears everything, resets ID counters
```

---

## FakeWallet

Plain PHP object. All properties are public.

```php
$wallet->id;               // int  — auto-incremented
$wallet->balance;          // int  — total balance (smallest unit)
$wallet->held_amount;      // int  — sum of active holds
$wallet->currency;         // string
$wallet->decimal_places;   // int
$wallet->name;             // string
$wallet->meta;             // array<string, mixed>|null
$wallet->holder_type;      // string|null
$wallet->holder_id;        // int|null
```

### Balance methods

```php
$wallet->getBalance();           // int   — raw balance
$wallet->getHeldAmount();        // int   — raw held amount
$wallet->getAvailableBalance();  // int   — balance - held_amount
$wallet->getBalanceFloat();      // string — formatted decimal, e.g. "100.00"
$wallet->canWithdraw(2000);      // bool  — checks available balance
$wallet->canWithdraw(2000, true); // bool — ignores holds
```

---

## FakeHold

```php
$hold->id;         // int
$hold->status;     // 'pending' | 'completed' | 'cancelled'
$hold->amount;     // int
$hold->wallet;     // FakeWallet
$hold->expires_at; // Carbon|null
```

### Actions

```php
// Confirm: deducts from balance and held_amount, sets status='completed'
$hold->confirm();

// Cancel: releases held_amount, sets status='cancelled'
$hold->cancel();
```

Both throw `HoldAlreadyProcessedException` if the hold is not pending. `confirm()` also throws `HoldExpiredException` when `expires_at` is in the past.

### Status checks

```php
$hold->isPending();    // bool
$hold->isConfirmed();  // bool — status === 'completed'
$hold->isCancelled();  // bool
$hold->isExpired();    // bool — expires_at is in the past
```

---

## RecordedOperation

Every call to `deposit`, `withdraw`, `transfer`, and `hold` appends one `RecordedOperation` to the manager's operations list.

### Properties (all readonly)

```php
$op->type;            // string — 'deposit'|'withdraw'|'transfer'|'hold'
$op->wallet;          // FakeWallet — source wallet
$op->amount;          // int
$op->targetWallet;    // FakeWallet|null — only set for transfer
$op->meta;            // array<string, mixed>|null
$op->reference;       // Model|null
$op->referenceString; // string|null
$op->description;     // string|null
$op->performedBy;     // int|null — resolved to ID
$op->hold;            // FakeHold|null — only set for hold
```

### Type checks

```php
$op->isDeposit();   // bool
$op->isWithdraw();  // bool
$op->isTransfer();  // bool
$op->isHold();      // bool
```

---

## Assertions

Two styles are available: static calls on `WalletManager` and instance calls via the `WalletAssertions` trait. Both produce the same PHPUnit assertion failures.

### Static assertions (via WalletManager)

```php
// Deposit
WalletManager::assertDeposited($wallet, 5000);
WalletManager::assertDeposited($wallet, 5000, ['reason' => 'top-up']); // with meta

// Withdraw
WalletManager::assertWithdrawn($wallet, 2000);
WalletManager::assertWithdrawn($wallet, 2000, ['reason' => 'purchase']);

// Transfer
WalletManager::assertTransferred($source, $target, 1500);

// Hold
WalletManager::assertHeld($wallet, 3000);
WalletManager::assertHoldConfirmed($hold);
WalletManager::assertHoldCancelled($hold);

// Balance state
WalletManager::assertBalanceIs($wallet, 13000);
WalletManager::assertAvailableBalanceIs($wallet, 10000);
WalletManager::assertHeldAmountIs($wallet, 3000);

// Nothing happened
WalletManager::assertNothingDeposited();
WalletManager::assertNothingWithdrawn();
WalletManager::assertNothingTransferred();
WalletManager::assertNoOperations();

// Count
WalletManager::assertOperationCount(3);
```

All static assertions throw `\RuntimeException` if called before `WalletManager::fake()`.

### Assertion reference table

| Method | What it checks |
|---|---|
| `assertDeposited($wallet, $amount, $meta)` | At least one deposit matching wallet, amount, and optionally meta |
| `assertWithdrawn($wallet, $amount, $meta)` | At least one withdrawal matching wallet, amount, and optionally meta |
| `assertTransferred($from, $to, $amount)` | At least one transfer matching source, target, and amount |
| `assertHeld($wallet, $amount)` | At least one hold matching wallet and amount |
| `assertHoldConfirmed($hold)` | Hold status is `completed` |
| `assertHoldCancelled($hold)` | Hold status is `cancelled` |
| `assertBalanceIs($wallet, $expected)` | Raw balance equals expected |
| `assertAvailableBalanceIs($wallet, $expected)` | Available balance equals expected |
| `assertHeldAmountIs($wallet, $expected)` | Held amount equals expected |
| `assertNothingDeposited()` | Zero deposit operations recorded |
| `assertNothingWithdrawn()` | Zero withdraw operations recorded |
| `assertNothingTransferred()` | Zero transfer operations recorded |
| `assertNoOperations()` | Zero operations of any type recorded |
| `assertOperationCount($expected)` | Total operation count equals expected |

---

## WalletAssertions Trait

Use the trait in test classes when you prefer instance-method syntax over static calls.

```php
use Wallet\Testing\Assertions\WalletAssertions;
use Wallet\Testing\FakeWalletManager;
use Wallet\WalletManager;

class PaymentServiceTest extends TestCase
{
    use WalletAssertions;

    private FakeWalletManager $fake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fake = WalletManager::fake();
    }

    protected function tearDown(): void
    {
        WalletManager::resetFake();
        parent::tearDown();
    }

    // Required by WalletAssertions trait
    protected function getFakeManager(): FakeWalletManager
    {
        return $this->fake;
    }
}
```

The trait requires one abstract method: `getFakeManager(): FakeWalletManager`. Once implemented, all 14 assertion methods become available as `$this->assertDeposited(...)`, etc.

---

## Complete Example Test Class

```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\TestCase;
use Wallet\Exceptions\InsufficientBalanceException;
use Wallet\Testing\Assertions\WalletAssertions;
use Wallet\Testing\FakeHold;
use Wallet\Testing\FakeWallet;
use Wallet\Testing\FakeWalletManager;
use Wallet\WalletManager;

class OrderCheckoutTest extends TestCase
{
    use WalletAssertions;

    private FakeWalletManager $fake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fake = WalletManager::fake();
    }

    protected function tearDown(): void
    {
        WalletManager::resetFake();
        parent::tearDown();
    }

    protected function getFakeManager(): FakeWalletManager
    {
        return $this->fake;
    }

    public function test_deposit_increases_balance(): void
    {
        $wallet = $this->fake->createWallet(['currency' => 'USD']);

        $this->fake->deposit($wallet, 10000, ['meta' => ['source' => 'stripe']]);

        $this->assertDeposited($wallet, 10000, ['source' => 'stripe']);
        $this->assertBalanceIs($wallet, 10000);
        $this->assertAvailableBalanceIs($wallet, 10000);
        $this->assertOperationCount(1);
    }

    public function test_withdraw_reduces_balance(): void
    {
        $wallet = $this->fake->createWallet(['balance' => 10000]);

        $this->fake->withdraw($wallet, 3000, ['meta' => ['order_id' => 42]]);

        $this->assertWithdrawn($wallet, 3000, ['order_id' => 42]);
        $this->assertBalanceIs($wallet, 7000);
    }

    public function test_withdraw_throws_on_insufficient_funds(): void
    {
        $wallet = $this->fake->createWallet(['balance' => 500]);

        $this->expectException(InsufficientBalanceException::class);

        $this->fake->withdraw($wallet, 1000);
    }

    public function test_transfer_moves_funds_between_wallets(): void
    {
        $buyer  = $this->fake->createWallet(['balance' => 20000]);
        $seller = $this->fake->createWallet(['balance' => 0]);

        $this->fake->transfer($buyer, $seller, 8000);

        $this->assertTransferred($buyer, $seller, 8000);
        $this->assertBalanceIs($buyer, 12000);
        $this->assertBalanceIs($seller, 8000);
    }

    public function test_hold_reserves_funds_and_confirm_deducts_balance(): void
    {
        $wallet = $this->fake->createWallet(['balance' => 15000]);

        $hold = $this->fake->hold($wallet, 5000, [
            'expires_at' => now()->addHour(),
            'meta'       => ['order_id' => 7],
        ]);

        // Funds are reserved but not yet deducted
        $this->assertHeld($wallet, 5000);
        $this->assertBalanceIs($wallet, 15000);
        $this->assertAvailableBalanceIs($wallet, 10000);
        $this->assertHeldAmountIs($wallet, 5000);

        // Confirm: releases held_amount and deducts from balance
        $hold->confirm();

        $this->assertHoldConfirmed($hold);
        $this->assertBalanceIs($wallet, 10000);
        $this->assertAvailableBalanceIs($wallet, 10000);
        $this->assertHeldAmountIs($wallet, 0);
    }

    public function test_hold_cancel_releases_reserved_funds(): void
    {
        $wallet = $this->fake->createWallet(['balance' => 15000]);

        $hold = $this->fake->hold($wallet, 5000);
        $hold->cancel();

        $this->assertHoldCancelled($hold);
        $this->assertBalanceIs($wallet, 15000);
        $this->assertAvailableBalanceIs($wallet, 15000);
        $this->assertHeldAmountIs($wallet, 0);
    }

    public function test_no_operations_on_fresh_wallet(): void
    {
        $this->fake->createWallet();

        $this->assertNoOperations();
        $this->assertNothingDeposited();
        $this->assertNothingWithdrawn();
        $this->assertNothingTransferred();
    }

    public function test_inspect_recorded_operations_directly(): void
    {
        $wallet = $this->fake->createWallet(['balance' => 5000]);
        $this->fake->deposit($wallet, 2000);
        $this->fake->withdraw($wallet, 1000);

        $operations = $this->fake->getOperations();

        $this->assertCount(2, $operations);
        $this->assertTrue($operations[0]->isDeposit());
        $this->assertTrue($operations[1]->isWithdraw());
        $this->assertSame(2000, $operations[0]->amount);
        $this->assertSame(1000, $operations[1]->amount);
    }
}
```
