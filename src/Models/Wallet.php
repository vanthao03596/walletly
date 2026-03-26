<?php

declare(strict_types=1);

namespace Wallet\Models;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Wallet\Operations\DepositOperation;
use Wallet\Operations\HoldOperation;
use Wallet\Operations\TransferOperation;
use Wallet\Operations\WithdrawOperation;

/**
 * Wallet model for storing balance and currency information.
 *
 * @property int $id
 * @property string $holder_type
 * @property int $holder_id
 * @property string $name
 * @property string $currency
 * @property int $decimal_places
 * @property int $balance
 * @property int $held_amount
 * @property array<string, mixed>|null $meta
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Model $holder
 * @property-read Collection<int, WalletTransaction> $transactions
 */
class Wallet extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * NOTE: balance and held_amount are included for creation convenience.
     * Always use deposit/withdraw/hold/transfer operations to modify these
     * values after creation to maintain audit trail integrity.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'holder_type',
        'holder_id',
        'name',
        'currency',
        'decimal_places',
        'balance',
        'held_amount',
        'meta',
    ];

    /**
     * Default attribute values.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'balance' => 0,
        'held_amount' => 0,
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'balance' => 'integer',
        'held_amount' => 'integer',
        'decimal_places' => 'integer',
        'meta' => 'array',
    ];

    /**
     * Get the table name from config.
     */
    public function getTable(): string
    {
        return config('wallet.tables.wallets', 'wallets');
    }

    // =========================================================================
    // Relationships
    // =========================================================================

    /**
     * Get the holder model (polymorphic).
     *
     * @return MorphTo<Model, Wallet>
     */
    public function holder(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get all transactions for this wallet.
     *
     * @return HasMany<WalletTransaction>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    // =========================================================================
    // Balance Methods
    // =========================================================================

    /**
     * Get the current balance in cents.
     */
    public function getBalance(): int
    {
        return $this->balance;
    }

    /**
     * Get the balance as a formatted decimal string.
     */
    public function getBalanceFloat(): string
    {
        return number_format(
            $this->balance / (10 ** $this->decimal_places),
            $this->decimal_places,
            '.',
            ''
        );
    }

    /**
     * Get the held amount in cents.
     */
    public function getHeldAmount(): int
    {
        return $this->held_amount;
    }

    /**
     * Get the available balance (balance - held).
     */
    public function getAvailableBalance(): int
    {
        return $this->balance - $this->held_amount;
    }

    /**
     * Get the available balance as a formatted decimal string.
     */
    public function getAvailableBalanceFloat(): string
    {
        return number_format(
            $this->getAvailableBalance() / (10 ** $this->decimal_places),
            $this->decimal_places,
            '.',
            ''
        );
    }

    /**
     * Check if wallet can withdraw the given amount.
     */
    public function canWithdraw(int $amount, bool $ignoreHolds = false): bool
    {
        if ($amount <= 0) {
            return false;
        }

        $available = $ignoreHolds ? $this->balance : $this->getAvailableBalance();

        return $available >= $amount;
    }

    // =========================================================================
    // Operation Starters (Fluent API)
    // =========================================================================

    /**
     * Start a deposit operation.
     */
    public function deposit(int $amount): DepositOperation
    {
        return new DepositOperation($this, $amount);
    }

    /**
     * Start a withdraw operation.
     */
    public function withdraw(int $amount): WithdrawOperation
    {
        return new WithdrawOperation($this, $amount);
    }

    /**
     * Start a transfer operation.
     */
    public function transfer(int $amount): TransferOperation
    {
        return new TransferOperation($this, $amount);
    }

    /**
     * Start a hold operation.
     */
    public function hold(int $amount): HoldOperation
    {
        return new HoldOperation($this, $amount);
    }

    // =========================================================================
    // Query Methods
    // =========================================================================

    /**
     * Get transactions with filters and pagination.
     *
     * @return LengthAwarePaginator<WalletTransaction>
     */
    public function getTransactions(
        ?int $limit = null,
        ?string $type = null,
        ?Carbon $from = null,
        ?Carbon $to = null,
        ?Model $reference = null
    ): LengthAwarePaginator {
        $query = $this->transactions()
            ->orderByDesc('created_at');

        if ($type !== null) {
            $query->where('type', $type);
        }

        if ($from !== null) {
            $query->where('created_at', '>=', $from);
        }

        if ($to !== null) {
            $query->where('created_at', '<=', $to);
        }

        if ($reference !== null) {
            $query->where('reference_type', $reference->getMorphClass())
                ->where('reference_id', $reference->getKey());
        }

        return $query->paginate($limit ?? 15);
    }

    /**
     * Get pending holds for this wallet.
     *
     * @return Collection<int, PendingTransaction>
     */
    public function getPendingHolds(?Model $reference = null): Collection
    {
        $query = PendingTransaction::where('wallet_id', $this->id);

        if ($reference !== null) {
            $query->where('reference_type', $reference->getMorphClass())
                ->where('reference_id', $reference->getKey());
        }

        return $query->get();
    }

    /**
     * Get expired holds that are still pending.
     *
     * @return Collection<int, PendingTransaction>
     */
    public function getExpiredHolds(): Collection
    {
        return PendingTransaction::where('wallet_id', $this->id)
            ->expired()
            ->get();
    }

    // =========================================================================
    // Scopes
    // =========================================================================

    /**
     * Scope to lock wallet for update (SELECT FOR UPDATE).
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Wallet>  $query
     * @return \Illuminate\Database\Eloquent\Builder<Wallet>
     */
    public function scopeLocked($query)
    {
        return $query->lockForUpdate();
    }

    /**
     * Scope to filter by holder.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Wallet>  $query
     * @return \Illuminate\Database\Eloquent\Builder<Wallet>
     */
    public function scopeForHolder($query, Model $holder)
    {
        return $query->where('holder_type', $holder->getMorphClass())
            ->where('holder_id', $holder->getKey());
    }

    /**
     * Scope to filter by name.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Wallet>  $query
     * @return \Illuminate\Database\Eloquent\Builder<Wallet>
     */
    public function scopeByName($query, string $name)
    {
        return $query->where('name', $name);
    }

    /**
     * Scope to filter by currency.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Wallet>  $query
     * @return \Illuminate\Database\Eloquent\Builder<Wallet>
     */
    public function scopeByCurrency($query, string $currency)
    {
        return $query->where('currency', $currency);
    }
}
