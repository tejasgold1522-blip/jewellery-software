<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class NonGstAccount extends Authenticatable
{
    protected $table = 'nongst_accounts';

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'last_login_at' => 'datetime'];
    }
}
