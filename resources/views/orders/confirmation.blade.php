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
        .barcode svg { height: 40px; width: 60mm; }
        @media print {
            body { background: #fff !important; }
            .no-print { display: none !important; }
            .sheet { box-shadow: none !important; border: 0 !important; margin: 0 !important; padding: 0 !important; }
        }
    </style>
</head>
<body class="bg-slate-200 text-slate-900 antialiased">
@php
    $inr = fn ($v) => '₹' . \App\Support\Inr::format((float) $v, 2);
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $advance = $order->advanceTotal();
    $branch = $order->branch ?? \App\Models\Branch::main();
    $lastPayment = $order->payments->sortByDesc('id')->first();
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
            <div>Order date: {{ $order->created_at->format('d-m-Y') }}</div>
            @if($order->expected_delivery)<div>Delivery by: <strong>{{ $order->expected_delivery->format('d-m-Y') }}</strong></div>@endif
        </div>
    </div>

    <div class="py-2 border-b border-slate-300 flex gap-3">
        <div class="flex-1">
            <div class="text-[13px] font-extrabold">{{ $order->title }}</div>
            <div class="font-semibold">{{ $order->metal_type }} {{ $order->purity }}</div>
            @if($order->design_notes)
                <div class="mt-1 whitespace-pre-line">{{ \Illuminate\Support\Str::limit($order->design_notes, 600) }}</div>
            @endif
        </div>
        @if($photos)
            <div class="flex gap-1.5 shrink-0">
                @foreach($photos as $i => $p)
                    <img src="{{ route($rp . 'photo', [$order->id, $i]) }}" alt="Design {{ $i + 1 }}" class="w-[26mm] h-[26mm] object-cover border border-slate-400 rounded">
                @endforeach
            </div>
        @endif
    </div>

    <table class="w-full mt-2 border-collapse">
        <tbody>
            <tr class="border-b border-slate-200"><td class="py-1">Approx. weight</td><td class="py-1 text-right font-semibold">{{ (float) $order->estimated_weight > 0 ? number_format($order->estimated_weight, 3) . ' g' : '—' }}</td></tr>
            <tr class="border-b border-slate-200"><td class="py-1">Rate / g (fixed at ordering)</td><td class="py-1 text-right font-semibold">{{ (float) $order->locked_rate > 0 ? $inr($order->locked_rate) : '—' }}</td></tr>
            <tr class="border-b border-slate-200"><td class="py-1">Wastage</td><td class="py-1 text-right font-semibold">{{ (float) $order->wastage_pct > 0 ? $pct($order->wastage_pct) . '%' : '—' }}</td></tr>
            <tr class="border-b border-slate-200"><td class="py-1">Making charge</td><td class="py-1 text-right font-semibold">{{ (float) $order->making_charge > 0 ? $inr($order->making_charge) . ($order->making_charge_type === 'fixed' ? ' (fixed)' : ' / g') : '—' }}</td></tr>
        </tbody>
    </table>

    <div class="mt-2 ml-auto w-[70mm] border-2 border-slate-800 p-2 space-y-0.5 text-[12px]">
        <div class="flex justify-between"><span>Estimated amount</span><b>{{ $inr($order->estimated_amount) }}</b></div>
        <div class="flex justify-between"><span>Advance paid</span><b>{{ $inr($advance) }}</b></div>
        <div class="flex justify-between border-t border-slate-800 pt-0.5 text-[14px] font-extrabold"><span>BALANCE</span><span>{{ $inr($order->pendingAmount()) }}</span></div>
        @php($needed = round((float) $order->estimated_amount * 0.7, 2))
        <div class="text-[10px] text-slate-600">70% advance = {{ $inr($needed) }}{{ $advance + 0.005 >= $needed ? ' · received' : ' · ' . $inr($needed - $advance) . ' more needed to start work' }}</div>
    </div>

    @if($order->payments->isNotEmpty())
        <table class="w-full mt-2 border-collapse text-[10px]">
            <thead><tr class="border-y border-slate-800 uppercase"><th class="py-0.5 text-left">Advance receipt</th><th class="py-0.5 text-left">Date</th><th class="py-0.5 text-left">Mode</th><th class="py-0.5 text-right">Amount</th></tr></thead>
            <tbody>
                @foreach($order->payments->sortBy('id') as $p)
                    <tr class="border-b border-slate-200"><td class="py-0.5">{{ $p->receipt_no }}</td><td>{{ $p->paid_at->format('d-m-Y') }}</td><td>{{ $methods[$p->method] ?? $p->method }}{{ $p->reference ? ' · ' . $p->reference : '' }}</td><td class="text-right">{{ $inr($p->amount) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="mt-3 border border-slate-400 rounded p-2 text-[10px] leading-snug">
        <div class="font-bold text-[11px] mb-0.5">TERMS &amp; CONDITIONS</div>
        <div>1. The order will be given for work only after <b>70% of the estimated amount</b> is paid as advance.</div>
        <div>2. The gold / silver rate is <b>fixed at the time of ordering</b>{{ (float) $order->locked_rate > 0 ? ' (' . $inr($order->locked_rate) . '/g)' : '' }} and will not change later, even if the market price goes up or down.</div>
        <div>3. Final amount is on the actual weight at delivery. The advance is adjusted in the final bill.</div>
        <div>4. Please bring this confirmation at delivery.</div>
    </div>

    <div class="mt-6 flex items-end justify-between">
        <div>
            <div class="barcode">{!! \App\Support\Barcode128::svg($order->order_no, 2, 40) !!}</div>
            <div class="font-bold text-center">{{ $order->order_no }}</div>
        </div>
        <div class="text-center">
            <div class="border-t border-slate-800 pt-1 px-4">Customer signature</div>
        </div>
        <div class="text-center">
            <div class="border-t border-slate-800 pt-1 px-4">For {{ $businessName }}</div>
        </div>
    </div>
    <div class="text-center font-bold mt-3">Thank you!</div>
</div>

<script>
    document.addEventListener('keydown', (e) => {
        if (e.key === 'F2') { e.preventDefault(); document.getElementById('back').click(); }
    });
    @if($autoprint)
        window.addEventListener('load', () => setTimeout(() => window.print(), 400));
    @endif
</script>
</body>
</html>
