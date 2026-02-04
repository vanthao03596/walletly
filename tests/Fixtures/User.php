<?php

declare(strict_types=1);

namespace Wallet\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Wallet\Traits\HasWallet;

/**
 * Test user model for wallet testing.
 */
class User extends Model
{
    use HasWallet;

    protected $table = 'users';

    protected $fillable = ['name', 'email'];

    public $timestamps = false;
}
