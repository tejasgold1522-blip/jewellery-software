<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Final estimate {{ $order->order_no }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: 80mm auto; margin: 2mm; }
        /* Thermal heads can't print grey: everything solid black and heavy */
        .sheet { width: 72mm; font-family: Arial, Helvetica, sans-serif; font-size: 12px; line-height: 1.3; font-weight: 600; color: #000; }
        .sheet * { color: #000 !important; }
        .sheet b, .sheet .big { font-weight: 800; }
        .sheet .big { font-size: 15px; }
        .dash { border-top: 1.5px dashed #000; margin: 4px 0; }
        .row { display: flex; justify-content: space-between; gap: 6px; }
        .row > :last-child { text-align: right; }
        @media print {
            body { background: #fff !important; }
            .no-print { display: none !important; }
            .sheet { box-shadow: none !important; margin: 0 !important; padding: 0 !important; }
        }
    </style>
</head>
<body class="bg-slate-200 antialiased">
@php
    $inr = fn ($v) => '₹' . \App\Support\Inr::format((float) $v, 2);
    $g = fn ($v) => \App\Support\Inr::format((float) $v, 3) . ' g';
    $calc = $draft['calc'];
    $input = $draft['input'];
    $gst = $calc['cgst_amount'] + $calc['sgst_amount'] + $calc['igst_amount'];
    $advance = $order->advanceTotal();
    $fixedWastage = ($input['wastage_type'] ?? 'pct') === 'fixed';
@endphp

<div class="no-print sticky top-0 z-10 bg-slate-900 text-white px-4 py-2 flex flex-wrap items-center justify-between gap-2 text-sm">
    <span class="font-semibold">Final estimate · Thermal 80mm · order not delivered yet</span>
    <div class="flex gap-2">
        <button onclick="window.print()" class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-4 py-1.5 rounded-lg">🖨️ Print (Ctrl+P)</button>
        <a href="{{ $backUrl }}" id="back" class="bg-white/10 hover:bg-white/20 px-4 py-1.5 rounded-lg font-semibold">← Order (F2)</a>
    </div>
</div>

<div class="sheet mx-auto my-6 bg-white shadow-lg p-3">
    <div style="text-align: center" class="big">ESTIMATE</div>
    <div class="dash"></div>
    <div class="row"><span>Order No</span><b>{{ $order->order_no }}</b></div>
    <div class="row"><span>Date</span><span>{{ \Illuminate\Support\Carbon::parse($draft['date'])->format('d-m-Y') }}</span></div>
    <div class="row"><span>Name</span><span>{{ $order->customer->name ?? '' }}</span></div>
    <div class="row"><span>Mobile</span><span>{{ $order->customer->phone ?? '' }}</span></div>
    <div class="dash"></div>

    @foreach($calc['items'] as $i => $it)
        <div class="row"><b>{{ $i + 1 }}. {{ $draft['names'][$i] ?? '' }}</b><span>{{ $order->purity }}</span></div>
        @if($it['stone_weight'] > 0)
            <div class="row"><span>Gross {{ $g($it['gross_weight']) }}</span><span>Stone {{ $g($it['stone_weight']) }}</span></div>
        @endif
        <div class="row"><span>{{ $g($it['net_weight']) }} x {{ $inr($it['metal_rate']) }}</span><span>{{ $inr($it['metal_value']) }}</span></div>
        @if($it['wastage_value'] > 0)
            <div class="row"><span>Wastage {{ $fixedWastage ? '' : (float) $it['wastage_pct'] . '% ' }}({{ $g($it['wastage_weight']) }})</span><span>{{ $inr($it['wastage_value']) }}</span></div>
        @endif
        @if($it['making_charge_amount'] > 0)
            <div class="row"><span>Making{{ $it['making_charge_type'] === 'per_gram' ? ' @' . $inr($it['making_charge_rate']) . '/g' : '' }}</span><span>{{ $inr($it['making_charge_amount']) }}</span></div>
        @endif
    @endforeach

    <div class="dash"></div>
    @if($calc['discount_amount'] > 0)
        <div class="row"><span>Discount</span><span>- {{ $inr($calc['discount_amount']) }}</span></div>
    @endif
    @if($gst > 0)
        <div class="row"><span>GST 3%</span><span>{{ $inr($gst) }}</span></div>
    @endif
    @if(abs($calc['round_off']) > 0)
        <div class="row"><span>Round off</span><span>{{ $inr($calc['round_off']) }}</span></div>
    @endif
    <div class="row"><b>Total</b><b>{{ $inr($calc['grand_total']) }}</b></div>
    @if($advance > 0)
        <div class="row"><span>Less advance</span><span>- {{ $inr($advance) }}</span></div>
    @endif
    <div class="dash"></div>
    <div class="row big"><span>TO PAY</span><span>{{ $inr(max(0, $calc['grand_total'] - $advance)) }}</span></div>
    <div class="dash"></div>
    <div style="text-align: center; font-size: 11px">
        @if($gst > 0)<div>Tax invoice will be given at delivery.</div>@endif
        <b>Thank you!</b>
    </div>
</div>

<script>
    document.addEventListener('keydown', (e) => {
        if (e.key === 'F2') { e.preventDefault(); document.getElementById('back').click(); }
    });
    @if($autoprint)
        window.addEventListener('load', () => setTimeout(() => window.print(), 300));
    @endif
</script>
</body>
</html>
