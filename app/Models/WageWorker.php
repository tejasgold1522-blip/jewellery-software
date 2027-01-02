<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An employee paid by the day. */
class WageWorker extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['daily_rate' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function days()
    {
        return $this->hasMany(WageDay::class);
    }

    public function vouchers()
    {
        return $this->hasMany(WageVoucher::class);
    }
}
