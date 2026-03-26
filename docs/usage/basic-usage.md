# Basic Usage

## Amounts in Cents

All amounts are stored and passed as integers in the smallest currency unit (cents for USD, pence for GBP, etc.).

```php
1000   // $10.00
500    // $5.00
99     // $0.99
```

Use `getBalanceFloat()` or `getAvailableBalanceFloat()` to get a human-readable decimal string for display.

---

## Getting a Wallet

### Via the Facade

```php
use Wallet\Wallet;

// Get (or auto-create) the default wallet for a user
$wallet = Wallet::of($user);

// Get a named wallet
$wallet = Wallet::of($user, 'savings');
```

### Via the HasWallet Trait

Add the trait to your model:

```php
use Wallet\Traits\HasWallet;

class User extends Authenticatable
{
    use HasWallet;
}
```

Then access wallets directly:

```php
// Get default wallet (auto-creates if wallet.auto_create_default = true)
$wallet = $user->getWallet();

// Get a named wallet
$wallet = $user->getWallet('savings');

// Get or create a wallet with options
$wallet = $user->getOrCreateWallet('rewards', [
    'currency'       => 'USD',
    'decimal_places' => 2,
]);

// Create a wallet explicitly
$wallet = $user->createWallet('escrow', ['currency' => 'USD']);

// Check existence
if ($user->hasWallet('savings')) {
    // ...
}

// All wallets (optionally filter by currency)
$wallets = $user->getWallets('USD');
```

---

## Deposits

```php
use Wallet\Exceptions\InvalidAmountException;

$wallet = $user->getWallet();

// Minimal deposit
$transaction = $wallet->deposit(1000)->execute(); // credit $10.00

// Full fluent chain
$transaction = $wallet->deposit(5000)
    ->withDescription('Order payment received')
    ->withReference($order)               // links to an Eloquent model
    ->withMeta(['order_id' => $order->id, 'channel' => 'web'])
    ->performedBy($admin)                 // accepts Model or int
    ->execute();

// $transaction is a WalletTransaction instance
echo $transaction->amount;         // 5000
echo $transaction->balance_after;  // new balance in cents
```

Amount must be a positive integer; otherwise `InvalidAmountException` is thrown.

---

## Withdrawals

```php
use Wallet\Exceptions\InsufficientBalanceException;

$wallet = $user->getWallet();

// Standard withdraw — respects held amounts
try {
    $transaction = $wallet->withdraw(2000)
        ->withDescription('Payout to bank')
        ->withReference($payout)
        ->withMeta(['payout_id' => $payout->id])
        ->performedBy($admin)
        ->execute();
} catch (InsufficientBalanceException $e) {
    // $e->available  — funds available at the time
    // $e->requested  — amount that was requested
    report($e);
}

// Ignore held amounts (treat full balance as available)
$transaction = $wallet->withdraw(2000)
    ->ignoreHolds()
    ->execute();
```

By default, withdrawals only draw from the available balance (`balance - held_amount`). Pass `ignoreHolds()` to bypass that check and draw from the full balance.

---

## Transfers

```php
use Wallet\Exceptions\InsufficientBalanceException;
use Wallet\Exceptions\CurrencyMismatchException;

$sourceWallet = $sender->getWallet();
$targetWallet = $recipient->getWallet();

// Basic transfer
$result = $sourceWallet->transfer(3000)
    ->to($targetWallet)
    ->execute();

// Transfer with fee collected into a platform wallet
$platformWallet = $platform->getWallet('fees');

$result = $sourceWallet->transfer(3000)
    ->to($targetWallet)
    ->withFee(100, $platformWallet)   // $1.00 fee; source is debited 3100 total
    ->withDescription('P2P transfer')
    ->withReference($order)
    ->performedBy($admin)
    ->execute();

// TransferResult
echo $result->getAmount();        // 3000 — credited to recipient
echo $result->getFee();           // 100  — credited to platform
echo $result->getTotalDeducted(); // 3100 — debited from sender

$result->outTransaction;          // WalletTransaction (transfer_out on source)
$result->inTransaction;           // WalletTransaction (transfer_in on target)
$result->feeTransaction;          // WalletTransaction|null (deposit on fee wallet)
$result->hasFee();                // bool
```

Transfers validate that both wallets share the same `currency` and `decimal_places`. A `CurrencyMismatchException` is thrown otherwise.

---

## Holds

A hold reserves funds without immediately deducting them from the balance. The available balance is reduced; the full balance is unchanged.

```php
use Wallet\Models\PendingTransaction;
use Wallet\Exceptions\HoldAlreadyProcessedException;
use Wallet\Exceptions\HoldExpiredException;

$wallet = $user->getWallet();

// Create a hold
$hold = $wallet->hold(5000)
    ->withDescription('Pre-authorization for order #123')
    ->withReference($order)
    ->withMeta(['order_id' => $order->id])
    ->expiresInHours(24)   // expires in 24 hours
    ->execute();             // returns PendingTransaction

// Other expiry options
$hold = $wallet->hold(5000)->expiresInMinutes(30)->execute();
$hold = $wallet->hold(5000)->expiresAt(now()->addDays(3))->execute();

// Inspect a hold
$hold->isPending();    // true while unreleased
$hold->isExpired();    // true if expires_at is in the past
$hold->getRemainingTime(); // DateInterval|null

// Confirm — deducts from balance and releases the held amount
try {
    $confirmTx = $hold->confirm([
        'description' => 'Order #123 fulfilled',
    ]);
} catch (HoldExpiredException $e) {
    // hold expired before confirmation
} catch (HoldAlreadyProcessedException $e) {
    // hold was already confirmed or cancelled
}

// Cancel — releases the held amount; balance is unchanged
$cancelTx = $hold->cancel([
    'description' => 'Order #123 cancelled by customer',
]);

// Query pending holds on a wallet
$holds = $wallet->getPendingHolds();
$holdsByOrder = $wallet->getPendingHolds($order); // filter by reference model

// Query expired holds not yet cleaned up
$expired = $wallet->getExpiredHolds();
```

---

## Balance Queries

```php
$wallet = $user->getWallet();

$wallet->getBalance();                // int  — total balance in cents
$wallet->getBalanceFloat();           // string — "150.00"
$wallet->getHeldAmount();             // int  — reserved by active holds
$wallet->getAvailableBalance();       // int  — balance - held_amount
$wallet->getAvailableBalanceFloat();  // string — "140.00"

// Check before withdrawing
if ($wallet->canWithdraw(2000)) {
    $wallet->withdraw(2000)->execute();
}

// Ignore holds when checking
if ($wallet->canWithdraw(2000, ignoreHolds: true)) {
    $wallet->withdraw(2000)->ignoreHolds()->execute();
}

// Totals across all wallets on the model (HasWallet trait)
$user->getTotalBalance('USD');           // int
$user->getTotalAvailableBalance('USD');  // int
```

---

## Batch Operations

Batch all operations into a single atomic transaction — all succeed or all roll back.

```php
use Wallet\Wallet;
use Wallet\Exceptions\BatchOperationException;

$platformWallet = $platform->getWallet();
$aliceWallet    = $alice->getWallet();
$bobWallet      = $bob->getWallet();

try {
    $result = Wallet::batch()
        ->deposit($aliceWallet, 10000, [
            'description' => 'Alice top-up',
            'meta'        => ['source' => 'stripe'],
        ])
        ->withdraw($bobWallet, 5000, [
            'description' => 'Bob payout',
            'reference'   => $payout,
        ])
        ->transfer($aliceWallet, $bobWallet, 3000, [
            'description' => 'Alice to Bob',
        ])
        ->execute(); // BatchResult
} catch (BatchOperationException $e) {
    // entire batch rolled back
    // $e->getMessage() describes which operation failed and why
}

// Inspect results
foreach ($result->transactions() as $tx) {
    echo $tx->type . ': ' . $tx->amount . PHP_EOL;
}
```

The batch builder validates all operations (balance checks, currency match, same-wallet guard) before executing any of them. The default limit is 100 operations per batch (configurable via `wallet.batch.max_operations`).

---

## Fluent Options Reference

All operation builders (`deposit`, `withdraw`, `transfer`, `hold`) share these chainable methods:

| Method | Accepts | Description |
|--------|---------|-------------|
| `withMeta(array $meta)` | `array<string, mixed>` | Set metadata stored on the transaction |
| `mergeMeta(array $meta)` | `array<string, mixed>` | Merge into existing metadata |
| `withReference(Model $ref)` | Eloquent model | Attach a polymorphic model reference |
| `withReferenceString(string $ref)` | string | Attach a plain string reference (e.g. external ID) |
| `withDescription(string $desc)` | string | Human-readable description |
| `performedBy(Model\|int $actor)` | Model or int | Track the acting user/admin ID |

`transfer` additionally accepts:

| Method | Accepts | Description |
|--------|---------|-------------|
| `to(Wallet $wallet)` | Wallet model | Target wallet (required) |
| `withFee(int $fee, Wallet $feeWallet)` | int, Wallet | Fee amount and collecting wallet |

`hold` additionally accepts:

| Method | Accepts | Description |
|--------|---------|-------------|
| `expiresAt(Carbon\|DateTimeInterface $dt)` | datetime | Exact expiry timestamp |
| `expiresInHours(int $hours)` | int | Expire after N hours |
| `expiresInMinutes(int $minutes)` | int | Expire after N minutes |

`withdraw` additionally accepts:

| Method | Accepts | Description |
|--------|---------|-------------|
| `ignoreHolds(bool $ignore = true)` | bool | Draw from full balance, bypassing held amounts |
