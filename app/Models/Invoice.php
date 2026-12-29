<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    public const GST_SCOPE = 'gst_book';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['billed_at' => 'datetime', 'is_gst' => 'boolean'];
    }

    /**
     * Non-GST bills never appear in the main app. Only the non-GST panel
     * reads them, via Invoice::allBooks().
     */
    protected static function booted(): void
    {
        static::addGlobalScope(self::GST_SCOPE, fn (Builder $q) => $q->where('invoices.is_gst', true));
    }

    public static function allBooks(): Builder
    {
        return static::withoutGlobalScope(self::GST_SCOPE);
    }

    /** By bill date, then bill number (bills of one day often share the same time). */
    public function scopeInNumberOrder(Builder $q, string $dir = 'asc'): Builder
    {
        $dir = $dir === 'desc' ? 'desc' : 'asc';

        return $q->orderByRaw("date(invoices.billed_at) {$dir}")->orderBy('invoices.invoice_no', $dir)->orderBy('invoices.id', $dir);
    }

    /** saleValue() for sums in the database. */
    public const SALE_VALUE_SQL = '(grand_total + COALESCE(advance_adjusted,0) + COALESCE(scheme_adjusted,0) + COALESCE(old_gold_deduction,0))';

    /** Full value sold. grand_total is only what was left to pay after the advance, scheme money and old metal. */
    public function saleValue(): float
    {
        return round((float) $this->grand_total + $this->adjustedValue(), 2);
    }

    /** Part of the sale settled by advance, scheme money and old metal. */
    public function adjustedValue(): float
    {
        return round((float) $this->advance_adjusted + (float) $this->scheme_adjusted + (float) $this->old_gold_deduction, 2);
    }

    public function isB2b(): bool
    {
        return (string) $this->buyer_gstin !== '';
    }

    /** Name the bill is made out to: the company on a B2B bill, else the customer. */
    public function billedToName(string $walkIn = 'Cash Customer'): string
    {
        return $this->buyer_name ?: ($this->customer->name ?? ($this->customer_name ?: $walkIn));
    }

    /** State the tax belongs to: the buyer's for IGST, else the shop's own. */
    public function placeOfSupply(): string
    {
        $shop = $this->branch?->gstin;

        return \App\Support\Gstin::state($this->gst_type === 'inter' ? $this->buyer_gstin : $shop);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function salesperson()
    {
        return $this->belongsTo(User::class, 'salesperson_id');
    }

    public function cashier()
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function items()
    {
        return $this->hasMany(InvoiceItem::class);
    }

    /** Old metal taken against a non-GST estimate (never on GST invoices). */
    public function exchangeLines()
    {
        return $this->hasMany(EstimateExchangeLine::class);
    }

    public function payments()
    {
        return $this->hasMany(InvoicePayment::class);
    }

    public function modifications()
    {
        return $this->hasMany(InvoiceModification::class);
    }
}

