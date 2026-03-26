# Walletly Events

Walletly dispatches Laravel events at key points in every wallet operation. All events use `Dispatchable` and `SerializesModels`, so they work with queued listeners out of the box.

---

## Event Reference

| Event | Namespace | Fires When |
|---|---|---|
| `WalletCreated` | `Wallet\Events` | A new wallet record is created |
| `Deposited` | `Wallet\Events` | A deposit completes successfully |
| `Withdrawn` | `Wallet\Events` | A withdrawal completes successfully |
| `BalanceChanged` | `Wallet\Events` | Any operation changes the wallet balance |
| `TransferInitiated` | `Wallet\Events` | A transfer is validated and about to execute |
| `TransferCompleted` | `Wallet\Events` | A transfer finishes and both wallets are updated |
| `HoldCreated` | `Wallet\Events` | Funds are placed on hold (pending transaction) |
| `HoldConfirmed` | `Wallet\Events` | A hold is confirmed and deducted from balance |
| `HoldCancelled` | `Wallet\Events` | A hold is cancelled and funds are released |
| `HoldExpired` | `Wallet\Events` | A hold passes its expiry and is cleaned up by the scheduler |

### Public Properties by Event

| Event | Properties |
|---|---|
| `WalletCreated` | `Wallet $wallet`, `?int $performedBy` |
| `Deposited` | `Wallet $wallet`, `WalletTransaction $transaction`, `?int $performedBy` |
| `Withdrawn` | `Wallet $wallet`, `WalletTransaction $transaction`, `?int $performedBy` |
| `BalanceChanged` | `Wallet $wallet`, `WalletTransaction $transaction`, `?int $performedBy` |
| `TransferInitiated` | `Wallet $sourceWallet`, `Wallet $targetWallet`, `int $amount`, `int $fee` |
| `TransferCompleted` | `Wallet $sourceWallet`, `Wallet $targetWallet`, `int $amount`, `WalletTransaction $outTransaction`, `WalletTransaction $inTransaction`, `?WalletTransaction $feeTransaction` |
| `HoldCreated` | `Wallet $wallet`, `PendingTransaction $hold`, `?int $performedBy` |
| `HoldConfirmed` | `Wallet $wallet`, `PendingTransaction $hold`, `WalletTransaction $confirmTransaction` |
| `HoldCancelled` | `Wallet $wallet`, `PendingTransaction $hold`, `WalletTransaction $cancelTransaction` |
| `HoldExpired` | `Wallet $wallet`, `PendingTransaction $hold` |

---

## Individual Events

### WalletCreated

Fires when a wallet record is first persisted, including auto-created default wallets.

```php
use Wallet\Events\WalletCreated;

class WalletCreatedListener
{
    public function handle(WalletCreated $event): void
    {
        // $event->wallet        — the new Wallet model
        // $event->performedBy   — nullable user ID of the actor
        Log::info('Wallet created', ['wallet_id' => $event->wallet->id]);
    }
}
```

---

### Deposited

Fires after every successful deposit. `BalanceChanged` fires alongside it.

```php
use Wallet\Events\Deposited;

class DepositedListener
{
    public function handle(Deposited $event): void
    {
        // $event->wallet        — the credited Wallet
        // $event->transaction   — the WalletTransaction record
        // $event->performedBy   — nullable actor user ID
        $user = $event->wallet->holder;
        $user->notify(new DepositReceivedNotification($event->transaction));
    }
}
```

---

### Withdrawn

Fires after every successful withdrawal. `BalanceChanged` fires alongside it.

```php
use Wallet\Events\Withdrawn;

class WithdrawnListener
{
    public function handle(Withdrawn $event): void
    {
        // $event->wallet        — the debited Wallet
        // $event->transaction   — the WalletTransaction record
        // $event->performedBy   — nullable actor user ID
    }
}
```

---

### BalanceChanged

Fires on every operation that mutates the balance: deposits, withdrawals, hold confirmations, hold cancellations. Use this as a single catch-all hook instead of registering separate listeners for `Deposited` and `Withdrawn`.

```php
use Wallet\Events\BalanceChanged;

class BalanceChangedListener
{
    public function handle(BalanceChanged $event): void
    {
        // $event->wallet        — the affected Wallet
        // $event->transaction   — the causing WalletTransaction
        // $event->performedBy   — nullable actor user ID
        Cache::forget("wallet_balance_{$event->wallet->id}");
    }
}
```

---

### TransferInitiated

Fires before the transfer executes — after validation passes but before any money moves. Use it for pre-transfer hooks such as fraud checks or rate limiting.

```php
use Wallet\Events\TransferInitiated;

class TransferInitiatedListener
{
    public function handle(TransferInitiated $event): void
    {
        // $event->sourceWallet  — sending Wallet
        // $event->targetWallet  — receiving Wallet
        // $event->amount        — integer amount in smallest currency unit
        // $event->fee           — integer fee amount (0 if none)
        FraudService::check($event->sourceWallet, $event->amount);
    }
}
```

---

### TransferCompleted

Fires after both sides of a transfer are recorded. Provides both transaction records and the optional fee transaction.

```php
use Wallet\Events\TransferCompleted;

class TransferCompletedListener
{
    public function handle(TransferCompleted $event): void
    {
        // $event->sourceWallet    — debited Wallet
        // $event->targetWallet    — credited Wallet
        // $event->amount          — transferred amount
        // $event->outTransaction  — debit WalletTransaction on source
        // $event->inTransaction   — credit WalletTransaction on target
        // $event->feeTransaction  — nullable fee WalletTransaction
        AuditLog::record('transfer.completed', [
            'from'   => $event->sourceWallet->id,
            'to'     => $event->targetWallet->id,
            'amount' => $event->amount,
        ]);
    }
}
```

---

### HoldCreated

Fires when funds are reserved via a hold. The hold reduces available balance but does not yet create a debit transaction.

```php
use Wallet\Events\HoldCreated;

class HoldCreatedListener
{
    public function handle(HoldCreated $event): void
    {
        // $event->wallet        — Wallet with the hold
        // $event->hold          — PendingTransaction model
        // $event->performedBy   — nullable actor user ID
    }
}
```

---

### HoldConfirmed

Fires when a hold is finalised. The reserved funds are formally deducted and a `WalletTransaction` is created.

```php
use Wallet\Events\HoldConfirmed;

class HoldConfirmedListener
{
    public function handle(HoldConfirmed $event): void
    {
        // $event->wallet              — Wallet
        // $event->hold                — the resolved PendingTransaction
        // $event->confirmTransaction  — the resulting WalletTransaction
    }
}
```

---

### HoldCancelled

Fires when a hold is explicitly cancelled, returning reserved funds to available balance.

```php
use Wallet\Events\HoldCancelled;

class HoldCancelledListener
{
    public function handle(HoldCancelled $event): void
    {
        // $event->wallet             — Wallet
        // $event->hold               — the cancelled PendingTransaction
        // $event->cancelTransaction  — the reversal WalletTransaction
    }
}
```

---

### HoldExpired

Fires during scheduled cleanup (`wallet:cleanup-expired-holds`) for each hold that exceeded its expiry time.

```php
use Wallet\Events\HoldExpired;

class HoldExpiredListener
{
    public function handle(HoldExpired $event): void
    {
        // $event->wallet  — Wallet
        // $event->hold    — the expired PendingTransaction
        Log::warning('Hold expired', [
            'hold_id'    => $event->hold->id,
            'wallet_id'  => $event->wallet->id,
            'expired_at' => $event->hold->expires_at,
        ]);
    }
}
```

---

## Toggling Events via Config

Each event group can be disabled in `config/wallet.php`. When disabled, the event is never dispatched, which reduces overhead in high-throughput environments.

```php
// config/wallet.php
'events' => [
    'deposited'       => true,
    'withdrawn'       => true,
    'transferred'     => true,   // controls TransferInitiated + TransferCompleted
    'hold_created'    => true,
    'hold_confirmed'  => true,
    'hold_cancelled'  => true,
    'balance_changed' => true,
],
```

Override at runtime or per environment via `.env`:

```php
// config/wallet.php — read from environment
'events' => [
    'deposited'       => env('WALLET_EVENT_DEPOSITED', true),
    'balance_changed' => env('WALLET_EVENT_BALANCE_CHANGED', true),
    // ...
],
```

Note: `WalletCreated` and `HoldExpired` do not have toggle keys; they always fire when the corresponding action occurs.

---

## Event Subscriber

A subscriber groups related wallet listeners into one class, reducing `EventServiceProvider` boilerplate.

```php
namespace App\Listeners;

use Illuminate\Events\Dispatcher;
use Wallet\Events\Deposited;
use Wallet\Events\HoldCreated;
use Wallet\Events\HoldExpired;
use Wallet\Events\TransferCompleted;
use Wallet\Events\WalletCreated;
use Wallet\Events\Withdrawn;

class WalletEventSubscriber
{
    public function onWalletCreated(WalletCreated $event): void
    {
        // provision any app-specific defaults for the new wallet
    }

    public function onDeposited(Deposited $event): void
    {
        $event->wallet->holder->notify(
            new DepositReceivedNotification($event->transaction)
        );
    }

    public function onWithdrawn(Withdrawn $event): void
    {
        $event->wallet->holder->notify(
            new WithdrawalProcessedNotification($event->transaction)
        );
    }

    public function onTransferCompleted(TransferCompleted $event): void
    {
        AuditLog::record('transfer', [
            'from'   => $event->sourceWallet->id,
            'to'     => $event->targetWallet->id,
            'amount' => $event->amount,
        ]);
    }

    public function onHoldCreated(HoldCreated $event): void
    {
        // notify user that funds have been reserved
    }

    public function onHoldExpired(HoldExpired $event): void
    {
        Log::warning('Hold expired', ['hold_id' => $event->hold->id]);
    }

    public function subscribe(Dispatcher $events): array
    {
        return [
            WalletCreated::class      => 'onWalletCreated',
            Deposited::class          => 'onDeposited',
            Withdrawn::class          => 'onWithdrawn',
            TransferCompleted::class  => 'onTransferCompleted',
            HoldCreated::class        => 'onHoldCreated',
            HoldExpired::class        => 'onHoldExpired',
        ];
    }
}
```

Register in `EventServiceProvider`:

```php
protected $subscribe = [
    \App\Listeners\WalletEventSubscriber::class,
];
```

---

## Practical Patterns

### Notifications

Send push or email notifications reactively without coupling the wallet service to notification logic.

```php
// Deposited listener
public function handle(Deposited $event): void
{
    $event->wallet->holder->notify(
        new DepositReceivedNotification($event->transaction)
    );
}
```

### Audit Logging

Record every balance mutation to a separate audit table for compliance.

```php
use Wallet\Events\BalanceChanged;

public function handle(BalanceChanged $event): void
{
    WalletAuditLog::create([
        'wallet_id'      => $event->wallet->id,
        'transaction_id' => $event->transaction->id,
        'type'           => $event->transaction->type,
        'amount'         => $event->transaction->amount,
        'performed_by'   => $event->performedBy,
        'recorded_at'    => now(),
    ]);
}
```

### Analytics / Metrics

Increment counters or push events to an analytics pipeline without blocking the request.

```php
use Wallet\Events\TransferCompleted;

class TrackTransferMetrics implements ShouldQueue
{
    public function handle(TransferCompleted $event): void
    {
        Analytics::increment('wallet.transfers.completed');
        Analytics::gauge('wallet.transfer.amount', $event->amount);
    }
}
```

### Cache Invalidation

Bust cached balances as soon as a balance change is confirmed.

```php
use Wallet\Events\BalanceChanged;

public function handle(BalanceChanged $event): void
{
    Cache::forget("wallet:{$event->wallet->id}:balance");
}
```
