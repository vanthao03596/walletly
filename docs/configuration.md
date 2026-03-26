# Configuration Reference

Publish the config file to customize behavior:

```bash
php artisan vendor:publish --tag=wallet-config
```

This creates `config/wallet.php` in your application.

---

## Table Names

```php
'tables' => [
    'wallets'      => 'wallets',
    'transactions' => 'wallet_transactions',
],
```

Override when your application already uses a `wallets` table or follows a custom naming convention.

```php
// config/wallet.php
'tables' => [
    'wallets'      => 'app_wallets',
    'transactions' => 'app_wallet_transactions',
],
```

Re-run migrations after changing table names. Existing data is not migrated automatically.

---

## Default Wallet Settings

```php
'default' => [
    'name'           => 'default',
    'currency'       => 'USD',
    'decimal_places' => 2,
],
```

Applied when a wallet is created without explicit options, including wallets created by `auto_create_default`.

| Key              | Type     | Default     | Description                                      |
|------------------|----------|-------------|--------------------------------------------------|
| `name`           | `string` | `'default'` | Wallet name shown in listings and relations      |
| `currency`       => `string` | `'USD'`     | ISO 4217 currency code stored on the wallet      |
| `decimal_places` | `int`    | `2`         | Precision used when formatting balance amounts   |

```php
// Three decimal places for crypto-style precision
'default' => [
    'name'           => 'main',
    'currency'       => 'EUR',
    'decimal_places' => 8,
],
```

`decimal_places` is metadata only. Balances are stored as integers (smallest unit) internally.

---

## Auto Create Default Wallet

```php
'auto_create_default' => true,
```

When `true`, calling `$user->wallet` or `$user->getWallet()` on a model that has no wallet automatically creates one using the default settings above.

```php
// true  - wallet is created on first access; no manual setup needed
// false - throws WalletNotFoundException if the wallet does not exist yet
'auto_create_default' => false,
```

Disable in applications that require an explicit wallet provisioning step (e.g., KYC verification before activation).

---

## Fee Wallet

```php
'fee_wallet_id' => env('WALLET_FEE_WALLET_ID'),
```

The ID of the wallet that receives transfer fees. Set via environment variable to keep the ID out of version control.

```dotenv
# .env
WALLET_FEE_WALLET_ID=7
```

When `null`, transfer fees are deducted from the sender but not credited anywhere. Set this to collect fees into a platform-controlled wallet.

```php
// Retrieve the fee wallet in application code
$feeWallet = Wallet::find(config('wallet.fee_wallet_id'));
```

---

## Lock Timeout

```php
'lock_timeout' => 10,
```

Maximum seconds the package waits to acquire a database-level lock before throwing a `LockTimeoutException`. Applies to all mutating operations (deposit, withdraw, transfer, hold).

```php
// Reduce for high-throughput APIs where fast-fail is preferred
'lock_timeout' => 3,

// Increase for batch jobs where waiting is acceptable
'lock_timeout' => 30,
```

---

## Deadlock Retry

```php
'deadlock' => [
    'max_retries' => 3,
    'delay_ms'    => 100, // doubles each attempt: 100 ms, 200 ms, 400 ms
],
```

When a deadlock is detected, the operation is retried automatically using exponential backoff.

| Key           | Type  | Default | Description                                         |
|---------------|-------|---------|-----------------------------------------------------|
| `max_retries` | `int` | `3`     | Maximum retry attempts before the exception bubbles |
| `delay_ms`    | `int` | `100`   | Base delay in milliseconds; doubles each retry      |

```php
// More aggressive retry for write-heavy workloads
'deadlock' => [
    'max_retries' => 5,
    'delay_ms'    => 50,
],
```

Set `max_retries` to `0` to disable automatic retry and let deadlock exceptions propagate immediately.

---

## Holds

```php
'holds' => [
    'default_expiry_hours' => null, // null = holds never expire automatically
    'cleanup_expired'      => true,
],
```

Controls behavior of pending holds (reserved funds awaiting confirmation or release).

| Key                    | Type       | Default | Description                                              |
|------------------------|------------|---------|----------------------------------------------------------|
| `default_expiry_hours` | `int\|null` | `null`  | Hours until a hold expires if no `expires_at` is set    |
| `cleanup_expired`      | `bool`     | `true`  | Whether the cleanup command releases expired holds       |

```php
// Auto-expire holds after 48 hours
'holds' => [
    'default_expiry_hours' => 48,
    'cleanup_expired'      => true,
],
```

Run the cleanup command on a schedule to release expired holds:

```php
// app/Console/Kernel.php
$schedule->command('wallet:cleanup-expired-holds')->hourly();
```

When `cleanup_expired` is `false`, the command runs but skips automatic release. Holds must be cancelled manually.

---

## Batch Operations

```php
'batch' => [
    'max_operations' => 100,
],
```

Hard upper limit on the number of individual operations allowed in a single `WalletManager::batch()` call. Prevents accidental memory exhaustion from oversized batches.

```php
// Allow larger batches for bulk import jobs
'batch' => [
    'max_operations' => 500,
],
```

Exceeding the limit throws a `BatchLimitExceededException` before any operations are executed.

---

## Events

```php
'events' => [
    'deposited'       => true,
    'withdrawn'       => true,
    'transferred'     => true,
    'hold_created'    => true,
    'hold_confirmed'  => true,
    'hold_cancelled'  => true,
    'balance_changed' => true,
],
```

Each key maps to a specific event class dispatched after the corresponding operation completes. Set a key to `false` to suppress that event entirely, which avoids listener overhead in high-throughput paths.

| Key              | Event dispatched when...                          |
|------------------|---------------------------------------------------|
| `deposited`      | Funds are added to a wallet                       |
| `withdrawn`      | Funds are removed from a wallet                   |
| `transferred`    | Funds move between two wallets                    |
| `hold_created`   | A hold is placed on funds                         |
| `hold_confirmed` | A hold is confirmed and converted to a debit      |
| `hold_cancelled` | A hold is released and funds are returned         |
| `balance_changed`| Any operation that alters the wallet balance      |

```php
// Disable noisy events in a read-heavy reporting environment
'events' => [
    'deposited'       => true,
    'withdrawn'       => true,
    'transferred'     => true,
    'hold_created'    => false,
    'hold_confirmed'  => false,
    'hold_cancelled'  => false,
    'balance_changed' => false,
],
```

`balance_changed` fires alongside `deposited`, `withdrawn`, and `transferred`. Disabling it while keeping the others only removes the redundant event; the primary events still fire.
