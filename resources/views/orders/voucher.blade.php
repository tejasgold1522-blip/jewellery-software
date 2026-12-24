<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $move->voucher_no }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: 80mm auto; margin: 2mm; }
        .sheet { width: 72mm; font-family: Arial, Helvetica, sans-serif; font-size: 12px; line-height: 1.3; font-weight: 600; color: #000; }
        .sheet * { color: #000 !important; }
        .sheet b, .sheet .big { font-weight: 800; }
        .sheet .big { font-size: 15px; }
        .dash { border-top: 1.5px dashed #000; margin: 4px 0; }
        .row { display: flex; justify-content: space-between; gap: 6px; }
        .row > :last-child { text-align: right; }
        .box { border: 2px solid #000; padding: 4px 5px; margin-top: 4px; }
        @media print {
            body { background: #fff !important; }
            .no-print { display: none !important; }
            .sheet { box-shadow: none !important; margin: 0 !important; padding: 0 !important; }
        }
    </style>
</head>
<body class="bg-slate-200 antialiased">
@php
    $g = fn ($v) => number_format((float) $v, 3) . ' g';
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.') . '%';
    $title = ['issue' => 'METAL ISSUE TO KARIGAR', 'return' => 'METAL RETURNED BY KARIGAR', 'receive' => 'FINISHED PIECE RECEIVED'][$move->type];
    // Balance as it stood right after this voucher (reprints show the same figure)
    $balance = 0.0;
    foreach ($order->metalMoves as $mv) {
        if ($mv->metal_type === $move->metal_type) {
            $balance = round($balance + $mv->signedFine(), 7);
        }
        if ($mv->id === $move->id) {
            break;
        }
    }
    $sameMetal = $move->metal_type === $order->metal_type;
    $touchLabel = $order->purity . ' (' . $pct($order->orderPurityPct()) . ')';
@endphp

<div class="no-print sticky top-0 z-10 bg-slate-900 text-white px-4 py-2 flex flex-wrap items-center justify-between gap-2 text-sm">
    <span class="font-semibold">Karigar voucher {{ $move->voucher_no }} · Thermal 80mm</span>
    <div class="flex gap-2">
        <button onclick="window.print()" class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-4 py-1.5 rounded-lg">🖨️ Print (Ctrl+P)</button>
        <a href="{{ route($rp . 'jobslip', $order->id) }}" class="bg-violet-600 hover:bg-violet-700 px-4 py-1.5 rounded-lg font-semibold">📄 Job slip with design</a>
        <a href="{{ $backUrl }}#karigar" id="back" class="bg-white/10 hover:bg-white/20 px-4 py-1.5 rounded-lg font-semibold">← Order (F2)</a>
    </div>
</div>

<div class="sheet mx-auto my-6 bg-white shadow-lg p-3">
    <div style="text-align: center"><b class="big">{{ $title }}</b></div>
    <div class="dash"></div>
    <div class="row"><span>Voucher</span><b>{{ $move->voucher_no }}</b></div>
    <div class="row"><span>Date</span><span>{{ $move->moved_at->format('d-m-Y h:i A') }}</span></div>
    <div class="row"><span>Karigar</span><b>{{ $move->karigar->name ?? '' }}</b></div>
    @if($move->karigar?->phone)<div class="row"><span>Mobile</span><span>{{ $move->karigar->phone }}</span></div>@endif
    <div class="row"><span>Order</span><span>{{ $order->order_no }}</span></div>
    <div class="dash"></div>
    <div><b>{{ $order->title }}</b> ({{ $order->metal_type }} {{ $touchLabel }})</div>
    @if($move->type === 'issue')
        @if($order->photos)
            <img src="{{ route($rp . 'photo', [$order->id, array_key_first((array) $order->photos)]) }}" alt="Design" style="width: 100%; max-height: 60mm; object-fit: contain; margin: 3px 0; filter: grayscale(1) contrast(1.3)">
            @if(count((array) $order->photos) > 1)<div style="font-size: 10px">+ {{ count((array) $order->photos) - 1 }} more photo(s) on the job slip</div>@endif
        @endif
        @if($order->design_notes)
            <div style="white-space: pre-line; font-size: 11px">{{ $order->design_notes }}</div>
        @endif
        @if((float) $order->estimated_weight > 0)
            <div class="row"><span>Approx. weight</span><b>{{ $g($order->estimated_weight) }}</b></div>
        @endif
        @if($order->stone_details)
            <div class="row"><span>Stones</span><span style="white-space: pre-line">{{ $order->stone_details }}</span></div>
        @endif
        @php($samplesOut = $order->samples->where('karigar_id', $move->karigar_id)->whereNull('returned_at'))
        @if($samplesOut->isNotEmpty())
            <div class="row"><span>Sample given</span><span>{{ $samplesOut->map(fn ($s) => $s->description . ($s->weight ? ' ' . $g($s->weight) : ''))->implode(', ') }}</span></div>
        @endif
        @if($order->expected_delivery)
            <div class="row"><span>Needed by</span><b>{{ $order->expected_delivery->format('d-m-Y') }}</b></div>
        @endif
    @endif

    <div class="box">
        <div class="row"><span>Metal</span><b>{{ $move->metal_type }}{{ $move->form ? ' · ' . $move->form : '' }}</b></div>
        <div class="row"><span>{{ $move->type === 'receive' ? 'Gross weight' : 'Weight' }}</span><b>{{ $g($move->weight) }}</b></div>
        @if((float) $move->stone_weight > 0)
            <div class="row"><span>Less stone</span><span>{{ $g($move->stone_weight) }}</span></div>
            <div class="row"><span>Net weight</span><span>{{ $g($move->weight - $move->stone_weight) }}</span></div>
        @endif
        <div class="row"><span>Purity</span><b>{{ $pct($move->purity_pct) }}</b></div>
        <div class="row big"><span>FINE</span><span>{{ $g($move->fine_weight) }}</span></div>
        @if($sameMetal)
            <div class="row big"><span>= {{ $touchLabel }}</span><span>{{ $g($order->inOrderPurity($move->exactFine())) }}</span></div>
        @endif
        @if((float) $move->wastage_fine > 0)
            <div class="row"><span>{{ (float) $move->wastage_pct > 0 ? 'Wastage ' . $pct($move->wastage_pct) : 'Wastage (fixed ' . $g((float) $move->purity_pct > 0 ? $move->wastage_fine * 100 / $move->purity_pct : $move->wastage_fine) . ' @ ' . (float) $move->purity_pct . '%)' }}</span><span>{{ $g($move->wastage_fine) }}</span></div>
        @endif
        @if((float) $move->labour_charge > 0)
            <div class="row"><span>Labour</span><span>₹{{ \App\Support\Inr::format((float) $move->labour_charge, 2) }}</span></div>
        @endif
    </div>
    <div class="box">
        <div class="row"><span>{{ $balance >= 0 ? 'Fine ' . $move->metal_type . ' with karigar' : 'Fine to give karigar' }}</span><b>{{ $g(abs($balance) <= 0.0005 ? 0 : abs($balance)) }}</b></div>
        @if($sameMetal)
            <div class="row"><span>= {{ $touchLabel }}</span><b>{{ $g($order->inOrderPurity(abs($balance) <= 0.0005 ? 0 : abs($balance))) }}</b></div>
        @endif
        <div style="font-size: 10px">for this order, after this voucher</div>
        <div class="row" style="border-top: 1px solid #000; margin-top: 3px; padding-top: 3px"><span>{{ $karigarTotal >= 0 ? 'TOTAL fine ' . $move->metal_type . ' with karigar' : 'TOTAL fine ' . $move->metal_type . ' to give' }}</span><b>{{ $g(abs($karigarTotal)) }}</b></div>
        @if($sameMetal)
            <div class="row"><span>= {{ $touchLabel }}</span><b>{{ $g($order->inOrderPurity(abs($karigarTotal))) }}</b></div>
        @endif
        <div style="font-size: 10px">all orders, after this voucher</div>
    </div>
    @if($move->notes)<div style="font-size: 11px; margin-top: 3px">Note: {{ $move->notes }}</div>@endif

    <div style="height: 34px"></div>
    <div class="row" style="font-size: 11px"><span style="border-top: 1px solid #000; padding-top: 2px">Karigar sign</span><span style="border-top: 1px solid #000; padding-top: 2px">Shop sign</span></div>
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
