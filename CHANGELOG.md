# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.0.0] - 2026-03-26

### Added

- **Wallet Management**
  - Multiple wallet types per user (main, bonus, credit)
  - Multi-currency support with configurable decimal places
  - Auto-create default wallet on first access
  - Polymorphic holder support via `HasWallet` trait
  - Aggregate balance queries across wallets

- **Operations** (fluent builder API)
  - Deposit with metadata, references, and description
  - Withdraw with insufficient balance protection and `ignoreHolds()` option
  - Transfer between wallets with fee support and currency/decimal validation
  - Hold (pending transactions) with expiry (datetime, hours, minutes)
  - Batch operations for atomic multi-operation execution

- **Transaction Ledger**
  - Immutable transaction records with balance snapshots (before/after)
  - Transaction types: deposit, withdraw, transfer_in, transfer_out, hold, confirm, cancel
  - Transaction statuses: pending, completed, cancelled
  - Polymorphic reference linking and string references
  - Metadata and description support
  - Performed-by tracking

- **Holds System**
  - Create holds to reserve funds
  - Confirm holds to deduct balance
  - Cancel holds to release funds
  - Configurable expiry with automatic cleanup command
  - `PendingTransaction` model with status checks and remaining time

- **Events** (10 events, individually toggleable via config)
  - WalletCreated, Deposited, Withdrawn, BalanceChanged
  - TransferInitiated, TransferCompleted
  - HoldCreated, HoldConfirmed, HoldCancelled, HoldExpired

- **Exception Handling** (13 exception classes)
  - InvalidAmountException, InsufficientBalanceException
  - CurrencyMismatchException, DecimalMismatchException, SameWalletException
  - TransferException, HoldException, HoldAlreadyProcessedException, HoldExpiredException
  - WalletNotFoundException, HoldNotFoundException, BatchOperationException

- **Concurrency Safety**
  - SELECT FOR UPDATE locking on wallet operations
  - Ordered locking in transfers to prevent deadlocks
  - DeadlockRetryHandler with configurable exponential backoff

- **Testing Utilities**
  - `Wallet::fake()` for in-memory test mode
  - FakeWallet, FakeWalletManager, FakeHold, RecordedOperation
  - 14 assertion methods (assertDeposited, assertWithdrawn, assertTransferred, etc.)
  - WalletAssertions trait for test classes

- **Console Command**
  - `wallet:cleanup-holds` with --dry-run and --limit options

- **Documentation**
  - Installation, configuration, and usage guides
  - Events, exceptions, and testing documentation
  - Full API reference

- **Developer Experience**
  - Facade support (`Wallet::`)
  - Helper functions (`wallet()`)
  - Laravel 10, 11, and 12 support
  - PHP 8.1+ support

### Security

- All amounts stored in cents (minor units) to prevent floating-point issues
- Complete transaction audit trail with balance snapshots
- Balance validation on withdrawals with hold awareness
- Database-level locking for atomic operations

---

## Links

- [Documentation](docs/index.md)
- [GitHub Repository](https://github.com/vanthao03596/walletly)
- [Packagist](https://packagist.org/packages/vanthao03596/walletly)
