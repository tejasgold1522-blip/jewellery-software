<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PurchaseInvoice extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['bill_date' => 'date', 'is_gst' => 'boolean'];
    }

    /** The main app sees only GST purchase bills (input tax credit); Private Books sees both. */
    protected static function booted(): void
    {
        static::addGlobalScope('gst_book', function (Builder $q) {
            if (!BullionEntry::showingAllBooks()) {
                $q->where('purchase_invoices.is_gst', true);
            }
        });
    }

    public function supplier() { return $this->belongsTo(Supplier::class); }
    public function branch() { return $this->belongsTo(Branch::class); }
    public function payments() { return $this->hasMany(SupplierPayment::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    public function totalGst(): float
    {
        return (float) $this->cgst_amount + (float) $this->sgst_amount + (float) $this->igst_amount;
    }
}
