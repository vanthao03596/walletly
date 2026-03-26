# Multiple Wallets

Each holder model can own multiple named wallets. Wallets are identified by a string `name` and are scoped to their holder via a polymorphic relationship.

---

## Default Wallet

The default wallet is auto-created on first access when `wallet.auto_create_default` is `true` (default). Its name and currency are driven by config:

```php
// config/wallet.php
'default' => [
    'name'           => 'default',
    'currency'       => 'USD',
    'decimal_places' => 2,
],
'auto_create_default' => true,
```

Accessing the default wallet will create it if it does not yet exist:

```php
$wallet = $user->getWallet(); // creates 'default' wallet on first call
```

---

## Creating Named Wallets

Use `createWallet()` to explicitly create a wallet with a given name. All options are optional and fall back to config defaults.

```php
// Minimal — inherits currency and decimal_places from config
$bonus = $user->createWallet('bonus');

// With explicit options
$bonus = $user->createWallet('bonus', [
    'currency'       => 'USD',
    'decimal_places' => 2,
    'meta'           => ['label' => 'Bonus Wallet'],
]);

// EUR credit wallet
$credit = $user->createWallet('credit', [
    'currency'       => 'EUR',
    'decimal_places' => 2,
]);
```

Calling `createWallet()` always inserts a new row. To avoid duplicates on re-runs, use `getOrCreateWallet()` instead.

---

## Accessing Wallets

**`getWallet(string $name)`** — returns the wallet or throws `WalletNotFoundException`:

```php
use Wallet\Exceptions\WalletNotFoundException;

try {
    $bonus = $user->getWallet('bonus');
} catch (WalletNotFoundException $e) {
    // wallet does not exist
}

// Default wallet (auto-created if missing and auto_create_default = true)
$default = $user->getWallet();
$default = $user->getWallet('default');
```

**`getOrCreateWallet(string $name, array $options)`** — idempotent, safe for re-runs:

```php
$savings = $user->getOrCreateWallet('savings');

$savings = $user->getOrCreateWallet('savings', [
    'currency' => 'USD',
    'meta'     => ['label' => 'Savings'],
]);
```

**`WalletManager::of(Model $holder, string $name)`** — static-style access via the facade or injected manager:

```php
use Wallet\WalletManager;

$manager = app(WalletManager::class);

$bonus = $manager->of($user, 'bonus');   // throws if not found
$default = $manager->of($user);          // auto-creates default if configured
```

---

## Checking Wallet Existence

```php
if ($user->hasWallet('bonus')) {
    // wallet exists
}

if (! $user->hasWallet('credit')) {
    $user->createWallet('credit', ['currency' => 'EUR']);
}
```

---

## Listing Wallets

**All wallets:**

```php
$wallets = $user->getWallets(); // Collection<int, Wallet>

foreach ($wallets as $wallet) {
    echo $wallet->name . ': ' . $wallet->getBalanceFloat() . ' ' . $wallet->currency;
}
```

**Filter by currency:**

```php
$eurWallets = $user->getWallets('EUR');
$usdWallets = $user->getWallets('USD');
```

---

## Aggregate Balances

Balances are stored as integers (cents). Aggregate methods sum across all wallets owned by the holder.

**Total balance (all currencies combined — only meaningful when filtering by currency):**

```php
// Sum of balance column across all wallets
$total = $user->getTotalBalance();

// Sum only USD wallets
$totalUsd = $user->getTotalBalance('USD');
```

**Total available balance (balance minus held amounts):**

```php
// Available = balance - held_amount, summed across all wallets
$available = $user->getTotalAvailableBalance();

// Filter by currency
$availableUsd = $user->getTotalAvailableBalance('USD');
$availableEur = $user->getTotalAvailableBalance('EUR');
```

Always pass a currency when the holder has wallets in multiple currencies — summing across different currencies produces a meaningless result.

---

## Transfers Between Wallets

Use the `transfer()->to()` fluent API on any wallet instance. The source and destination can be wallets of different holders or the same holder.

```php
$bonus  = $user->getWallet('bonus');
$main   = $user->getWallet('default');

// Move 500 cents from bonus to main wallet
$bonus->transfer(500)->to($main)->execute();

// With metadata
$bonus->transfer(1000)
    ->to($main)
    ->withMeta(['reason' => 'monthly reward payout'])
    ->execute();
```

---

## Practical Patterns

### Main / Bonus / Credit wallet setup

Provision all wallets for a new user at registration:

```php
public function provisionWallets(User $user): void
{
    $user->getOrCreateWallet('default', ['currency' => 'USD']);
    $user->getOrCreateWallet('bonus',   ['currency' => 'USD', 'meta' => ['label' => 'Bonus']]);
    $user->getOrCreateWallet('credit',  ['currency' => 'USD', 'meta' => ['label' => 'Store Credit']]);
}
```

Apply a bonus reward and let the user move it to their main wallet:

```php
$bonus = $user->getWallet('bonus');
$main  = $user->getWallet('default');

// Credit the bonus wallet
$bonus->deposit(500)->withMeta(['reason' => 'referral bonus'])->execute();

// User redeems bonus into main balance
$bonus->transfer($bonus->getAvailableBalance())->to($main)->execute();
```

### Multi-currency wallets

```php
$usdWallet = $user->getOrCreateWallet('usd', ['currency' => 'USD']);
$eurWallet = $user->getOrCreateWallet('eur', ['currency' => 'EUR']);

// Query aggregate per currency
$totalUsd = $user->getTotalAvailableBalance('USD');
$totalEur = $user->getTotalAvailableBalance('EUR');

// List all EUR wallets
$eurWallets = $user->getWallets('EUR');
```

### Checking balance before transfer

```php
$bonus = $user->getWallet('bonus');
$main  = $user->getWallet('default');

$transferAmount = 1000;

if ($bonus->canWithdraw($transferAmount)) {
    $bonus->transfer($transferAmount)->to($main)->execute();
}
```
