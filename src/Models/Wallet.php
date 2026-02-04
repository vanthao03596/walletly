<?php

declare(strict_types=1);

namespace Wallet\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Wallet model.
 * Full implementation will be added in Phase 2.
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
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Wallet extends Model
{
    /**
     * The attributes that are mass assignable.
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
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'balance' => 'integer',
            'held_amount' => 'integer',
            'decimal_places' => 'integer',
            'meta' => 'array',
        ];
    }

    /**
     * Get the table name from config.
     */
    public function getTable(): string
    {
        return config('wallet.tables.wallets', 'wallets');
    }
}
