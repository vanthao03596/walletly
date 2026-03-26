# Installation

## Requirements

- PHP 8.1 or higher
- Laravel 10, 11, or 12

## Install via Composer

```bash
composer require vanthao03596/walletly
```

## Service Provider & Facade

Laravel's package auto-discovery registers the service provider and facade automatically. No manual registration is needed.

| Auto-registered         | Value                         |
|-------------------------|-------------------------------|
| Service Provider        | `Wallet\WalletServiceProvider` |
| Facade alias            | `Wallet`                      |

## Publish Configuration

```bash
php artisan vendor:publish --provider="Wallet\WalletServiceProvider" --tag="wallet-config"
```

This copies `config/wallet.php` into your application. Edit it to set default currency, decimal places, and other options.

## Publish Migrations

```bash
php artisan vendor:publish --provider="Wallet\WalletServiceProvider" --tag="wallet-migrations"
```

This publishes two migrations into `database/migrations/`:

- `wallets` — polymorphic wallet records (holder, name, currency, balance, held amount)
- `wallet_transactions` — transaction ledger (type, status, amount, balance snapshot, references, expiry)

> **Note:** On Laravel 11+, published migrations are registered via `publishesMigrations()` and run automatically with `migrate`. On Laravel 10 they are copied as timestamped files.

## Run Migrations

```bash
php artisan migrate
```

## Add HasWallet Trait to Your Model

Add the `HasWallet` trait to any Eloquent model that should hold wallets (typically `User`):

```php
<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Wallet\Traits\HasWallet;

class User extends Authenticatable
{
    use HasWallet;

    // ...
}
```

A user can then have multiple named wallets. The `default` wallet is created automatically on first access.

## What's Next

- [Basic Usage](usage/basic-usage.md) — deposits, withdrawals, transfers, and holds
- [Configuration](configuration.md) — currencies, decimal precision, and transaction settings
