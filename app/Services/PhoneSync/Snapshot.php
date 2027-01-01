<?php

namespace App\Services\PhoneSync;

use App\Http\Controllers\CustomOrderController;
use App\Http\Controllers\QuickBillingController;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomOrder;
use App\Models\MetalRate;
use App\Models\Setting;
use App\Models\User;
use App\Services\JewelleryPriceCalculator;
use App\Support\Gstin;

/** What the phone keeps to work without the PC: rates, customers, karigars and open orders. */
class Snapshot
{
    public static function build(User $user): array
    {
        $branch = Branch::find($user->branch_id) ?? Branch::main();
        $rates = [];
        foreach (QuickBillingController::PURITIES as $metal => $purities) {
            $base = MetalRate::latestRate($metal, $metal === 'Gold' ? '24K' : '999', $branch?->id);
            foreach ($purities as $purity) {
                $rate = MetalRate::latestRate($metal, $purity, $branch?->id);
                $rates[$metal][$purity] = round($rate > 0 ? $rate : JewelleryPriceCalculator::deriveRateFrom24K($base, $purity), 2);
            }
        }

        return [
            'at' => now()->getTimestampMs(),
            'shop' => [
                'name' => Setting::get('business_name') ?: ($branch->name ?? config('app.name')), 'phone' => (string) $branch?->phone,
                'address' => (string) $branch?->address, 'gstin' => (string) $branch?->gstin, 'invite' => Setting::communityInvite(),
                'place' => implode(', ', array_filter([$branch?->address, $branch?->city, $branch?->state])), 'logo' => self::logoVersion(),
            ],
            'rates' => $rates,
            'purities' => QuickBillingController::PURITIES,
            'touch' => CustomOrder::ORDER_TOUCH,
            'chips' => CustomOrderController::PURITY_CHIPS,
            'forms' => CustomOrderController::METAL_FORMS,
            'works' => CustomOrderController::KARIGAR_WORKS,
            'states' => Gstin::STATES,
            'customers' => Customer::whereNotNull('phone')->orderBy('name')->get(['name', 'phone', 'gstin', 'company_name', 'address'])
                ->map(fn ($c) => array_filter(['n' => $c->name, 'p' => $c->phone] + ($c->gstin ? ['g' => $c->gstin, 'c' => $c->company_name, 'a' => $c->address] : [])))->all(),
            'karigars' => User::where('role', 'artisan')->orderBy('name')->get(['id', 'name', 'phone', 'specialization'])
                ->map(fn ($k) => ['id' => $k->id, 'name' => $k->name, 'phone' => (string) $k->phone, 'work' => (string) $k->specialization])->all(),
            'holdings' => (object) array_map(fn ($h) => $h['totals'], CustomOrder::karigarHoldings()),
            'orders' => CustomOrder::with(['customer', 'metalMoves', 'payments', 'samples'])->where('status', '!=', 'cancelled')
                ->where(fn ($q) => $q->where('status', '!=', 'delivered')->orWhere('delivered_at', '>=', now()->subDays(30)))
                ->latest('id')->get()->map(self::order(...))->all(),
        ];
    }

    /** Changes when the shop changes its logo; the phone then asks for the new picture once. */
    public static function logoVersion(): string
    {
        $path = (string) Setting::get('logo_path');
        $disk = \Illuminate\Support\Facades\Storage::disk('public');

        return $path && $disk->exists($path) ? md5($path . $disk->lastModified($path)) : '';
    }

    private static function order(CustomOrder $o): array
    {
        $booking = $o->bookingAdvance()?->id;

        return [
            'id' => $o->id, 'no' => $o->order_no, 'old_no' => $o->old_bill_no, 'name' => (string) $o->customer?->name, 'phone' => (string) $o->customer?->phone,
            'date' => $o->orderDate()->toDateString(), 'due' => $o->expected_delivery?->toDateString(), 'status' => $o->status,
            'metal' => $o->metal_type, 'purity' => $o->purity, 'touch' => $o->orderPurityPct(), 'weight' => (float) $o->estimated_weight,
            'items' => array_map(fn ($i, $it) => ['name' => $it['name'], 'weight' => (float) ($it['weight'] ?? 0), 'notes' => $it['notes'] ?? null, 'karigar' => $o->itemKarigarId($i)],
                array_keys($o->itemList()), $o->itemList()),
            'design' => $o->design_notes, 'stones' => $o->stone_details, 'rate' => (float) $o->locked_rate, 'rate_type' => $o->rate_type,
            'wastage' => $o->wastageLabel(), 'making' => (float) $o->making_charge, 'making_type' => $o->making_charge_type,
            'estimate' => (float) $o->estimated_amount, 'assigned' => $o->assigned_at?->toDateString(),
            'hallmark' => $o->hallmark_sent_at?->toDateString(), 'hallmark_back' => $o->hallmark_back_at?->toDateString(), 'huid' => $o->huid,
            'photos' => count((array) $o->photos),
            'payments' => $o->payments->sortBy('id')->map(fn ($p) => ['no' => $p->receipt_no, 'amount' => (float) $p->amount, 'method' => $p->method, 'date' => $p->paid_at?->toDateString(),
                'ref' => $p->reference, 'old' => $p->oldMetalLine(), 'booking' => $p->id === $booking])->values()->all(),
            'moves' => $o->metalMoves->map(fn ($m) => ['no' => $m->voucher_no, 'type' => $m->type, 'karigar' => $m->karigar_id, 'item' => $m->item_index, 'metal' => $m->metal_type,
                'form' => $m->form, 'weight' => (float) $m->weight, 'stone' => (float) $m->stone_weight, 'purity' => (float) $m->purity_pct, 'signed' => round($m->signedFine(), 7),
                'labour' => (float) $m->labour_charge, 'date' => \Illuminate\Support\Carbon::parse($m->moved_at)->toDateString()])->values()->all(),
            'samples' => $o->samples->whereNull('returned_at')->map(fn ($s) => ['karigar' => $s->karigar_id, 'text' => trim($s->description . ($s->weight ? ' - ' . number_format((float) $s->weight, 3) . ' g' : ''))])->values()->all(),
        ];
    }
}
