<?php

declare(strict_types=1);

namespace Wallet\Tests;

use Orchestra\Testbench\TestCase as OrchestraTestCase;
use Wallet\WalletServiceProvider;

abstract class TestCase extends OrchestraTestCase
{
    /**
     * Get package providers.
     *
     * @param  \Illuminate\Foundation\Application  $app
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            WalletServiceProvider::class,
        ];
    }

    /**
     * Get package aliases.
     *
     * @param  \Illuminate\Foundation\Application  $app
     * @return array<string, class-string>
     */
    protected function getPackageAliases($app): array
    {
        return [
            'Wallet' => \Wallet\Wallet::class,
        ];
    }

    /**
     * Define environment setup.
     *
     * @param  \Illuminate\Foundation\Application  $app
     */
    protected function defineEnvironment($app): void
    {
        // Set default wallet configuration
        $app['config']->set('wallet.driver', 'array');
        $app['config']->set('wallet.default_wallet', 'main');
        $app['config']->set('wallet.wallets', [
            'main' => ['currency' => 'USD', 'decimal_places' => 2],
            'bonus' => ['currency' => 'USD', 'decimal_places' => 2],
            'credit' => ['currency' => 'USD', 'decimal_places' => 2],
        ]);
        $app['config']->set('wallet.currency', [
            'default' => 'USD',
            'supported' => ['USD', 'EUR', 'VND'],
        ]);
        $app['config']->set('wallet.format', [
            'decimals' => 2,
            'decimal_separator' => '.',
            'thousand_separator' => ',',
            'currency_symbol' => '$',
            'currency_position' => 'before',
        ]);
        $app['config']->set('wallet.transactions', [
            'auto_reject_invalid' => true,
        ]);
        $app['config']->set('wallet.events', ['enabled' => true]);
    }

    /**
     * Define database migrations.
     */
    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        // Create users table for testing
        $this->app['db']->connection()->getSchemaBuilder()->create('users', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
        });
    }

    /**
     * Create a test user.
     */
    protected function createUser(array $attributes = []): \Wallet\Tests\Fixtures\User
    {
        return \Wallet\Tests\Fixtures\User::create(array_merge([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ], $attributes));
    }
}
