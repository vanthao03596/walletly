<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Database Tables
    |--------------------------------------------------------------------------
    |
    | Configure the table names used by the wallet package.
    |
    */
    'tables' => [
        'wallets' => 'wallets',
        'transactions' => 'wallet_transactions',
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Wallet Settings
    |--------------------------------------------------------------------------
    |
    | Default configuration for newly created wallets.
    |
    */
    'default' => [
        'name' => 'default',
        'currency' => 'USD',
        'decimal_places' => 2,
    ],

    /*
    |--------------------------------------------------------------------------
    | Auto Create Default Wallet
    |--------------------------------------------------------------------------
    |
    | When true, accessing a wallet that doesn't exist will automatically
    | create the default wallet for the holder.
    |
    */
    'auto_create_default' => true,

    /*
    |--------------------------------------------------------------------------
    | Fee Wallet ID
    |--------------------------------------------------------------------------
    |
    | The wallet ID where transfer fees are deposited. Set via environment
    | variable to keep sensitive IDs out of version control.
    |
    */
    'fee_wallet_id' => env('WALLET_FEE_WALLET_ID'),

    /*
    |--------------------------------------------------------------------------
    | Lock Timeout
    |--------------------------------------------------------------------------
    |
    | Maximum seconds to wait for a database lock during wallet operations.
    |
    */
    'lock_timeout' => 10,

    /*
    |--------------------------------------------------------------------------
    | Deadlock Retry Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for automatic retry on database deadlocks.
    |
    */
    'deadlock' => [
        'max_retries' => 3,
        'delay_ms' => 100, // Base delay, doubles each retry (100, 200, 400)
    ],

    /*
    |--------------------------------------------------------------------------
    | Holds Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for fund holds (pending transactions).
    |
    */
    'holds' => [
        'default_expiry_hours' => null, // null = no expiry
        'cleanup_expired' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Batch Operations
    |--------------------------------------------------------------------------
    |
    | Configuration for batch operations.
    |
    */
    'batch' => [
        'max_operations' => 100,
    ],

    /*
    |--------------------------------------------------------------------------
    | Events
    |--------------------------------------------------------------------------
    |
    | Enable or disable specific wallet events.
    |
    */
    'events' => [
        'deposited' => true,
        'withdrawn' => true,
        'transferred' => true,
        'hold_created' => true,
        'hold_confirmed' => true,
        'hold_cancelled' => true,
        'balance_changed' => true,
    ],
];
