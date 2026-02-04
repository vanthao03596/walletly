# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.2.0] - 2026-01-17

### Added

- **Feature**: Transaction validation system - transactions can validate themselves against wallet state
  - `Transaction::isValid(?WalletInstance $wallet)` method to check if transaction is still valid
  - `Transaction::getValidationError()` method to get validation error message (for logging/debugging)
  - Withdrawal validates sufficient balance
  - Invalid transactions are automatically rejected
  - New `WalletTransactionInvalidated` event dispatched when a transaction is rejected
  - New config option `wallet.transactions.auto_reject_invalid` (default: `true`)

### Changed

- `Transaction` interface now requires `isValid()` and `getValidationError()` methods
- Custom transactions extending `BaseTransaction` will work without changes
- Custom transactions implementing `Transaction` directly must add these two methods

## [1.1.2] - 2026-01-17

### Fixed

- **PHPStan**: Resolve PHPStan errors and simplify publish tags

## [1.1.1] - 2026-01-16

### Changed

- **Refactor**: Simplify `StorageDriver` binding to use config-based resolution with container
- **Refactor**: Remove unnecessary null check in `WalletManager` auto-associate logic
- **Refactor**: Simplify `toJson()` method in `TransactionCollection`
- **Refactor**: Use `in_array()` for transaction filtering in `WalletInstance`

### Fixed

- **Deps**: Update PHPUnit version constraint to `^10.1|^11.0` for `<source>` element support
- **Deps**: Update Laravel Pint version constraint to `^1.18` to support PHP 8.1

### Added

- **Tooling**: Add Laravel Pint for code formatting

## [1.1.0] - 2026-01-16

### Changed

- **Breaking**: Driver configuration now requires `class` key in `config/wallet.php`
- **Architecture**: Driver resolution now uses Laravel container (`app()`) instead of hardcoded match statement
- **Refactor**: `handleLogin()` now uses `resolveDriver()` instead of direct instantiation

### Added

- **Feature**: Custom storage drivers can now be registered via config without extending the package

### Upgrade Notes

If you have published the wallet config, add the `class` key to each driver:

```php
'drivers' => [
    'database' => [
        'class' => \Wallet\Drivers\DatabaseDriver::class,
        'table' => 'wallets',
    ],
    // ... other drivers
],
```

## [1.0.1] - 2026-01-15

### Changed

- **Performance**: Add batch transaction loading to eliminate N+1 queries
- **Refactor**: Use `findMany()` instead of `whereIn('id')` for flexible primary key support

## [1.0.0] - 2026-01-15

### Added

- Initial stable release
- **Wallet Management**
  - Create, update, delete wallets
  - Multiple wallet types per user (main, bonus, credit)
  - Multi-currency support
  - Balance calculations

- **Transactions**
  - Deposit funds
  - Withdraw funds
  - Transfer between wallets
  - Transaction history with metadata
  - Transaction status (pending, completed, failed)

- **Storage Drivers**
  - Database driver (default)
  - Custom driver support

- **User Association**
  - HasWallet trait for models
  - Automatic wallet creation
  - Multiple wallets per user

- **Events**
  - Transaction events (before/after deposit, withdraw, transfer)
  - Wallet events (created, updated, deleted)
  - Configurable event dispatching

- **Testing Utilities**
  - Fake mode for testing
  - WalletAssertions trait
  - WalletFactory for test data
  - Preset configurations

- **Developer Experience**
  - Facade support (`Wallet::`)
  - Helper functions (`wallet()`, `cents_to_dollars()`, etc.)
  - Comprehensive exception handling

### Security

- All amounts stored in cents to prevent floating-point issues
- Transaction audit trail
- Balance validation on withdrawals

## [0.x.x] - Development

### Added

- Initial development and architecture design
- Core wallet functionality
- Storage driver abstraction
- Transaction system foundation

---

## Upgrade Guide

See [docs/upgrade-guide.md](docs/upgrade-guide.md) for detailed upgrade instructions.

## Links

- [Documentation](docs/index.md)
- [GitHub Repository](https://github.com/vanthao03596/walletly)
- [Packagist](https://packagist.org/packages/vanthao03596/walletly)
