# Transactions

## Transaction Model

`WalletTransaction` records every wallet operation. All amounts are stored as integers (cents/smallest currency unit).

### Fields

| Field | Type | Description |
|---|---|---|
| `id` | int | Primary key |
| `wallet_id` | int | Owning wallet |
| `type` | string | Operation type (see constants) |
| `status` | string | Current status (see constants) |
| `amount` | int | Amount in cents |
| `balance_before` | int | Balance before this transaction |
| `balance_after` | int | Balance after this transaction |
| `reference_type` | string\|null | Polymorphic model class |
| `reference_id` | int\|null | Polymorphic model ID |
| `reference_string` | string\|null | Arbitrary reference string |
| `description` | string\|null | Human-readable description |
| `meta` | array\|null | Arbitrary JSON metadata |
| `related_transaction_id` | int\|null | Linked transaction (transfer pair, confirm/cancel) |
| `performed_by` | int\|null | User ID who performed the action |
| `expires_at` | Carbon\|null | Expiry time for holds |

### Type Constants

```php
use Wallet\Models\WalletTransaction;

WalletTransaction::TYPE_DEPOSIT;      // 'deposit'
WalletTransaction::TYPE_WITHDRAW;     // 'withdraw'
WalletTransaction::TYPE_TRANSFER_IN;  // 'transfer_in'
WalletTransaction::TYPE_TRANSFER_OUT; // 'transfer_out'
WalletTransaction::TYPE_HOLD;         // 'hold'    - funds reserved
WalletTransaction::TYPE_CONFIRM;      // 'confirm' - hold confirmed, balance deducted
WalletTransaction::TYPE_CANCEL;       // 'cancel'  - hold released
```

### Status Constants

```php
WalletTransaction::STATUS_PENDING;    // 'pending'
WalletTransaction::STATUS_COMPLETED;  // 'completed'
WalletTransaction::STATUS_CANCELLED;  // 'cancelled'
```

---

## Querying Transactions

### getTransactions()

Returns a paginated list of transactions for a wallet. All parameters are optional.

```php
$transactions = $wallet->getTransactions(
    limit: 25,                             // items per page, default 15
    type: WalletTransaction::TYPE_DEPOSIT, // filter by type
    from: Carbon::parse('2024-01-01'),     // filter from date
    to: Carbon::parse('2024-12-31'),       // filter to date
    reference: $order,                     // filter by Eloquent model
);

// $transactions is a LengthAwarePaginator
foreach ($transactions as $tx) {
    echo "{$tx->type}: {$tx->amount} ({$tx->status})";
}
```

### Query Scopes

Use scopes directly on the relationship for custom queries:

```php
use Wallet\Models\WalletTransaction;

// Filter by type
$wallet->transactions()->ofType(WalletTransaction::TYPE_WITHDRAW)->get();

// Filter by status
$wallet->transactions()->ofStatus(WalletTransaction::STATUS_COMPLETED)->get();

// Filter by reference model
$wallet->transactions()->forReference($order)->get();

// Get expired hold transactions
$wallet->transactions()->expired()->get();

// Pending only
$wallet->transactions()->pending()->get();

// Completed only
$wallet->transactions()->completed()->get();
```

---

## Transaction Metadata

```php
$tx = $wallet->transactions()->latest()->first();

// Arbitrary metadata stored as array
$meta = $tx->meta;                 // array|null

// Polymorphic reference model
$order = $tx->reference;          // Eloquent model|null

// Plain string reference
$ref = $tx->reference_string;     // string|null

// Description
$desc = $tx->description;         // string|null

// Actor
$actorId = $tx->performed_by;     // int|null
```

---

## Related Transactions

Transfers create a linked pair (`transfer_out` / `transfer_in`). Confirm and cancel transactions link back to their originating hold. Both link via `related_transaction_id`.

```php
$tx = $wallet->transactions()
    ->ofType(WalletTransaction::TYPE_TRANSFER_OUT)
    ->with('relatedTransaction')
    ->first();

// The matching transfer_in on the recipient wallet
$paired = $tx->relatedTransaction;

// For a confirm or cancel, this points to the original hold
$confirmTx = $wallet->transactions()
    ->ofType(WalletTransaction::TYPE_CONFIRM)
    ->with('relatedTransaction')
    ->first();

$originalHold = $confirmTx->relatedTransaction;
```

---

## Pending Transactions (Holds)

`PendingTransaction` is a scoped subclass of `WalletTransaction` with a global scope that automatically filters to `type = hold` and `status = pending`. It adds lifecycle methods to confirm or cancel the hold.

### Check Hold State

```php
$hold = $wallet->getPendingHolds()->first();

$hold->isPending();   // true while status = pending
$hold->isExpired();   // true if expires_at is in the past
$hold->isConfirmed(); // true if status = completed
$hold->isCancelled(); // true if status = cancelled

// Time remaining until expiry, null if no expiry or already expired
$interval = $hold->getRemainingTime(); // \DateInterval|null
```

### Confirm a Hold

Confirming deducts the held amount from the wallet balance. Returns the `confirm` transaction.

```php
$confirmTx = $hold->confirm([
    'description' => 'Payment confirmed',
    'meta'        => ['invoice_id' => 42],
    'performed_by' => $user->id,
]);
// $confirmTx->type === WalletTransaction::TYPE_CONFIRM
```

### Cancel a Hold

Cancelling releases the held funds back to available balance. Balance does not change. Returns the `cancel` transaction.

```php
$cancelTx = $hold->cancel([
    'description' => 'Order cancelled',
    'meta'        => ['reason' => 'out_of_stock'],
    'performed_by' => $user->id,
]);
// $cancelTx->type === WalletTransaction::TYPE_CANCEL
```

Attempting to confirm or cancel an already-processed hold throws `HoldAlreadyProcessedException`. Confirming an expired hold throws `HoldExpiredException`.

---

## Hold Lifecycle

```
hold() ──> PendingTransaction (status=pending)
              |
    ┌─────────┴──────────┐
    |                    |
confirm()            cancel() / expires_at passed
    |                    |
TYPE_CONFIRM         TYPE_CANCEL
status=completed     status=completed
(balance reduced)    (balance unchanged, held released)
```

---

## Querying Holds

### getPendingHolds()

Returns all active (non-expired, non-processed) holds. Optionally filter by a reference model.

```php
// All pending holds for a wallet
$holds = $wallet->getPendingHolds();

// Pending holds linked to a specific model
$holds = $wallet->getPendingHolds(reference: $order);
```

### getExpiredHolds()

Returns holds that have passed their `expires_at` but are still in `pending` status (not yet cleaned up).

```php
$expired = $wallet->getExpiredHolds();

foreach ($expired as $hold) {
    echo "Hold #{$hold->id} expired at {$hold->expires_at}";
}
```

---

## Cleanup Command

The `wallet:cleanup-holds` command auto-cancels expired holds and fires the `HoldExpired` event for each.

```bash
# Preview what would be cancelled (no changes made)
php artisan wallet:cleanup-holds --dry-run

# Cancel up to 100 expired holds (default)
php artisan wallet:cleanup-holds

# Process a custom batch size
php artisan wallet:cleanup-holds --limit=500
```

The command is guarded by `wallet.holds.cleanup_expired` in `config/wallet.php`. If set to `false`, the command exits without processing.

### Scheduling

Register in `routes/console.php` (Laravel 11+) or `app/Console/Kernel.php`:

```php
// Laravel 11+
Schedule::command('wallet:cleanup-holds --limit=200')->hourly();

// Laravel 10 and below (app/Console/Kernel.php)
$schedule->command('wallet:cleanup-holds --limit=200')->hourly();
```

Each hold cancellation runs in its own database transaction with row-level locking to prevent race conditions when multiple workers run simultaneously.
