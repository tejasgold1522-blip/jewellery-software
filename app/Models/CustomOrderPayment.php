<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomOrderPayment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['paid_at' => 'datetime', 'amount' => 'decimal:2'];
    }

    public function isOldMetal(): bool
    {
        return $this->method === 'old_metal';
    }

    /** e.g. "Old Gold 12.500 g @ 75% = fine 9.375 g × ₹13,155/g" */
    public function oldMetalLine(): string
    {
        if (!$this->isOldMetal()) {
            return '';
        }
        $pct = rtrim(rtrim(number_format((float) $this->purity_pct, 2), '0'), '.');
        return "Old {$this->metal_type} " . number_format((float) $this->gross_weight, 3) . " g @ {$pct}% = fine "
            . number_format((float) $this->fine_weight, 3) . ' g × ₹' . \App\Support\Inr::format((float) $this->metal_rate, 2) . '/g';
    }

    public function order()
    {
        return $this->belongsTo(CustomOrder::class, 'custom_order_id');
    }
}
