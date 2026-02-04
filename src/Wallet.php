<?php

declare(strict_types=1);

namespace Wallet;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Wallet\Operations\BatchOperationBuilder batch()
 * @method static \Wallet\Testing\FakeWalletManager fake()
 * @method static void resetFake()
 * @method static bool isFake()
 * @method static \Wallet\Models\Wallet of(\Illuminate\Database\Eloquent\Model $holder, string $name = 'default')
 *
 * @see \Wallet\WalletManager
 */
class Wallet extends Facade
{
    /**
     * Get the registered name of the component.
     */
    protected static function getFacadeAccessor(): string
    {
        return WalletManager::class;
    }
}
