# Contributing

Thank you for considering contributing to Walletly! This document provides guidelines and information for contributors.

## Development Setup

### Prerequisites

- PHP 8.1 or higher
- Composer
- Git

### Clone and Install

```bash
git clone https://github.com/vanthao03596/walletly.git
cd walletly
composer install
```

### Running Tests

```bash
# Run all tests
composer test

# Run with coverage
composer test-coverage

# Run specific test file
vendor/bin/phpunit tests/Unit/TransactionTest.php

# Run specific test method
vendor/bin/phpunit --filter=test_can_deposit
```

### Static Analysis

```bash
# Run PHPStan
composer analyse

# Generate baseline (for existing errors)
composer baseline
```

## Code Style

### PHP Standards

- Follow PSR-12 coding standard
- Use strict types: `declare(strict_types=1);`
- Type all parameters and return values
- Use PHP 8.1+ features where appropriate

### Naming Conventions

| Type | Convention | Example |
|------|------------|---------|
| Classes | PascalCase | `WalletManager` |
| Methods | camelCase | `getInstance()` |
| Properties | camelCase | `$transactionRepository` |
| Constants | SCREAMING_SNAKE | `MAX_AMOUNT` |
| Config keys | snake_case | `default_wallet` |

### Documentation

- Add PHPDoc blocks to public methods
- Include `@param`, `@return`, `@throws` tags
- Keep descriptions concise

```php
/**
 * Deposit funds into the wallet.
 *
 * @param int $amount Amount in cents (must be > 0)
 * @param array<string, mixed> $meta Transaction metadata
 * @return Transaction The created transaction
 *
 * @throws InvalidAmountException If amount <= 0
 * @throws WalletException If deposit fails
 */
public function deposit(
    int $amount,
    array $meta = []
): Transaction {
    // ...
}
```

## Pull Request Process

### 1. Fork and Branch

```bash
# Fork the repository on GitHub, then:
git clone https://github.com/YOUR_USERNAME/walletly.git
cd walletly
git checkout -b feature/your-feature-name
```

### 2. Make Changes

- Write clean, tested code
- Follow existing patterns in the codebase
- Add tests for new functionality
- Update documentation if needed

### 3. Test Your Changes

```bash
# Run tests
composer test

# Run static analysis
composer analyse

# Ensure all pass before submitting
```

### 4. Commit Guidelines

Use conventional commit messages:

```
type(scope): description

[optional body]

[optional footer]
```

Types:
- `feat`: New feature
- `fix`: Bug fix
- `docs`: Documentation only
- `style`: Code style (formatting, no logic change)
- `refactor`: Code change that neither fixes nor adds
- `test`: Adding or updating tests
- `chore`: Maintenance tasks

Examples:
```
feat(transactions): add transfer between wallets
fix(balance): handle negative balance edge case
docs(readme): update installation instructions
test(wallet): add tests for deposit operations
```

### 5. Submit Pull Request

- Push your branch to your fork
- Open a PR against `main` branch
- Fill out the PR template
- Link any related issues

### 6. Review Process

- Maintainers will review your PR
- Address any feedback
- Once approved, your PR will be merged

## Writing Tests

### Test Organization

```
tests/
├── Unit/                   # Unit tests (isolated)
│   ├── TransactionTest.php
│   ├── WalletInstanceTest.php
│   └── Drivers/
│       └── DatabaseDriverTest.php
├── Feature/                # Feature tests (integration)
│   ├── WalletOperationsTest.php
│   └── TransferTest.php
└── TestCase.php           # Base test class
```

### Test Structure

```php
<?php

declare(strict_types=1);

namespace Wallet\Tests\Unit;

use Wallet\Wallet;
use Wallet\Tests\TestCase;

class TransactionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Wallet::fake();
    }

    public function test_can_deposit(): void
    {
        $wallet = Wallet::of($this->user);

        $transaction = $wallet->deposit(10000);

        $this->assertEquals(10000, $transaction->amount);
        $this->assertEquals(10000, $wallet->balance());
    }

    public function test_throws_on_invalid_amount(): void
    {
        $this->expectException(InvalidAmountException::class);

        Wallet::of($this->user)->deposit(0);
    }
}
```

### Test Naming

- Use `test_` prefix or `@test` annotation
- Describe the behavior being tested
- Use snake_case for readability

```php
// Good
public function test_can_transfer_between_wallets(): void
public function test_throws_when_insufficient_balance(): void

// Avoid
public function testTransfer(): void
public function test1(): void
```

## Reporting Issues

### Bug Reports

Include:
1. Walletly version
2. Laravel version
3. PHP version
4. Steps to reproduce
5. Expected behavior
6. Actual behavior
7. Stack trace (if applicable)

### Feature Requests

Include:
1. Clear description of the feature
2. Use case / problem it solves
3. Proposed implementation (optional)
4. Willingness to contribute

## Architecture Guidelines

### Adding New Features

1. **Discuss First** - Open an issue to discuss major changes
2. **Follow Patterns** - Look at existing code for patterns
3. **Interface First** - Define contracts before implementation
4. **Test Coverage** - Aim for high test coverage

### Adding Storage Drivers

1. Implement `StorageDriver` interface
2. Add configuration in `config/wallet.php`
3. Register in `WalletServiceProvider`
4. Add tests
5. Document in `extending/custom-storage-driver.md`

### Adding Transaction Types

1. Extend `BaseTransaction` or implement `Transaction`
2. Implement `toArray()` and `fromArray()`
3. Add tests
4. Document in `api-reference/transaction.md`

## Documentation

### Updating Docs

- Documentation lives in `docs/`
- Use Markdown format
- Include code examples
- Keep examples runnable

### Adding New Pages

1. Create the `.md` file in appropriate directory
2. Add link to `docs/index.md`
3. Cross-link from related pages

## Release Process

Maintainers follow semantic versioning:

- **Major** (1.0.0): Breaking changes
- **Minor** (1.1.0): New features, backwards compatible
- **Patch** (1.1.1): Bug fixes, backwards compatible

## Code of Conduct

- Be respectful and inclusive
- Focus on constructive feedback
- Help others learn and grow
- Report unacceptable behavior to maintainers

## Questions?

- Open a [GitHub Discussion](https://github.com/vanthao03596/walletly/discussions)
- Check existing issues and PRs
- Read the documentation first

Thank you for contributing!
