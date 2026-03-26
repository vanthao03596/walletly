# Walletly Exception Reference

## Exception Hierarchy

```
\Exception
└── WalletException                        (base for all wallet errors)
    ├── InvalidAmountException
    ├── InsufficientBalanceException
    ├── WalletNotFoundException
    ├── CurrencyMismatchException
    ├── DecimalMismatchException
    ├── SameWalletException
    ├── TransferException
    ├── BatchOperationException
    └── HoldException                      (base for all hold errors)
        ├── HoldAlreadyProcessedException
        ├── HoldExpiredException
        └── HoldNotFoundException
```

---

## Exception Summary Table

| Class | When Thrown | Public Properties |
|---|---|---|
| `WalletException` | Base; catch-all for wallet errors | - |
| `InvalidAmountException` | Amount is zero, negative, or otherwise invalid | `$amount` |
| `InsufficientBalanceException` | Withdraw/transfer exceeds available balance | `$walletId`, `$requestedAmount`, `$availableBalance` |
| `WalletNotFoundException` | Wallet does not exist for the given holder | `$walletName`, `$holderType`, `$holderId` |
| `CurrencyMismatchException` | Transfer between wallets with different currencies | `$sourceCurrency`, `$targetCurrency` |
| `DecimalMismatchException` | Transfer between wallets with different decimal places | `$sourceDecimals`, `$targetDecimals` |
| `SameWalletException` | Source and target wallet are identical | `$walletId` |
| `TransferException` | General transfer failure (e.g. missing target) | `$sourceWalletId`, `$targetWalletId`, `$amount` |
| `HoldException` | Base for hold errors | `$holdId` |
| `HoldAlreadyProcessedException` | Confirm/cancel called on an already-processed hold | `$holdId`, `$currentStatus` |
| `HoldExpiredException` | Confirm called on an expired hold | `$holdId`, `$expiredAt` |
| `HoldNotFoundException` | Hold ID does not exist | `$holdId` |
| `BatchOperationException` | A batch operation fails or exceeds the max limit | `$failedIndex`, `$operationType` |

All properties are `readonly`.

---

## Exception Details

### WalletException

Base class for all exceptions in this package. Catch this to handle any wallet error.

```php
use Wallet\Exceptions\WalletException;

try {
    $user->wallet()->deposit(500);
} catch (WalletException $e) {
    // handles any wallet-related error
    Log::error('Wallet error: ' . $e->getMessage());
}
```

---

### InvalidAmountException

Thrown when an amount is zero, negative, or otherwise unacceptable for an operation.

**Properties:** `$amount` (`?int`)

**Static factories:**
- `InvalidAmountException::notPositive(int $amount, string $operation)`
- `InvalidAmountException::negative(int $amount)`

**Operations that throw it:** deposit, withdraw, transfer, hold creation.

```php
use Wallet\Exceptions\InvalidAmountException;

try {
    $user->wallet()->deposit(-100);
} catch (InvalidAmountException $e) {
    // $e->amount holds the rejected value
    return response()->json([
        'error' => 'invalid_amount',
        'amount' => $e->amount,
        'message' => $e->getMessage(),
    ], 422);
}
```

---

### InsufficientBalanceException

Thrown when a withdrawal or transfer amount exceeds the wallet's available balance.

**Properties:** `$walletId` (`?int`), `$requestedAmount` (`?int`), `$availableBalance` (`?int`)

**Static factories:**
- `InsufficientBalanceException::forWallet(int $walletId, int $requested, int $available)`

**Operations that throw it:** withdraw, transfer (source wallet), hold confirm.

```php
use Wallet\Exceptions\InsufficientBalanceException;

try {
    $user->wallet()->withdraw(10000);
} catch (InsufficientBalanceException $e) {
    return response()->json([
        'error' => 'insufficient_balance',
        'requested' => $e->requestedAmount,
        'available' => $e->availableBalance,
    ], 402);
}
```

---

### WalletNotFoundException

Thrown when a wallet is looked up by name and holder but does not exist.

**Properties:** `$walletName` (`?string`), `$holderType` (`?string`), `$holderId` (`?int`)

**Static factories:**
- `WalletNotFoundException::forHolder(string $holderType, int $holderId, string $name = 'default')`

**Operations that throw it:** any operation that resolves a wallet by name.

```php
use Wallet\Exceptions\WalletNotFoundException;

try {
    $user->getWallet('savings')->withdraw(500);
} catch (WalletNotFoundException $e) {
    return response()->json([
        'error' => 'wallet_not_found',
        'wallet' => $e->walletName,
    ], 404);
}
```

---

### CurrencyMismatchException

Thrown when a transfer is attempted between two wallets that have different currency codes.

**Properties:** `$sourceCurrency` (`?string`), `$targetCurrency` (`?string`)

**Operations that throw it:** transfer.

```php
use Wallet\Exceptions\CurrencyMismatchException;

try {
    $user->wallet('usd')->transfer($user->wallet('eur'), 1000);
} catch (CurrencyMismatchException $e) {
    return response()->json([
        'error' => 'currency_mismatch',
        'from' => $e->sourceCurrency,
        'to' => $e->targetCurrency,
    ], 422);
}
```

---

### DecimalMismatchException

Thrown when a transfer is attempted between two wallets that have different decimal place configurations.

**Properties:** `$sourceDecimals` (`?int`), `$targetDecimals` (`?int`)

**Operations that throw it:** transfer.

```php
use Wallet\Exceptions\DecimalMismatchException;

try {
    $user->wallet('main')->transfer($user->wallet('crypto'), 1000);
} catch (DecimalMismatchException $e) {
    return response()->json([
        'error' => 'decimal_mismatch',
        'source_decimals' => $e->sourceDecimals,
        'target_decimals' => $e->targetDecimals,
    ], 422);
}
```

---

### SameWalletException

Thrown when the source and target of a transfer resolve to the same wallet.

**Properties:** `$walletId` (`?int`)

**Operations that throw it:** transfer.

```php
use Wallet\Exceptions\SameWalletException;

try {
    $wallet->transfer($wallet, 500);
} catch (SameWalletException $e) {
    return response()->json(['error' => 'same_wallet'], 422);
}
```

---

### TransferException

Thrown when a transfer fails for a general reason, such as a missing target wallet specification.

**Properties:** `$sourceWalletId` (`?int`), `$targetWalletId` (`?int`), `$amount` (`?int`)

**Static factories:**
- `TransferException::missingTarget()`

**Operations that throw it:** transfer.

```php
use Wallet\Exceptions\TransferException;

try {
    $user->wallet()->transfer(null, 500);
} catch (TransferException $e) {
    Log::error('Transfer failed', [
        'source' => $e->sourceWalletId,
        'target' => $e->targetWalletId,
        'amount' => $e->amount,
    ]);
}
```

---

### HoldException

Base class for all hold-related errors. Catch this to handle any hold error without matching specific subtypes.

**Properties:** `$holdId` (`?int`)

```php
use Wallet\Exceptions\HoldException;

try {
    $hold->confirm();
} catch (HoldException $e) {
    Log::warning("Hold {$e->holdId} error: {$e->getMessage()}");
}
```

---

### HoldAlreadyProcessedException

Thrown when `confirm()` or `cancel()` is called on a hold that has already been confirmed or cancelled.

**Properties:** `$holdId` (`?int`), `$currentStatus` (`?string`)

**Operations that throw it:** hold confirm, hold cancel.

```php
use Wallet\Exceptions\HoldAlreadyProcessedException;

try {
    $hold->confirm();
} catch (HoldAlreadyProcessedException $e) {
    return response()->json([
        'error' => 'hold_already_processed',
        'status' => $e->currentStatus,
    ], 409);
}
```

---

### HoldExpiredException

Thrown when `confirm()` is called on a hold whose expiry time has passed.

**Properties:** `$holdId` (`?int`), `$expiredAt` (`?DateTimeInterface`)

**Operations that throw it:** hold confirm.

```php
use Wallet\Exceptions\HoldExpiredException;

try {
    $hold->confirm();
} catch (HoldExpiredException $e) {
    return response()->json([
        'error' => 'hold_expired',
        'expired_at' => $e->expiredAt?->toIso8601String(),
    ], 410);
}
```

---

### HoldNotFoundException

Thrown when a hold is looked up by ID but does not exist.

**Properties:** `$holdId` (`?int`)

**Operations that throw it:** any hold resolution by ID.

```php
use Wallet\Exceptions\HoldNotFoundException;

try {
    $hold = $wallet->findHold(999);
} catch (HoldNotFoundException $e) {
    return response()->json(['error' => 'hold_not_found', 'id' => $e->holdId], 404);
}
```

---

### BatchOperationException

Thrown when a batch operation fails at a specific index or when the operation count exceeds the configured maximum.

**Properties:** `$failedIndex` (`?int`), `$operationType` (`?string`)

**Static factories:**
- `BatchOperationException::atIndex(int $index, string $type, Throwable $cause)` — wraps the underlying cause as `$previous`
- `BatchOperationException::tooManyOperations(int $count, int $max)`

**Operations that throw it:** batch deposit, batch withdraw, batch transfer.

```php
use Wallet\Exceptions\BatchOperationException;

try {
    $wallet->batchDeposit($operations);
} catch (BatchOperationException $e) {
    Log::error('Batch failed', [
        'index' => $e->failedIndex,
        'type'  => $e->operationType,
        'cause' => $e->getPrevious()?->getMessage(),
    ]);
    return response()->json(['error' => 'batch_failed', 'at' => $e->failedIndex], 422);
}
```

---

## Best Practices

**Catch specific before general.** Order catch blocks from most-specific to least-specific so context-rich properties are accessible.

```php
use Wallet\Exceptions\{
    InsufficientBalanceException,
    InvalidAmountException,
    WalletNotFoundException,
    WalletException,
};

try {
    $user->wallet()->withdraw($amount);
} catch (InsufficientBalanceException $e) {
    // use $e->availableBalance, $e->requestedAmount
} catch (InvalidAmountException $e) {
    // use $e->amount
} catch (WalletNotFoundException $e) {
    // use $e->walletName
} catch (WalletException $e) {
    // fallback for all other wallet errors
}
```

**Wrap in database transactions.** Wallet operations should always run inside a transaction so partial failures are rolled back.

```php
DB::transaction(function () use ($user, $amount) {
    $user->wallet()->withdraw($amount);
    Order::create([...]);
});
```

**Log context properties.** All exceptions expose typed readonly properties — log them rather than only the message string.

**Distinguish user errors from system errors.** `InvalidAmountException`, `InsufficientBalanceException`, and `WalletNotFoundException` are client errors (4xx). `TransferException` and `BatchOperationException` wrapping a system failure should be treated as 5xx.

---

## Global Exception Handler

Register in `bootstrap/app.php` (Laravel 11+) or `App\Exceptions\Handler` (Laravel 10):

```php
// bootstrap/app.php  (Laravel 11)
use Wallet\Exceptions\{
    InsufficientBalanceException,
    InvalidAmountException,
    WalletNotFoundException,
    HoldNotFoundException,
    HoldAlreadyProcessedException,
    HoldExpiredException,
    BatchOperationException,
    WalletException,
};

->withExceptions(function (Exceptions $exceptions) {
    $exceptions->render(function (InsufficientBalanceException $e) {
        return response()->json([
            'error'     => 'insufficient_balance',
            'requested' => $e->requestedAmount,
            'available' => $e->availableBalance,
        ], 402);
    });

    $exceptions->render(function (InvalidAmountException $e) {
        return response()->json([
            'error'  => 'invalid_amount',
            'amount' => $e->amount,
        ], 422);
    });

    $exceptions->render(function (WalletNotFoundException $e) {
        return response()->json([
            'error'  => 'wallet_not_found',
            'wallet' => $e->walletName,
        ], 404);
    });

    $exceptions->render(function (HoldNotFoundException $e) {
        return response()->json(['error' => 'hold_not_found', 'id' => $e->holdId], 404);
    });

    $exceptions->render(function (HoldAlreadyProcessedException $e) {
        return response()->json([
            'error'  => 'hold_already_processed',
            'status' => $e->currentStatus,
        ], 409);
    });

    $exceptions->render(function (HoldExpiredException $e) {
        return response()->json([
            'error'      => 'hold_expired',
            'expired_at' => $e->expiredAt?->format(\DateTimeInterface::ATOM),
        ], 410);
    });

    $exceptions->render(function (BatchOperationException $e) {
        return response()->json([
            'error' => 'batch_failed',
            'at'    => $e->failedIndex,
            'type'  => $e->operationType,
        ], 422);
    });

    // Catch-all for any remaining wallet error
    $exceptions->render(function (WalletException $e) {
        return response()->json(['error' => 'wallet_error', 'message' => $e->getMessage()], 400);
    });
})
```
