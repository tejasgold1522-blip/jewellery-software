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
        'at_hallmark' => 'At hallmark',
        'ready' => 'Ready',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled',
    ];

    /** Jeweller's touch for the purity the piece is ordered in (22K = 916). */
    public const ORDER_TOUCH = [
        '24K' => 99.9, '22K' => 91.6, '20K' => 83.3, '18K' => 75.0, '14K' => 58.5, '9K' => 37.5,
        '999' => 99.9, '925' => 92.5, '950' => 95.0,
    ];

    public const RATE_TYPES = ['fixed' => 'Rate fixed today', 'delivery' => 'Rate on delivery day'];

    /** Customer pays the rate of the delivery day (the booking rate was only for the estimate). */
    public function rateOnDelivery(): bool
    {
        return $this->rate_type === 'delivery';
    }

    public function orderPurityPct(): float
    {
        $p = strtoupper(trim((string) $this->purity));
        if (isset(self::ORDER_TOUCH[$p])) {
            return self::ORDER_TOUCH[$p];
        }
        $n = (float) preg_replace('/[^0-9.]/', '', $p);
        return $n > 100 ? $n / 10 : ($n > 0 ? $n : 100.0); // "916" → 91.6, "91.6" → 91.6
    }

    /** Fine weight expressed as weight of the order's purity (fine ÷ 91.6 % for 22K). */
    public function inOrderPurity(float $fine): float
    {
        return round($fine * 100 / $this->orderPurityPct(), 3);
    }

    protected function casts(): array
    {
        return [
            'expected_delivery' => 'date',
            'booked_on' => 'date',
            'delivered_at' => 'datetime',
            'assigned_at' => 'datetime',
            'hallmark_sent_at' => 'datetime',
            'hallmark_back_at' => 'datetime',
            'ready_notified_at' => 'datetime',
            'thanked_at' => 'datetime',
            'final_draft' => 'array',
            'is_gst' => 'boolean',
            'photos' => 'array',
            'items' => 'array',
        ];
    }

    /** Pieces on this order: [{name, weight, notes}]. Older single-item orders fall back to the title. */
    public function itemList(): array
    {
        $items = array_values(array_filter((array) $this->items, fn ($i) => trim($i['name'] ?? '') !== ''));

        return $items ?: [['name' => (string) $this->title, 'weight' => (float) $this->estimated_weight, 'notes' => null]];
    }

    /** Day the order was booked: the date from the old bill book for orders entered later, else when it was entered. */
    public function orderDate(): \Carbon\CarbonInterface
    {
        return $this->booked_on ?? $this->created_at;
    }

    public function wastageFixed(): bool
    {
        return $this->wastage_type === 'fixed';
    }

    /** "Wastage 8%" or "Wastage 1.500 g", or '' when none. */
    public function wastageLabel(): string
    {
        if ($this->wastageFixed()) {
            return (float) $this->wastage_g > 0 ? 'Wastage ' . number_format((float) $this->wastage_g, 3) . ' g' : '';
        }

        return (float) $this->wastage_pct > 0 ? 'Wastage ' . rtrim(rtrim(number_format((float) $this->wastage_pct, 2), '0'), '.') . '%' : '';
    }

    /** The private (non-GST) panel sees every order; the main app hides orders billed without GST. */
    public static function showingAllBooks(): bool
    {
        return request()->routeIs('nongst.*');
    }

    protected static function booted(): void
    {
        // Printed final figures no longer hold once the order itself changes or is closed
        static::updating(function (self $order) {
            if (!$order->isOpen() || $order->isDirty(['items', 'title', 'metal_type', 'purity', 'rate_type', 'locked_rate',
                'wastage_type', 'wastage_pct', 'wastage_g', 'making_charge_type', 'making_charge'])) {
                $order->final_draft = null;
            }
        });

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

    public function samples()
    {
        return $this->hasMany(CustomOrderSample::class)->orderBy('id');
    }

    /** Karigar metal can still be settled after delivery while some fine is owed either way. */
    public function karigarUnsettled(): bool
    {
        foreach ($this->karigarFineBalance() as $fine) {
            if (abs($fine) > 0.0005) {
                return true;
            }
        }
        return false;
    }

    /** Metal moves allowed: open orders, or delivered ones still settling the karigar's metal. */
    public function canMoveMetal(): bool
    {
        return $this->isOpen() || ($this->status === 'delivered' && $this->karigarUnsettled());
    }

    /** Fine metal still with the karigar for this order, per metal (Gold / Silver). */
    public function karigarFineBalance(): array
    {
        return self::fineBalances($this->metalMoves);
    }

    /** Fine balance per metal of some metal moves. Added unrounded; what a scale cannot show (0.0005 g) counts as settled. */
    public static function fineBalances(iterable $moves): array
    {
        $out = [];
        foreach ($moves as $m) {
            $out[$m->metal_type] = ($out[$m->metal_type] ?? 0) + $m->signedFine();
        }

        return array_map(fn ($v) => abs($v) <= 0.0005 ? 0.0 : round($v, 7), $out);
    }

    /** Karigar of item $i. Several-item orders keep one per item; a single-item order uses the order's karigar. */
    public function itemKarigarId(int $i): ?int
    {
        $id = ((array) $this->items)[$i]['karigar_id'] ?? null;
        if ($id) {
            return (int) $id;
        }

        return count($this->itemList()) <= 1 && $this->karigar_id ? (int) $this->karigar_id : null;
    }

    /** Karigars working on this order (by item), plus any who still have metal entries on it. */
    public function karigarIds(): array
    {
        $ids = [];
        foreach (array_keys($this->itemList()) as $i) {
            if ($k = $this->itemKarigarId($i)) {
                $ids[] = $k;
            }
        }
        foreach ($this->metalMoves as $m) {
            if ($m->karigar_id) {
                $ids[] = (int) $m->karigar_id;
            }
        }

        return array_values(array_unique($ids));
    }

    /** Items given to one karigar, keyed by item index. */
    public function karigarItems(int $karigarId): array
    {
        $out = [];
        foreach ($this->itemList() as $i => $it) {
            if ($this->itemKarigarId($i) === $karigarId) {
                $out[$i] = $it;
            }
        }

        return $out;
    }

    /** Items not handed over by a karigar yet, keyed by item index. A receipt without an item covers all of that karigar's items. */
    public function itemsNotReceived(): array
    {
        $received = $this->metalMoves->where('type', 'receive');
        $items = $this->itemList();
        if (count($items) <= 1) {
            return $received->isEmpty() ? $items : [];
        }

        return array_filter($items, fn ($i) => !$received->contains(fn ($m) => $m->item_index === null
            ? (int) $m->karigar_id === $this->itemKarigarId($i)
            : (int) $m->item_index === $i), ARRAY_FILTER_USE_KEY);
    }

    /** Items still being made by one karigar, keyed by item index: not handed over yet (a receipt without an item is the whole lot). */
    public function itemsBeingMadeBy(int $karigarId): array
    {
        $allReceived = $this->metalMoves->where('type', 'receive');
        // With receipts entered, they decide item by item; the status (also set by hand) only decides when there are none
        if (!$this->isOpen() || ($allReceived->isEmpty() && in_array($this->status, ['at_hallmark', 'ready'], true))) {
            return [];
        }
        $received = $allReceived->where('karigar_id', $karigarId);
        if ($received->contains(fn ($m) => $m->item_index === null)) {
            return [];
        }

        return array_diff_key($this->karigarItems($karigarId), array_flip($received->pluck('item_index')->all()));
    }

    /** Fine metal with one karigar for this order, per metal (+ = karigar holds our metal). */
    public function karigarBalanceFor(int $karigarId): array
    {
        return self::fineBalances($this->metalMoves->where('karigar_id', $karigarId));
    }

    /**
     * Fine metal each karigar holds over all orders this panel can see (+ = karigar holds our metal),
     * with the orders it comes from: [karigar id => ['totals' => [metal => fine], 'orders' => [...]]].
     * Pass a move id for the total as it stood right after that entry.
     */
    public static function karigarHoldings(?array $karigarIds = null, ?int $uptoMoveId = null): array
    {
        return CustomOrderMetalMove::with('order')->whereHas('order')->whereNotNull('karigar_id')
            ->when($karigarIds !== null, fn ($q) => $q->whereIn('karigar_id', $karigarIds))
            ->when($uptoMoveId, fn ($q) => $q->where('id', '<=', $uptoMoveId))
            ->get()->groupBy('karigar_id')
            ->map(fn ($moves) => [
                'totals' => self::fineBalances($moves),
                'orders' => $moves->groupBy('custom_order_id')->flatMap(fn ($list) => collect(self::fineBalances($list))
                    ->filter(fn ($fine) => $fine != 0)
                    ->map(fn ($fine, $metal) => ['id' => $list[0]->custom_order_id, 'order_no' => $list[0]->order->order_no, 'metal' => $metal, 'fine' => $fine])
                    ->values())->all(),
            ])->all();
    }

    /** Karigar user models for karigarIds(), in that order. */
    public function karigarUsers()
    {
        $ids = $this->karigarIds();

        return User::whereIn('id', $ids)->get(['id', 'name', 'phone', 'specialization'])->sortBy(fn ($u) => array_search($u->id, $ids))->values();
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
    /** Customer mobile for WhatsApp: 10-digit Indian numbers get the 91 country code. */
    public function whatsappNumber(): ?string
    {
        return self::toWhatsappNumber($this->customer->phone ?? null);
    }

    public static function toWhatsappNumber(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        $digits = ltrim($digits, '0');
        if (strlen($digits) === 10) {
            $digits = '91' . $digits;
        }

        return strlen($digits) >= 11 ? $digits : null;
    }

    /** Days the customer is asked to collect a ready order in. */
    public const COLLECT_WITHIN_DAYS = 5;

    /** "Your order is ready" message for the customer (no amounts). */
    public function readyMessage(string $shopName, ?string $shopPhone = null): string
    {
        $items = array_column($this->itemList(), 'name');
        $lines = [
            'Dear ' . ($this->customer->name ?? 'Customer') . ',',
            '',
            "Your order *{$this->order_no}* is ready for delivery.",
            (count($items) > 1 ? 'Items: ' : 'Item: ') . implode(', ', $items),
        ];
        $lines[] = '';
        $lines[] = 'Please collect it within ' . self::COLLECT_WITHIN_DAYS . ' days. The final bill is made on the actual weight'
            . ($this->rateOnDelivery() ? ' at the gold rate of the day of delivery.' : '.');
        $lines[] = '';
        $lines[] = 'Thank you,';
        $lines[] = $shopName . ($shopPhone ? "\nPh: {$shopPhone}" : '');

        return implode("\n", $lines) . Setting::communityInvite();
    }

    /** Work details for one karigar, same as the job slip: no prices, no customer name or number. */
    public function karigarMessage(User $karigar, string $shopName, ?string $shopPhone = null): string
    {
        $g = fn ($v) => number_format((float) $v, 3) . ' g';
        $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.') . '%';
        $all = $this->itemList();
        $items = $this->karigarItems($karigar->id) ?: $all;
        $several = count($all) > 1;
        $weight = count($items) < count($all) ? array_sum(array_map(fn ($it) => (float) ($it['weight'] ?? 0), $items)) : (float) $this->estimated_weight;

        $lines = ["*Work order {$this->order_no}*", 'Karigar: ' . $karigar->name];
        if ($this->expected_delivery) {
            $lines[] = 'Needed by: *' . $this->expected_delivery->format('d-m-Y') . '*';
        }
        $lines[] = '';
        foreach ($items as $i => $it) {
            $lines[] = '*' . ($several ? ($i + 1) . '. ' : '') . $it['name'] . '*'
                . ($several && (float) ($it['weight'] ?? 0) > 0 ? ' - ' . $g($it['weight']) : '');
            if (!empty($it['notes'])) {
                $lines[] = $it['notes'];
            }
        }
        if ($this->design_notes) {
            $lines[] = 'Design: ' . $this->design_notes;
        }
        $lines[] = '';
        $lines[] = "Metal: {$this->metal_type} {$this->purity} (" . $pct($this->orderPurityPct()) . ')';
        if ($weight > 0) {
            $lines[] = 'Approx. weight: ' . $g($weight);
        }
        if ($this->stone_details) {
            $lines[] = 'Stones: ' . $this->stone_details;
        }
        foreach ($this->samples->where('karigar_id', $karigar->id)->whereNull('returned_at') as $sm) {
            $lines[] = 'Sample given (return with piece): ' . $sm->description . ($sm->weight ? ' - ' . $g($sm->weight) : '') . ($sm->notes ? ', ' . $sm->notes : '');
        }
        foreach ($this->metalMoves->where('karigar_id', $karigar->id)->where('type', 'issue') as $m) {
            $lines[] = 'Metal given ' . $m->moved_at->format('d-m-Y') . ": {$m->metal_type} " . $g($m->weight) . ' @ ' . $pct($m->purity_pct);
        }
        $lines[] = '';
        $lines[] = $shopName . ($shopPhone ? "\nPh: {$shopPhone}" : '');

        return implode("\n", $lines);
    }

    /** Thank you note after delivery (no amounts or bill number). */
    public function thankYouMessage(string $shopName, ?string $shopPhone = null): string
    {
        return implode("\n", [
            'Dear ' . ($this->customer->name ?? 'Customer') . ',',
            '',
            "Thank you for choosing *{$shopName}*.",
            'We hope you love your ' . implode(', ', array_column($this->itemList(), 'name')) . " (order {$this->order_no}).",
            '',
            'For any help with it, please call or visit us. We look forward to seeing you again.',
            '',
            'Warm regards,',
            $shopName . ($shopPhone ? "\nPh: {$shopPhone}" : ''),
        ]) . Setting::communityInvite();
    }

    /** The advance taken while booking: it prints on the A5 confirmation; only later advances get a thermal receipt. */
    public function bookingAdvance(): ?CustomOrderPayment
    {
        return $this->payments->sortBy('id')->take(1)->first(fn ($p) => $this->created_at->diffInSeconds($p->created_at, true) <= 10);
    }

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
