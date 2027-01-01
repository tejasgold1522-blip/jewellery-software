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

    /** Grams credited at the matched purity (weight × touch ÷ match %); the match % itself is never printed. */
    public function creditedWeight(): float
    {
        $match = (float) $this->calc_pct > 0 ? (float) $this->calc_pct : 100.0;
        return round((float) $this->gross_weight * (float) $this->purity_pct / $match, 3);
    }

    /** What the credited grams are: the order's purity (e.g. "22K") for the same metal, else fine metal. */
    public function creditedUnit(): string
    {
        $order = $this->order;
        if ($order && $order->metal_type === $this->metal_type && abs((float) $this->calc_pct - 100) >= 0.005) {
            return (string) $order->purity;
        }
        return $this->metal_type === 'Silver' ? '999 fine' : '24K fine';
    }

    /** e.g. "Old Gold 12.500 g @ 67% = 9.143 g of 22K × ₹12,000/g" */
    public function oldMetalLine(): string
    {
        if (!$this->isOldMetal()) {
            return '';
        }
        $pct = rtrim(rtrim(number_format((float) $this->purity_pct, 2), '0'), '.');
        return "Old {$this->metal_type} " . number_format((float) $this->gross_weight, 3) . " g @ {$pct}% = "
            . number_format($this->creditedWeight(), 3) . ' g of ' . $this->creditedUnit() . ' × ₹' . \App\Support\Inr::format((float) $this->metal_rate, 2) . '/g';
    }

    /** e.g. "Old Gold 12.500 g @ 67%" */
    public function oldMetalShort(): string
    {
        return \Illuminate\Support\Str::before($this->oldMetalLine(), ' = ');
    }

    public function order()
    {
        return $this->belongsTo(CustomOrder::class, 'custom_order_id');
    }
}
