<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Old metal exchanged on a non-GST estimate; deducted from that estimate's total. */
class EstimateExchangeLine extends Model
{
    protected $fillable = ['invoice_id', 'metal_type', 'purity', 'weight', 'rate', 'amount'];

    protected $casts = [
        'weight' => 'decimal:3',
        'rate' => 'decimal:2',
        'amount' => 'decimal:2',
    ];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class)->withoutGlobalScopes();
    }
}
