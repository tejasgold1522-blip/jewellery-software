<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order confirmation {{ $order->order_no }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A5 portrait; margin: 8mm; }
        .sheet { width: 132mm; min-height: 190mm; }
        @media print { .sheet { min-height: 0 !important; height: auto; page-break-after: avoid; break-inside: avoid; } }
        .barcode svg { height: 40px; width: 60mm; }
        @media print {
            body { background: #fff !important; }
            .no-print { display: none !important; }
            .sheet { box-shadow: none !important; border: 0 !important; margin: 0 !important; padding: 0 !important; }
        }
    </style>
    <style id="fit"></style>
</head>
<body class="bg-slate-200 text-slate-900 antialiased">
@php
    $inr = fn ($v) => '₹' . \App\Support\Inr::format((float) $v, 2);
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
        $branch = $order->branch ?? \App\Models\Branch::main();
    // Advances on this sheet: all of them, older ones added together so it stays on one page
    $paid = $order->payments->sortBy('id')->values();
    $older = $paid->count() > 4 ? $paid->slice(0, $paid->count() - 3) : collect();
    $paidRows = $paid->slice($older->count());
    $lastPayment = $paid->last();
    $lastPayment = $lastPayment && $lastPayment->id !== $order->bookingAdvance()?->id ? $lastPayment : null;
    $photos = array_slice((array) $order->photos, 0, 3, true);
@endphp

<div class="no-print sticky top-0 z-10 bg-slate-900 text-white px-4 py-2 flex flex-wrap items-center justify-between gap-2 text-sm">
    <span class="font-semibold">Order confirmation {{ $order->order_no }} · A5</span>
    <div class="flex flex-wrap gap-2">
        <button onclick="window.print()" class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-4 py-1.5 rounded-lg">🖨️ Print A5 (Ctrl+P)</button>
        @if($lastPayment)
            <a href="{{ route($rp . 'receipt', [$order->id, 'payment' => $lastPayment->id, 'autoprint' => 1]) }}" class="bg-emerald-600 hover:bg-emerald-700 px-4 py-1.5 rounded-lg font-semibold">🧾 Advance receipt {{ $lastPayment->receipt_no }} (thermal)</a>
        @endif
        <a href="{{ $backUrl }}" id="back" class="bg-white/10 hover:bg-white/20 px-4 py-1.5 rounded-lg font-semibold">← Order (F2)</a>
    </div>
</div>

<div class="sheet mx-auto my-6 bg-white shadow-lg p-6 text-[11px] leading-snug">
    <div class="text-center border-b-2 border-slate-800 pb-2">
        @if($businessLogo)
            <img src="{{ $businessLogo }}" alt="{{ $businessName }}" class="mx-auto mb-1 h-[64px] max-w-[220px] object-contain">
        @endif
        <div class="text-lg font-extrabold tracking-wide">{{ strtoupper($businessName) }}</div>
        @if(!empty($businessTagline) && $businessTagline !== 'Jewellery Suite')<div class="text-[11px] italic font-semibold -mt-0.5 mb-0.5">{{ $businessTagline }}</div>@endif
        @if($branch)
            <div>{{ $branch->address }}{{ $branch->city ? ', ' . $branch->city : '' }}{{ $branch->state ? ', ' . $branch->state : '' }}</div>
            @if($branch->phone)<div>Ph: {{ $branch->phone }}</div>@endif
        @endif
        <div class="mt-1.5 inline-block border border-slate-800 px-3 py-0.5 font-bold tracking-widest">CUSTOM ORDER CONFIRMATION</div>
    </div>

    <div class="grid grid-cols-2 gap-2 py-2 border-b border-slate-300">
        <div>
            <div class="text-slate-500">Customer</div>
            <div class="font-bold text-[12px]">{{ $order->customer->name ?? '' }}</div>
            <div>Ph: {{ $order->customer->phone ?? '' }}</div>
            @if($order->customer?->address)<div>{{ $order->customer->address }}</div>@endif
        </div>
        <div class="text-right">
            <div>Order No: <strong class="text-[12px]">{{ $order->order_no }}</strong></div>
            @if($order->old_bill_no)<div>Old bill No: <strong>{{ $order->old_bill_no }}</strong></div>@endif
            <div>Order date: {{ $order->orderDate()->format('d-m-Y') }}</div>
            @if($order->expected_delivery)<div>Delivery by: <strong>{{ $order->expected_delivery->format('d-m-Y') }}</strong></div>@endif
        </div>
    </div>

    <div class="py-2 border-b border-slate-300 flex gap-3">
        <div class="flex-1">
            @if(count($order->itemList()) > 1)
                <div class="text-[13px] font-extrabold">{{ count($order->itemList()) }} items</div>
                @foreach($order->itemList() as $i => $it)
                    <div class="flex justify-between gap-2"><span><b>{{ $i + 1 }}. {{ $it['name'] }}</b>{{ $it['notes'] ? ' — ' . $it['notes'] : '' }}</span><span>{{ (float) ($it['weight'] ?? 0) > 0 ? number_format($it['weight'], 3) . ' g' : '' }}</span></div>
                @endforeach
            @else
                <div class="text-[13px] font-extrabold">{{ $order->title }}</div>
                @if($order->itemList()[0]['notes'])<div>{{ $order->itemList()[0]['notes'] }}</div>@endif
            @endif
            <div class="font-semibold">{{ $order->metal_type }} {{ $order->purity }}</div>
            @if($order->design_notes)
                <div class="mt-1 whitespace-pre-line">{{ \Illuminate\Support\Str::limit($order->design_notes, 300) }}</div>
            @endif
        </div>
        @if($photos)
            <div class="flex gap-1.5 shrink-0">
                @foreach($photos as $i => $p)
                    <img src="{{ route($rp . 'photo', [$order->id, $i]) }}" alt="Design {{ $i + 1 }}" class="w-[20mm] h-[20mm] object-cover border border-slate-400 rounded">
                @endforeach
            </div>
        @endif
    </div>

    <div class="flex items-start gap-3 mt-2">
    <table class="flex-1 border-collapse">
        <tbody>
            <tr class="border-b border-slate-200"><td class="py-1">{{ count($order->itemList()) > 1 ? 'Total approx. weight' : 'Approx. weight' }}</td><td class="py-1 text-right font-semibold">{{ (float) $order->estimated_weight > 0 ? number_format($order->estimated_weight, 3) . ' g' : '—' }}</td></tr>
            <tr class="border-b border-slate-200"><td class="py-1">{{ $order->rateOnDelivery() ? 'Rate / g (today, final at delivery-day rate)' : 'Rate / g (fixed at ordering)' }}</td><td class="py-1 text-right font-semibold">{{ (float) $order->locked_rate > 0 ? $inr($order->locked_rate) : '—' }}</td></tr>
            <tr class="border-b border-slate-200"><td class="py-1">Wastage</td><td class="py-1 text-right font-semibold">{{ $order->wastageFixed() ? ((float) $order->wastage_g > 0 ? number_format($order->wastage_g, 3) . ' g (fixed)' : '—') : ((float) $order->wastage_pct > 0 ? $pct($order->wastage_pct) . '%' : '—') }}</td></tr>
            <tr class="border-b border-slate-200"><td class="py-1">Making charge</td><td class="py-1 text-right font-semibold">{{ (float) $order->making_charge > 0 ? $inr($order->making_charge) . ($order->making_charge_type === 'fixed' ? ' (fixed)' : ' / g') : '—' }}</td></tr>
        </tbody>
    </table>

    <div class="w-[72mm] shrink-0 border-2 border-slate-800 p-2">
        <div class="text-[13px] font-extrabold flex justify-between"><span>Estimated amount</span><span>{{ $inr($order->estimated_amount) }}</span></div>
        @if($paid->isNotEmpty())
            <div class="border-t border-slate-400 my-1"></div>
            @if($older->isNotEmpty())
                <div class="flex justify-between gap-2"><span>{{ $older->count() }} earlier advances</span><span>{{ $inr($older->sum('amount')) }}</span></div>
            @endif
            @foreach($paidRows as $p)
                <div class="flex justify-between gap-2"><span>{{ $p->paid_at->format('d-m-Y') }} · {{ $p->isOldMetal() ? $p->oldMetalShort() : ($methods[$p->method] ?? $p->method) }}<br>{{ $p->receipt_no }}</span><span class="whitespace-nowrap">{{ $inr($p->amount) }}</span></div>
            @endforeach
            <div class="font-extrabold text-[12px] flex justify-between"><span>Advance paid</span><span>{{ $inr($order->advanceTotal()) }}</span></div>
            <div class="border-t border-slate-400 my-1"></div>
            <div class="text-[14px] font-extrabold flex justify-between"><span>Balance (estimate)</span><span>{{ $inr($order->pendingAmount()) }}</span></div>
        @endif
    </div>
    </div>

    <div class="mt-3 border border-slate-400 rounded p-2 text-[10px] leading-snug">
        <div class="font-bold text-[11px] mb-0.5">TERMS &amp; CONDITIONS</div>
        <div>1. The order will be given for work only after <b>70% of the estimated amount</b> is paid as advance.</div>
        @if($order->rateOnDelivery())
            <div>2. The gold / silver rate <b>on the day of delivery</b> will be charged. The rate and amount shown here are today's estimate only.</div>
        @else
            <div>2. The gold / silver rate is <b>fixed at the time of ordering</b>{{ (float) $order->locked_rate > 0 ? ' (' . $inr($order->locked_rate) . '/g)' : '' }} and will not change later, even if the market price goes up or down.</div>
        @endif
        <div>3. Final amount is on the actual weight at delivery. The advance is adjusted in the final bill.</div>
        <div>4. Please bring this confirmation at delivery.</div>
    </div>

    <div class="mt-4 flex items-end justify-between gap-3">
        <div>
            <div class="barcode">{!! \App\Support\Barcode128::svg($order->order_no, 2, 40) !!}</div>
            <div class="font-bold text-center">{{ $order->order_no }}</div>
        </div>
        <div class="text-center">
            <div class="border-t border-slate-800 pt-1 px-2 whitespace-nowrap">Customer signature</div>
        </div>
        <div class="text-center">
            <div class="border-t border-slate-800 pt-1 px-2">For {{ $businessName }}</div>
        </div>
    </div>
    <div class="text-center font-bold mt-3">Thank you!</div>
</div>

<script>
    // A long order is made smaller so it always prints on one A5 page (194mm inside the margins)
    function fitPage() {
        const s = document.querySelector('.sheet'), room = 192 * 96 / 25.4, old = s.style.cssText;
        let k = 1;
        for (let i = 0; i < 12; i++) {
            s.style.cssText = `min-height:0;padding:0;border:0;width:${132 / k}mm`;
            if (s.offsetHeight * k <= room) break;
            k -= 0.04;
        }
        s.style.cssText = old;
        document.getElementById('fit').textContent = k < 1 ? `@media print { .sheet { zoom: ${k}; width: ${132 / k}mm } }` : '';
    }
    window.addEventListener('load', fitPage);
    document.addEventListener('keydown', (e) => {
        if (e.key === 'F2') { e.preventDefault(); document.getElementById('back').click(); }
    });
    @if($autoprint)
        window.addEventListener('load', () => setTimeout(() => window.print(), 400));
    @endif
</script>
</body>
</html>
