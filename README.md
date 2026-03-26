# Walletly

A flexible, feature-rich wallet library for Laravel with multi-currency support.

[![Latest Version on Packagist](https://img.shields.io/packagist/v/vanthao03596/walletly.svg?style=flat-square)](https://packagist.org/packages/vanthao03596/walletly)
[![Total Downloads](https://img.shields.io/packagist/dt/vanthao03596/walletly.svg?style=flat-square)](https://packagist.org/packages/vanthao03596/walletly)
[![License](https://img.shields.io/packagist/l/vanthao03596/walletly.svg?style=flat-square)](https://packagist.org/packages/vanthao03596/walletly)

## Features

- **Multiple Wallets** - Support multiple wallet types per user (main, bonus, credit)
- **Multi-Currency Support** - Handle different currencies with ease
- **Transaction History** - Complete audit trail of all transactions
- **Flexible Operations** - Deposit, withdraw, transfer between wallets
- **Event-Driven Architecture** - Hooks into every wallet operation
- **Balance Calculations** - Real-time balance with pending transactions support
- **Comprehensive Testing Utilities** - Fake mode, assertions, and factories

## Requirements

- PHP 8.1+
- Laravel 10.0, 11.0 or 12.0

## Installation

```bash
composer require vanthao03596/walletly
```

The package uses Laravel's auto-discovery, so the service provider and facade are registered automatically.

### Publish Configuration

```bash
php artisan vendor:publish --provider="Wallet\WalletServiceProvider" --tag="config"
```

### Database Setup

```bash
php artisan vendor:publish --provider="Wallet\WalletServiceProvider" --tag="migrations"
php artisan migrate
```

## Quick Start

### Basic Usage

```php
use Wallet\Wallet;

// Get user's wallet
$wallet = Wallet::of($user);

// Deposit funds
$transaction = $wallet->deposit(10000); // 100.00 in cents

// Withdraw funds
$transaction = $wallet->withdraw(5000); // 50.00 in cents

// Get balance (in cents)
$balance = $wallet->balance(); // 5000

// Transfer between wallets
$wallet->transfer($anotherWallet, 2500);
```

### Using HasWallet Trait

Add the `HasWallet` trait to your User model:

```php
use Wallet\Traits\HasWallet;

class User extends Model
{
    use HasWallet;
}
```

Then you can use:

```php
$user->deposit(10000);
$user->withdraw(5000);
$user->balance();
$user->transfer($anotherUser, 2500);
```

### Multiple Wallets

```php
// Work with different wallet types
$mainWallet = Wallet::of($user)->wallet('main');
$bonusWallet = Wallet::of($user)->wallet('bonus');

// Deposit to bonus wallet
$bonusWallet->deposit(5000, ['reason' => 'Welcome bonus']);

// Transfer from bonus to main
$bonusWallet->transfer($mainWallet, 2500);
```

### Transaction Metadata

```php
// Add metadata to transactions
$wallet->deposit(10000, [
    'description' => 'Order payment',
    'order_id' => 12345,
    'source' => 'stripe',
]);

// Get transactions with metadata
$transactions = $wallet->transactions()
    ->where('meta->order_id', 12345)
    ->get();
```

## Documentation

For complete documentation, see the [docs](docs/index.md) folder:

- [Installation](docs/installation.md)
- [Configuration](docs/configuration.md)
- [Basic Usage](docs/usage/basic-usage.md)
- [Multiple Wallets](docs/usage/multiple-wallets.md)
- [Transactions](docs/usage/transactions.md)
- [Events](docs/events.md)
- [Exceptions](docs/exceptions.md)
- [Testing](docs/testing.md)
- [API Reference](docs/api-reference/wallet-facade.md)
- [Architecture](docs/system-architecture.md)

## Testing

```bash
composer test
```

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
