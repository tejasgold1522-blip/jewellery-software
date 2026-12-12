<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BullionEntry extends Model
{
    public const TYPES = [
        'sale_fixed' => 'Sale — Metal delivered, rate fixed',
        'metal_delivery' => 'Delivery of booked / pending metal to party',
        'metal_issue' => 'Metal issued on credit / delivery against booking (rate unfixed)',
        'rate_fix_sale' => 'Rate fix / advance booking (sale)',
        'purchase_fixed' => 'Purchase — Metal received, rate fixed',
        'metal_receipt' => 'Metal received from party (rate unfixed)',
        'rate_fix_purchase' => 'Rate fix (purchase) against metal received',
        'cash_receipt' => 'Payment received from party',
        'cash_payment' => 'Payment made to party',
        'opening' => 'Opening balance',
    ];

    public const METAL_TYPES = ['sale_fixed', 'metal_delivery', 'metal_issue', 'rate_fix_sale', 'purchase_fixed', 'metal_receipt', 'rate_fix_purchase'];
    public const PRICED_TYPES = ['sale_fixed', 'rate_fix_sale', 'purchase_fixed', 'rate_fix_purchase'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['entry_date' => 'date', 'is_gst' => 'boolean'];
    }

    /** True on the private (non-GST login) panel, which sees both books. */
    public static function showingAllBooks(): bool
    {
        return app()->bound('request') && request()->routeIs('nongst.*');
    }

    /** The main app sees only the GST book; the private panel sees GST and non-GST together. */
    protected static function booted(): void
    {
        static::addGlobalScope('gst_book', function (\Illuminate\Database\Eloquent\Builder $q) {
            if (!self::showingAllBooks()) {
                $q->where('bullion_entries.is_gst', true);
            }
        });
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Rows written by an impure → pure exchange voucher (not chosen directly in the form). */
    public const EXCHANGE_TYPES = [
        'exchange_in' => 'Exchange — impure metal received',
        'exchange_out' => 'Exchange — pure metal given',
        'exchange_charge' => 'Exchange — refining / labour charge',
        'exchange_metal_charge' => 'Exchange — metal charge (g per kg)',
    ];

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? self::EXCHANGE_TYPES[$this->type] ?? $this->type;
    }

    /** Short wording for the thermal slip, written for the party. */
    public function slipLabel(): string
    {
        return [
            'sale_fixed' => 'Sale (rate fixed)',
            'metal_delivery' => 'Booked metal delivered to you',
            'metal_issue' => 'Metal given to you (rate open)',
            'rate_fix_sale' => 'Rate booked (sale)',
            'purchase_fixed' => 'Purchase (rate fixed)',
            'metal_receipt' => 'Metal received from you (rate open)',
            'rate_fix_purchase' => 'Rate fixed (purchase)',
            'cash_receipt' => 'Payment received',
            'cash_payment' => 'Payment made',
            'opening' => 'Opening balance',
            'exchange_in' => 'Impure metal received from you',
            'exchange_out' => 'Pure metal given to you',
            'exchange_charge' => 'Refining / labour charge',
            'exchange_metal_charge' => 'Metal charge',
        ][$this->type] ?? $this->typeLabel();
    }
}
