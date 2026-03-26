# Walletly API Reference

Complete API reference for the Walletly Laravel wallet package. All amounts are stored and passed as integers in the smallest currency unit (e.g., cents for USD).

---

## Table of Contents

- [Wallet Facade](#wallet-facade)
- [WalletManager](#walletmanager)
- [Wallet Model](#wallet-model)
- [Operations](#operations)
  - [DepositOperation](#depositoperation)
  - [WithdrawOperation](#withdrawoperation)
  - [TransferOperation](#transferoperation)
  - [HoldOperation](#holdoperation)
- [BatchOperationBuilder](#batchoperationbuilder)
- [TransferResult](#transferresult)
- [BatchResult](#batchresult)
- [BatchOperation](#batchoperation)
- [PendingTransaction](#pendingtransaction)
- [WalletTransaction Model](#wallettransaction-model)

---

## Wallet Facade

`Wallet\Wallet` — Laravel facade backed by `WalletManager`.

| Method | Return | Description |
|--------|--------|-------------|
| `Wallet::of(Model $holder, string $name = 'default')` | `Wallet\Models\Wallet` | Get (or auto-create) a wallet for a holder |
| `Wallet::batch()` | `BatchOperationBuilder` | Start a batch operation builder |
| `Wallet::fake()` | `FakeWalletManager` | Enable fake mode for testing |
| `Wallet::resetFake()` | `void` | Disable fake mode and reset recorded operations |
| `Wallet::isFake()` | `bool` | Check whether fake mode is active |

### Testing Assertion Methods

All assertion methods require `Wallet::fake()` to have been called first. They throw a PHPUnit assertion failure when the condition is not met.

| Method | Description |
|--------|-------------|
| `Wallet::assertDeposited(FakeWallet\|WalletModel $wallet, int $amount, ?array $meta = null)` | Assert a deposit of `$amount` was recorded |
| `Wallet::assertWithdrawn(FakeWallet\|WalletModel $wallet, int $amount, ?array $meta = null)` | Assert a withdrawal of `$amount` was recorded |
| `Wallet::assertTransferred(FakeWallet\|WalletModel $from, FakeWallet\|WalletModel $to, int $amount)` | Assert a transfer of `$amount` between wallets was recorded |
| `Wallet::assertHeld(FakeWallet\|WalletModel $wallet, int $amount)` | Assert a hold of `$amount` was recorded |
| `Wallet::assertHoldConfirmed(FakeHold $hold)` | Assert a specific hold was confirmed |
| `Wallet::assertHoldCancelled(FakeHold $hold)` | Assert a specific hold was cancelled |
| `Wallet::assertBalanceIs(FakeWallet\|WalletModel $wallet, int $expected)` | Assert wallet balance equals `$expected` |
| `Wallet::assertAvailableBalanceIs(FakeWallet\|WalletModel $wallet, int $expected)` | Assert available balance (balance minus holds) equals `$expected` |
| `Wallet::assertHeldAmountIs(FakeWallet\|WalletModel $wallet, int $expected)` | Assert held amount equals `$expected` |
| `Wallet::assertNothingDeposited()` | Assert no deposits were recorded |
| `Wallet::assertNothingWithdrawn()` | Assert no withdrawals were recorded |
| `Wallet::assertNothingTransferred()` | Assert no transfers were recorded |
| `Wallet::assertNoOperations()` | Assert no wallet operations of any type were recorded |
| `Wallet::assertOperationCount(int $expected)` | Assert exactly `$expected` operations were recorded |

```php
use Wallet\Wallet;

// Basic usage
$wallet = Wallet::of($user);
$wallet = Wallet::of($user, 'savings');

// Batch
$result = Wallet::batch()
    ->deposit($wallet, 1000)
    ->withdraw($wallet2, 500)
    ->execute();

// Testing
Wallet::fake();
// ... perform operations ...
Wallet::assertDeposited($wallet, 1000);
Wallet::assertOperationCount(1);
Wallet::resetFake();
```

---

## WalletManager

`Wallet\WalletManager` — the concrete service class the facade delegates to. Bound in the container as a singleton.

### Public Methods

| Method | Return | Description |
|--------|--------|-------------|
| `of(Model $holder, string $name = 'default')` | `Wallet\Models\Wallet` | Get existing wallet or auto-create the default one |
| `createWallet(Model $holder, string $name = 'default', array $options = [])` | `Wallet\Models\Wallet` | Explicitly create a new wallet |
| `batch()` | `BatchOperationBuilder` | Create a batch operation builder |
| `getConfig(string $key, mixed $default = null)` | `mixed` | Read a value from the wallet config |

### Static Methods

| Method | Return | Description |
|--------|--------|-------------|
| `WalletManager::fake()` | `FakeWalletManager` | Enable fake mode |
| `WalletManager::resetFake()` | `void` | Reset fake mode |
| `WalletManager::isFake()` | `bool` | Check fake mode status |
| `WalletManager::getFakeManager()` | `?FakeWalletManager` | Return the current fake manager instance |

### `createWallet` Options

| Key | Type | Default | Description |
|-----|------|---------|-------------|
| `currency` | `string` | config value / `'USD'` | ISO currency code |
| `decimal_places` | `int` | config value / `2` | Decimal precision |
| `balance` | `int` | `0` | Opening balance in smallest unit |
| `meta` | `array\|null` | `null` | Arbitrary key-value metadata |

### Exceptions

| Exception | When |
|-----------|------|
| `Wallet\Exceptions\WalletNotFoundException` | `of()` called for a non-default wallet that does not exist |

```php
use Wallet\WalletManager;

$manager = app(WalletManager::class);

$wallet = $manager->createWallet($user, 'rewards', [
    'currency'       => 'USD',
    'decimal_places' => 2,
    'balance'        => 0,
]);
```

---

## Wallet Model

`Wallet\Models\Wallet` — Eloquent model. Table name is resolved from `config('wallet.tables.wallets', 'wallets')`.

### Properties

| Property | Type | Description |
|----------|------|-------------|
| `$id` | `int` | Primary key |
| `$holder_type` | `string` | Morph class of the owning model |
| `$holder_id` | `int` | Primary key of the owning model |
| `$name` | `string` | Wallet name (e.g., `'default'`, `'savings'`) |
| `$currency` | `string` | ISO currency code |
| `$decimal_places` | `int` | Number of decimal places |
| `$balance` | `int` | Current balance in smallest currency unit |
| `$held_amount` | `int` | Total amount currently on hold |
| `$meta` | `array\|null` | Arbitrary metadata |
| `$created_at` | `Carbon\|null` | Creation timestamp |
| `$updated_at` | `Carbon\|null` | Last update timestamp |

### Balance Methods

| Method | Return | Description |
|--------|--------|-------------|
| `getBalance()` | `int` | Balance in smallest currency unit |
| `getBalanceFloat()` | `string` | Balance formatted as decimal string (e.g., `"10.50"`) |
| `getHeldAmount()` | `int` | Total amount currently held |
| `getAvailableBalance()` | `int` | `balance - held_amount` |
| `getAvailableBalanceFloat()` | `string` | Available balance formatted as decimal string |
| `canWithdraw(int $amount, bool $ignoreHolds = false)` | `bool` | Whether the wallet can cover `$amount` |

### Operation Starters (Fluent API)

Each method returns a fluent operation builder. Call `->execute()` to commit.

| Method | Return | Description |
|--------|--------|-------------|
| `deposit(int $amount)` | `DepositOperation` | Begin a deposit operation |
| `withdraw(int $amount)` | `WithdrawOperation` | Begin a withdraw operation |
| `transfer(int $amount)` | `TransferOperation` | Begin a transfer operation |
| `hold(int $amount)` | `HoldOperation` | Begin a hold operation |

### Query Methods

| Method | Return | Description |
|--------|--------|-------------|
| `getTransactions(?int $limit, ?string $type, ?Carbon $from, ?Carbon $to, ?Model $reference)` | `LengthAwarePaginator<WalletTransaction>` | Paginated transactions with optional filters |
| `getPendingHolds(?Model $reference = null)` | `Collection<PendingTransaction>` | All pending holds, optionally scoped to a reference |
| `getExpiredHolds()` | `Collection<PendingTransaction>` | Pending holds whose `expires_at` is in the past |

### Relationships

| Relationship | Return | Description |
|-------------|--------|-------------|
| `holder()` | `MorphTo` | The owning Eloquent model |
| `transactions()` | `HasMany<WalletTransaction>` | All recorded transactions |

### Scopes

| Scope | Parameters | Description |
|-------|-----------|-------------|
| `scopeLocked` | — | Adds `SELECT FOR UPDATE` (use inside a transaction) |
| `scopeForHolder` | `Model $holder` | Filter wallets by holder |
| `scopeByName` | `string $name` | Filter wallets by name |
| `scopeByCurrency` | `string $currency` | Filter wallets by currency |

```php
$wallet = Wallet::of($user);

// Balance
echo $wallet->getBalance();          // 10050
echo $wallet->getBalanceFloat();     // "100.50"
echo $wallet->getAvailableBalance(); // 10050

// Fluent operations
$tx = $wallet->deposit(500)->withDescription('Top-up')->execute();
$tx = $wallet->withdraw(200)->execute();

// Queries
$page = $wallet->getTransactions(limit: 20, type: 'deposit');
$holds = $wallet->getPendingHolds();

// Scopes
$wallets = Wallet::forHolder($user)->byCurrency('USD')->get();
```

---

## Operations

All operation classes share four fluent modifier methods provided by traits:

| Trait Method | Signature | Description |
|-------------|-----------|-------------|
| `withDescription` | `withDescription(string $description): static` | Attach a human-readable description |
| `withMeta` | `withMeta(array $meta): static` | Set arbitrary metadata (`array<string, mixed>`) |
| `mergeMeta` | `mergeMeta(array $meta): static` | Merge additional keys into existing metadata |
| `withReference` | `withReference(Model $reference): static` | Link a polymorphic model reference |
| `withReferenceString` | `withReferenceString(string $ref): static` | Link a string reference |
| `performedBy` | `performedBy(Model\|int $performer): static` | Record who initiated the operation |

---

### DepositOperation

`Wallet\Operations\DepositOperation`

Adds funds to a wallet atomically. Created via `$wallet->deposit(int $amount)`.

**Constructor throws:** `InvalidAmountException` if `$amount <= 0`.

| Method | Return | Description |
|--------|--------|-------------|
| `execute()` | `WalletTransaction` | Commit the deposit inside a DB transaction |

**Throws on `execute()`:**

| Exception | Condition |
|-----------|-----------|
| `InvalidAmountException` | Amount would cause integer overflow |
| `WalletNotFoundException` | Wallet was deleted before the lock was acquired |

```php
$tx = $wallet->deposit(1000)
    ->withDescription('Customer payment')
    ->withMeta(['order_id' => 42])
    ->withReference($order)
    ->performedBy($admin)
    ->execute();

// $tx is a WalletTransaction (type=deposit, status=completed)
```

---

### WithdrawOperation

`Wallet\Operations\WithdrawOperation`

Deducts funds from a wallet atomically. Created via `$wallet->withdraw(int $amount)`.

**Constructor throws:** `InvalidAmountException` if `$amount <= 0`.

| Method | Return | Description |
|--------|--------|-------------|
| `ignoreHolds(bool $ignore = true)` | `static` | When `true`, checks raw balance instead of available balance |
| `execute()` | `WalletTransaction` | Commit the withdrawal inside a DB transaction |

**Throws on `execute()`:**

| Exception | Condition |
|-----------|-----------|
| `InsufficientBalanceException` | Available balance (or raw balance if `ignoreHolds`) is less than amount |
| `WalletNotFoundException` | Wallet was deleted before the lock was acquired |

```php
$tx = $wallet->withdraw(500)
    ->withDescription('Payout')
    ->execute();

// Force withdraw ignoring held funds
$tx = $wallet->withdraw(500)
    ->ignoreHolds()
    ->execute();
```

---

### TransferOperation

`Wallet\Operations\TransferOperation`

Moves funds between two wallets atomically. Wallets are locked in ascending ID order to prevent deadlocks. Created via `$wallet->transfer(int $amount)`.

**Constructor throws:** `InvalidAmountException` if `$amount <= 0`.

| Method | Return | Description |
|--------|--------|-------------|
| `to(Wallet $wallet)` | `static` | Set the target (destination) wallet |
| `withFee(int $fee, Wallet $feeWallet)` | `static` | Add a transfer fee credited to `$feeWallet` |
| `execute()` | `TransferResult` | Commit the transfer inside a DB transaction |

**Throws on `execute()`:**

| Exception | Condition |
|-----------|-----------|
| `TransferException` | Target wallet not specified |
| `SameWalletException` | Source and target wallets are identical |
| `CurrencyMismatchException` | Wallets have different currencies |
| `DecimalMismatchException` | Wallets have different decimal places |
| `InsufficientBalanceException` | Source available balance < amount + fee |
| `WalletNotFoundException` | Any participating wallet was deleted before the lock |
| `InvalidAmountException` | Fee is negative or amount + fee causes overflow |

```php
$result = $wallet->transfer(2000)
    ->to($recipientWallet)
    ->withDescription('Peer transfer')
    ->execute();

// With fee
$result = $wallet->transfer(2000)
    ->to($recipientWallet)
    ->withFee(50, $platformWallet)
    ->execute();
```

---

### HoldOperation

`Wallet\Operations\HoldOperation`

Reserves funds without deducting them from balance. Balance is only deducted when the hold is confirmed. Created via `$wallet->hold(int $amount)`.

**Constructor throws:** `InvalidAmountException` if `$amount <= 0`.

| Method | Return | Description |
|--------|--------|-------------|
| `expiresAt(Carbon\|DateTimeInterface $dt)` | `static` | Set an explicit expiry datetime |
| `expiresInHours(int $hours)` | `static` | Set expiry to `now() + $hours` hours |
| `expiresInMinutes(int $minutes)` | `static` | Set expiry to `now() + $minutes` minutes |
| `execute()` | `PendingTransaction` | Commit the hold inside a DB transaction |

**Throws:**

| Exception | Condition |
|-----------|-----------|
| `\InvalidArgumentException` | Expiry date is in the past or hours/minutes <= 0 |
| `InsufficientBalanceException` | Available balance < amount |
| `WalletNotFoundException` | Wallet deleted before lock |

```php
$hold = $wallet->hold(1500)
    ->expiresInHours(24)
    ->withDescription('Reservation')
    ->withReference($booking)
    ->execute();

// $hold is a PendingTransaction
$tx = $hold->confirm(); // deducts balance
$tx = $hold->cancel();  // releases the hold
```

---

## BatchOperationBuilder

`Wallet\Operations\BatchOperationBuilder`

Queues multiple operations and executes them atomically within a single database transaction. All wallets are locked in ascending ID order. Created via `Wallet::batch()` or `$manager->batch()`.

### Methods

| Method | Signature | Return | Description |
|--------|-----------|--------|-------------|
| `deposit` | `deposit(Wallet $wallet, int $amount, array $options = [])` | `static` | Queue a deposit |
| `withdraw` | `withdraw(Wallet $wallet, int $amount, array $options = [])` | `static` | Queue a withdrawal |
| `transfer` | `transfer(Wallet $source, Wallet $target, int $amount, array $options = [])` | `static` | Queue a transfer |
| `count` | `count()` | `int` | Number of queued operations |
| `execute` | `execute()` | `BatchResult` | Execute all queued operations atomically |

### Options Array Keys (for deposit / withdraw / transfer)

| Key | Type | Description |
|-----|------|-------------|
| `meta` | `array\|null` | Arbitrary metadata |
| `reference` | `Model\|null` | Polymorphic model reference |
| `reference_string` | `string\|null` | String reference |
| `description` | `string\|null` | Human-readable description |
| `performed_by` | `Model\|int\|null` | Performer (Model or integer ID) |

**Throws on `execute()`:**

| Exception | Condition |
|-----------|-----------|
| `BatchOperationException` | Batch exceeds `wallet.batch.max_operations` limit (default 100), or any operation fails |
| `InvalidAmountException` | Any queued amount <= 0 |
| `InsufficientBalanceException` | Projected balance insufficient for a withdraw or transfer |
| `SameWalletException` | Transfer source and target are the same wallet |
| `CurrencyMismatchException` | Transfer wallets have different currencies |

```php
$result = Wallet::batch()
    ->deposit($walletA, 5000, ['description' => 'Salary credit'])
    ->withdraw($walletB, 1000, ['description' => 'Fee deduction'])
    ->transfer($walletC, $walletD, 2000, ['reference' => $invoice])
    ->execute();

echo $result->count();            // 3
echo $result->getTotalDeposited(); // 5000
echo $result->successful();        // true
```

---

## TransferResult

`Wallet\Operations\TransferResult`

Value object returned by `TransferOperation::execute()`.

### Properties

| Property | Type | Description |
|----------|------|-------------|
| `$outTransaction` | `WalletTransaction` (readonly) | Debit record on the source wallet (`type = transfer_out`) |
| `$inTransaction` | `WalletTransaction` (readonly) | Credit record on the target wallet (`type = transfer_in`) |
| `$feeTransaction` | `?WalletTransaction` (readonly) | Fee deposit record, or `null` if no fee was applied |

### Methods

| Method | Return | Description |
|--------|--------|-------------|
| `hasFee()` | `bool` | Whether a fee transaction exists |
| `getAmount()` | `int` | Amount received by the target wallet |
| `getFee()` | `int` | Fee amount (0 if no fee) |
| `getTotalDeducted()` | `int` | Total deducted from source (`amount + fee`) |

```php
$result = $wallet->transfer(2000)->to($target)->withFee(50, $feeWallet)->execute();

$result->getAmount();        // 2000
$result->getFee();           // 50
$result->getTotalDeducted(); // 2050
$result->hasFee();           // true
$result->outTransaction;     // WalletTransaction (transfer_out)
$result->inTransaction;      // WalletTransaction (transfer_in)
$result->feeTransaction;     // WalletTransaction (deposit to fee wallet)
```

---

## BatchResult

`Wallet\Operations\BatchResult`

Value object returned by `BatchOperationBuilder::execute()`.

### Methods

| Method | Return | Description |
|--------|--------|-------------|
| `successful()` | `bool` | `true` if every operation succeeded |
| `failed()` | `bool` | `true` if any operation has an error |
| `count()` | `int` | Total number of operations |
| `getOperations()` | `Collection<BatchOperation>` | All queued operations with their results |
| `getSuccessfulOperations()` | `Collection<BatchOperation>` | Only operations where `succeeded() === true` |
| `getFailedOperation()` | `?BatchOperation` | First operation that failed, or `null` |
| `getTotalDeposited()` | `int` | Sum of all successful deposit amounts |
| `getTotalWithdrawn()` | `int` | Sum of all successful withdrawal amounts |
| `getTotalTransferred()` | `int` | Sum of all successful transfer amounts |

```php
$result = Wallet::batch()
    ->deposit($walletA, 1000)
    ->withdraw($walletB, 500)
    ->execute();

if ($result->successful()) {
    echo $result->getTotalDeposited();  // 1000
    echo $result->getTotalWithdrawn();  // 500
}

foreach ($result->getOperations() as $op) {
    echo $op->type . ': ' . $op->amount;
}
```

---

## BatchOperation

`Wallet\Operations\BatchOperation`

Data-transfer object representing a single entry inside a batch. Instances are created internally by `BatchOperationBuilder` and exposed through `BatchResult`.

### Properties

| Property | Type | Description |
|----------|------|-------------|
| `$type` | `string` (readonly) | `'deposit'`, `'withdraw'`, or `'transfer'` |
| `$wallet` | `Wallet` (readonly) | Source wallet |
| `$amount` | `int` (readonly) | Operation amount |
| `$targetWallet` | `?Wallet` (readonly) | Target wallet (transfers only) |
| `$meta` | `?array` (readonly) | Metadata passed in options |
| `$reference` | `?Model` (readonly) | Model reference |
| `$referenceString` | `?string` (readonly) | String reference |
| `$description` | `?string` (readonly) | Human-readable description |
| `$performedBy` | `?int` (readonly) | Performer ID |
| `$transaction` | `?WalletTransaction` | Set after successful execution |
| `$error` | `?\Throwable` | Set if the operation threw an exception |

### Methods

| Method | Return | Description |
|--------|--------|-------------|
| `succeeded()` | `bool` | `transaction !== null && error === null` |
| `failed()` | `bool` | `error !== null` |
| `isDeposit()` | `bool` | `type === 'deposit'` |
| `isWithdraw()` | `bool` | `type === 'withdraw'` |
| `isTransfer()` | `bool` | `type === 'transfer'` |

---

## PendingTransaction

`Wallet\Models\PendingTransaction` — extends `WalletTransaction` with a global scope that filters to records where `type = 'hold'` and `status = 'pending'`. Returned by `HoldOperation::execute()`.

### Methods

| Method | Signature | Return | Description |
|--------|-----------|--------|-------------|
| `confirm` | `confirm(array $options = [])` | `WalletTransaction` | Finalize the hold: releases `held_amount`, deducts `balance`, creates a `confirm` transaction |
| `cancel` | `cancel(array $options = [])` | `WalletTransaction` | Void the hold: releases `held_amount` without deducting balance, creates a `cancel` transaction |
| `isPending` | `isPending()` | `bool` | Status is `'pending'` |
| `isExpired` | `isExpired()` | `bool` | `expires_at` is not null and is in the past |
| `isConfirmed` | `isConfirmed()` | `bool` | Status is `'completed'` |
| `isCancelled` | `isCancelled()` | `bool` | Status is `'cancelled'` |
| `getRemainingTime` | `getRemainingTime()` | `?\DateInterval` | Time until expiry, or `null` if no expiry or already expired |

### Options Array for `confirm()` and `cancel()`

| Key | Type | Description |
|-----|------|-------------|
| `description` | `string` | Override description on the resulting transaction |
| `meta` | `array\|null` | Metadata for the resulting transaction |
| `performed_by` | `int\|null` | Performer ID for the resulting transaction |

**Throws on `confirm()` or `cancel()`:**

| Exception | Condition |
|-----------|-----------|
| `HoldAlreadyProcessedException` | Hold status is no longer `'pending'` (concurrent double-confirm guard) |
| `HoldExpiredException` | Hold has passed its `expires_at` (confirm only) |
| `HoldException` | Wallet `held_amount` is inconsistent (less than the hold amount) |

```php
$hold = $wallet->hold(1000)->expiresInHours(2)->execute();

if ($hold->isPending() && !$hold->isExpired()) {
    $confirmTx = $hold->confirm(['description' => 'Charge confirmed']);
}

// or
$cancelTx = $hold->cancel(['description' => 'Reservation released']);

$hold->getRemainingTime(); // DateInterval|null
```

---

## WalletTransaction Model

`Wallet\Models\WalletTransaction` — Eloquent model. Table name from `config('wallet.tables.transactions', 'wallet_transactions')`.

### Type Constants

| Constant | Value | Description |
|----------|-------|-------------|
| `TYPE_DEPOSIT` | `'deposit'` | Funds added to wallet |
| `TYPE_WITHDRAW` | `'withdraw'` | Funds removed from wallet |
| `TYPE_TRANSFER_IN` | `'transfer_in'` | Credit side of a transfer |
| `TYPE_TRANSFER_OUT` | `'transfer_out'` | Debit side of a transfer |
| `TYPE_HOLD` | `'hold'` | Funds reserved (pending) |
| `TYPE_CONFIRM` | `'confirm'` | Hold confirmed and funds deducted |
| `TYPE_CANCEL` | `'cancel'` | Hold cancelled and funds released |

### Status Constants

| Constant | Value |
|----------|-------|
| `STATUS_PENDING` | `'pending'` |
| `STATUS_COMPLETED` | `'completed'` |
| `STATUS_CANCELLED` | `'cancelled'` |

### Properties

| Property | Type | Description |
|----------|------|-------------|
| `$id` | `int` | Primary key |
| `$wallet_id` | `int` | Owning wallet |
| `$type` | `string` | One of the TYPE_ constants |
| `$status` | `string` | One of the STATUS_ constants |
| `$amount` | `int` | Amount in smallest currency unit |
| `$balance_before` | `int` | Wallet balance before this operation |
| `$balance_after` | `int` | Wallet balance after this operation |
| `$reference_type` | `string\|null` | Morph class of the reference model |
| `$reference_id` | `int\|null` | Primary key of the reference model |
| `$reference_string` | `string\|null` | Arbitrary string reference |
| `$description` | `string\|null` | Human-readable description |
| `$meta` | `array\|null` | Arbitrary metadata |
| `$related_transaction_id` | `int\|null` | Linked transaction (transfer pair, confirm/cancel source) |
| `$performed_by` | `int\|null` | ID of the performer |
| `$expires_at` | `Carbon\|null` | Expiry for hold transactions |

### Relationships

| Relationship | Return | Description |
|-------------|--------|-------------|
| `wallet()` | `BelongsTo<Wallet>` | The wallet this transaction belongs to |
| `reference()` | `MorphTo` | The polymorphic reference model |
| `relatedTransaction()` | `BelongsTo<WalletTransaction>` | Linked transaction (transfer pair or hold resolution) |

### Query Scopes

| Scope | Parameters | Description |
|-------|-----------|-------------|
| `scopeOfType` | `string $type` | Filter by transaction type |
| `scopeOfStatus` | `string $status` | Filter by status |
| `scopeForReference` | `Model $reference` | Filter by polymorphic reference |
| `scopeExpired` | — | Transactions with a past `expires_at` |
| `scopePending` | — | Transactions with `status = 'pending'` |
| `scopeCompleted` | — | Transactions with `status = 'completed'` |

```php
use Wallet\Models\WalletTransaction;

// Type-safe filtering
WalletTransaction::ofType(WalletTransaction::TYPE_DEPOSIT)->get();
WalletTransaction::ofStatus(WalletTransaction::STATUS_COMPLETED)->get();

// Reference filtering
WalletTransaction::forReference($order)->get();

// Expired holds
WalletTransaction::ofType(WalletTransaction::TYPE_HOLD)
    ->pending()
    ->expired()
    ->get();
```
