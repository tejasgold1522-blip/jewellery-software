<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoldScheme extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'maturity_date' => 'date'];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function installments()
    {
        return $this->hasMany(SchemeInstallment::class)->orderBy('installment_no');
    }

    /** Full amount the member pays over the whole scheme. */
    public function totalPayable(): float
    {
        return round((float) $this->monthly_amount * (int) $this->duration_months, 2);
    }

    public function remainingAmount(): float
    {
        return max(0, round($this->totalPayable() - (float) $this->total_paid, 2));
    }

    public function paidCount(): int
    {
        return $this->installments->where('status', 'paid')->count();
    }

    public function nextPending(): ?SchemeInstallment
    {
        return $this->installments->where('status', 'pending')->sortBy('installment_no')->first();
    }

    /** What the member gets on maturity when every instalment is paid. */
    public function maturityValue(): float
    {
        return round($this->totalPayable() + (float) $this->bonus_amount, 2);
    }
}

