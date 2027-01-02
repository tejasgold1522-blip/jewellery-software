<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Wages paid to one employee. Cancelled vouchers are kept, so numbers are never used twice. */
class WageVoucher extends Model
{
    public const METHODS = ['cash' => 'Cash', 'upi' => 'UPI', 'bank_transfer' => 'Bank transfer', 'cheque' => 'Cheque'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['from_date' => 'date', 'to_date' => 'date', 'paid_on' => 'date', 'marks' => 'array', 'cancelled_at' => 'datetime',
            'days' => 'float', 'rate' => 'float', 'extra' => 'float', 'deduction' => 'float', 'amount' => 'float'];
    }

    public function worker()
    {
        return $this->belongsTo(WageWorker::class, 'wage_worker_id');
    }

    /** "6" or "5.5" */
    public function daysText(): string
    {
        return rtrim(rtrim(number_format($this->days, 1), '0'), '.');
    }
}
