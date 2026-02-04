<?php

declare(strict_types=1);

namespace Wallet\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Wallet transaction model for recording all wallet operations.
 *
 * @property int $id
 * @property int $wallet_id
 * @property string $type
 * @property string $status
 * @property int $amount
 * @property int $balance_before
 * @property int $balance_after
 * @property string|null $reference_type
 * @property int|null $reference_id
 * @property string|null $reference_string
 * @property string|null $description
 * @property array<string, mixed>|null $meta
 * @property int|null $related_transaction_id
 * @property int|null $performed_by
 * @property Carbon|null $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Wallet $wallet
 * @property-read Model|null $reference
 * @property-read WalletTransaction|null $relatedTransaction
 */
class WalletTransaction extends Model
{
    // Transaction types
    public const TYPE_DEPOSIT = 'deposit';

    public const TYPE_WITHDRAW = 'withdraw';

    public const TYPE_TRANSFER_IN = 'transfer_in';

    public const TYPE_TRANSFER_OUT = 'transfer_out';

    public const TYPE_HOLD = 'hold';

    public const TYPE_CONFIRM = 'confirm';

    public const TYPE_CANCEL = 'cancel';

    // Transaction statuses
    public const STATUS_PENDING = 'pending';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'wallet_id',
        'type',
        'status',
        'amount',
        'balance_before',
        'balance_after',
        'reference_type',
        'reference_id',
        'reference_string',
        'description',
        'meta',
        'related_transaction_id',
        'performed_by',
        'expires_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'balance_before' => 'integer',
            'balance_after' => 'integer',
            'meta' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * Get the table name from config.
     */
    public function getTable(): string
    {
        return config('wallet.tables.transactions', 'wallet_transactions');
    }

    /**
     * Get the wallet that owns this transaction.
     *
     * @return BelongsTo<Wallet, WalletTransaction>
     */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    /**
     * Get the referenced model (polymorphic).
     *
     * @return MorphTo<Model, WalletTransaction>
     */
    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get the related transaction (for transfers, confirms, cancels).
     *
     * @return BelongsTo<WalletTransaction, WalletTransaction>
     */
    public function relatedTransaction(): BelongsTo
    {
        return $this->belongsTo(WalletTransaction::class, 'related_transaction_id');
    }

    /**
     * Scope to filter by transaction type.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<WalletTransaction>  $query
     * @return \Illuminate\Database\Eloquent\Builder<WalletTransaction>
     */
    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope to filter by status.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<WalletTransaction>  $query
     * @return \Illuminate\Database\Eloquent\Builder<WalletTransaction>
     */
    public function scopeOfStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope to filter by reference model.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<WalletTransaction>  $query
     * @return \Illuminate\Database\Eloquent\Builder<WalletTransaction>
     */
    public function scopeForReference($query, Model $reference)
    {
        return $query->where('reference_type', $reference->getMorphClass())
            ->where('reference_id', $reference->getKey());
    }

    /**
     * Scope to get expired transactions.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<WalletTransaction>  $query
     * @return \Illuminate\Database\Eloquent\Builder<WalletTransaction>
     */
    public function scopeExpired($query)
    {
        return $query->whereNotNull('expires_at')
            ->where('expires_at', '<', now());
    }

    /**
     * Scope to get pending transactions.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<WalletTransaction>  $query
     * @return \Illuminate\Database\Eloquent\Builder<WalletTransaction>
     */
    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    /**
     * Scope to get completed transactions.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<WalletTransaction>  $query
     * @return \Illuminate\Database\Eloquent\Builder<WalletTransaction>
     */
    public function scopeCompleted($query)
    {
        return $query->where('status', self::STATUS_COMPLETED);
    }
}
