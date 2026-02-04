# Walletly Documentation

Welcome to the Walletly documentation. This guide will help you get started with the wallet library and explore its features.

## Getting Started

- [Installation](installation.md) - Install and configure the package
- [Configuration](configuration.md) - All configuration options explained

## Usage Guides

- [Basic Usage](usage/basic-usage.md) - Deposit, withdraw, transfer and get balance
- [Multiple Wallets](usage/multiple-wallets.md) - Main, bonus, credit wallets
- [Transactions](usage/transactions.md) - Transaction history and metadata
- [User Association](usage/user-association.md) - Using HasWallet trait

## API Reference

- [Wallet Facade](api-reference/wallet-facade.md) - Static methods reference
- [WalletManager](api-reference/wallet-manager.md) - Manager class API
- [WalletInstance](api-reference/wallet-instance.md) - Instance operations API
- [Transaction](api-reference/transaction.md) - Transaction class API
- [Helpers](api-reference/helpers.md) - Helper functions

## Extending

- [Custom Storage Driver](extending/custom-storage-driver.md) - Create your own storage driver
- [Custom Transaction Types](extending/custom-transaction-types.md) - Create custom transaction types

## Architecture

- [Overview](architecture/overview.md) - Architecture diagrams and flow
- Architecture Decision Records:
  - [ADR-001: Amount in Cents](architecture/adr/001-amount-in-cents.md)
  - [ADR-002: Transaction Audit Trail](architecture/adr/002-transaction-audit-trail.md)
  - [ADR-003: Multiple Wallets](architecture/adr/003-multiple-wallets.md)
  - [ADR-004: Balance Calculation](architecture/adr/004-balance-calculation.md)

## Reference

- [Events](events.md) - All wallet events
- [Exceptions](exceptions.md) - Exception handling
- [Testing](testing.md) - Testing utilities and assertions

## Meta

- [Upgrade Guide](upgrade-guide.md) - Migration between versions
- [Contributing](contributing.md) - How to contribute

## Quick Links

| Task | Link |
|------|------|
| Deposit funds | [Basic Usage](usage/basic-usage.md#deposit) |
| Withdraw funds | [Basic Usage](usage/basic-usage.md#withdraw) |
| Transfer between wallets | [Basic Usage](usage/basic-usage.md#transfer) |
| Use multiple wallets | [Multiple Wallets](usage/multiple-wallets.md) |
| Write tests | [Testing](testing.md) |
| Create custom driver | [Custom Storage Driver](extending/custom-storage-driver.md) |
