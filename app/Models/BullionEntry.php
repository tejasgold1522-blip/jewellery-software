<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BullionEntry extends Model
{
    public const TYPES = [
        'sale_fixed' => 'Sale — Metal delivered, rate fixed',
        'metal_issue' => 'Metal issued on credit / delivery against booking (rate unfixed)',
        'rate_fix_sale' => 'Rate fix / advance booking (sale)',
        'purchase_fixed' => 'Purchase — Metal received, rate fixed',
        'metal_receipt' => 'Metal received from party (rate unfixed)',
        'rate_fix_purchase' => 'Rate fix (purchase) against metal received',
        'cash_receipt' => 'Payment received from party',
        'cash_payment' => 'Payment made to party',
        'opening' => 'Opening balance',
    ];

    public const METAL_TYPES = ['sale_fixed', 'metal_issue', 'rate_fix_sale', 'purchase_fixed', 'metal_receipt', 'rate_fix_purchase'];
    public const PRICED_TYPES = ['sale_fixed', 'rate_fix_sale', 'purchase_fixed', 'rate_fix_purchase'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['entry_date' => 'date'];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
