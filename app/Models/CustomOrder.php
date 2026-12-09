<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CustomOrder extends Model
{
    protected $guarded = ['id'];

    public const STATUSES = [
        'pending_approval' => 'Booked',
        'in_production' => 'With karigar',
        'ready' => 'Ready',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled',
    ];

    protected function casts(): array
    {
        return [
            'expected_delivery' => 'date',
            'delivered_at' => 'datetime',
            'assigned_at' => 'datetime',
            'is_gst' => 'boolean',
            'photos' => 'array',
        ];
    }

    /** The private (non-GST) panel sees every order; the main app hides orders billed without GST. */
    public static function showingAllBooks(): bool
    {
        return request()->routeIs('nongst.*');
    }

    protected static function booted(): void
    {
        static::addGlobalScope('gst_book', function (Builder $q) {
            if (!static::showingAllBooks()) {
                $q->where(fn ($w) => $w->whereNull('is_gst')->orWhere('is_gst', true));
            }
        });
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function karigar()
    {
        return $this->belongsTo(User::class, 'karigar_id');
    }

    public function metalMoves()
    {
        return $this->hasMany(CustomOrderMetalMove::class)->orderBy('moved_at')->orderBy('id');
    }

    /** Fine metal still with the karigar for this order, per metal (Gold / Silver). */
    public function karigarFineBalance(): array
    {
        $out = [];
        foreach ($this->metalMoves as $m) {
            $out[$m->metal_type] = round(($out[$m->metal_type] ?? 0) + $m->signedFine(), 3);
        }
        return $out;
    }

    public function pieceReceived(): ?CustomOrderMetalMove
    {
        return $this->metalMoves->where('type', 'receive')->last();
    }

    public function payments()
    {
        return $this->hasMany(CustomOrderPayment::class)->orderBy('paid_at')->orderBy('id');
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class)->withoutGlobalScope('gst_book');
    }

    public function advanceTotal(): float
    {
        return round((float) $this->payments->sum('amount'), 2);
    }

    /** Estimated balance still to pay (estimate − advances), never below zero. */
    public function pendingAmount(): float
    {
        return max(0, round((float) $this->estimated_amount - $this->advanceTotal(), 2));
    }

    public function isOpen(): bool
    {
        return !in_array($this->status, ['delivered', 'cancelled'], true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst(str_replace('_', ' ', (string) $this->status));
    }
}
