<?php

declare(strict_types=1);

namespace Wallet;

use Illuminate\Support\ServiceProvider;

class WalletServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__.'/../config/wallet.php',
            'wallet'
        );

        $this->app->singleton(WalletManager::class, function ($app) {
            return new WalletManager($app['config']['wallet'] ?? []);
        });

        $this->app->alias(WalletManager::class, 'wallet');
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->publishConfig();
        $this->publishMigrations();
        $this->registerCommands();
    }

    /**
     * Publish the configuration file.
     */
    protected function publishConfig(): void
    {
        $this->publishes([
            __DIR__.'/../config/wallet.php' => config_path('wallet.php'),
        ], 'wallet-config');
    }

    /**
     * Publish the migration files.
     */
    protected function publishMigrations(): void
    {
        // Use publishesMigrations for Laravel 11+, fallback to publishes for Laravel 10
        if (method_exists($this, 'publishesMigrations')) {
            $this->publishesMigrations([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'wallet-migrations');
        } else {
            $this->publishes([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'wallet-migrations');
        }
    }

    /**
     * Register console commands.
     */
    protected function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                // CleanupExpiredHoldsCommand will be registered in Phase 4
            ]);
        }
    }
}
