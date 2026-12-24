<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Karigar job slip {{ $order->order_no }}</title>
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
        .box { border: 2px solid #000; padding: 4px 5px; margin-top: 4px; }
        .photo { width: 100%; max-height: 70mm; object-fit: contain; margin-top: 4px; filter: grayscale(1) contrast(1.3); }
        @media print {
            body { background: #fff !important; }
            .no-print { display: none !important; }
            .sheet { box-shadow: none !important; margin: 0 !important; padding: 0 !important; }
        }
    </style>
</head>
<body class="bg-slate-200 antialiased">
{{-- For the karigar only: design and making details. No prices, no customer name or number. --}}
@php
    $g = fn ($v) => number_format((float) $v, 3) . ' g';
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.') . '%';
    $photos = (array) $order->photos;
    $touchLabel = $order->purity . ' (' . $pct($order->orderPurityPct()) . ')';
    $moves = $order->metalMoves->where('karigar_id', $slipKarigar->id);
    $issued = $moves->where('type', 'issue');
    $balance = [];
    foreach ($moves as $m) {
        $balance[$m->metal_type] = ($balance[$m->metal_type] ?? 0) + $m->signedFine();
    }
    $samples = $order->samples->where('karigar_id', $slipKarigar->id);
    // This karigar's share of the approx. weight (several karigars on one order)
    $slipWeight = count($slipItems) < count($order->itemList()) ? array_sum(array_map(fn ($it) => (float) ($it['weight'] ?? 0), $slipItems)) : (float) $order->estimated_weight;
@endphp

<div class="no-print sticky top-0 z-10 bg-slate-900 text-white px-4 py-2 flex flex-wrap items-center justify-between gap-2 text-sm">
    <span class="font-semibold">Karigar job slip {{ $order->order_no }} · Thermal 80mm @if(session('success'))<span class="ml-2 text-emerald-300">✓ {{ session('success') }}</span>@endif</span>
    <div class="flex gap-2">
        <button onclick="window.print()" class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-4 py-1.5 rounded-lg">🖨️ Print (Ctrl+P)</button>
        <a href="{{ route($rp . 'jobslip', [$order->id, 'size' => 'a5', 'karigar' => $slipKarigar->id]) }}" class="bg-white/10 hover:bg-white/20 px-4 py-1.5 rounded-lg font-semibold">📄 A5 sheet</a>
        @include('orders._karigar_whatsapp', ['karigar' => $slipKarigar, 'class' => 'px-4 py-1.5 rounded-lg'])
        <a href="{{ $backUrl }}#karigar" id="back" class="bg-white/10 hover:bg-white/20 px-4 py-1.5 rounded-lg font-semibold">← Order (F2)</a>
    </div>
</div>

<div class="sheet mx-auto my-6 bg-white shadow-lg p-3">
    <div style="text-align: center"><b class="big">KARIGAR JOB SLIP</b></div>
    <div style="text-align: center" class="big">{{ $order->order_no }}</div>
    <div class="dash"></div>

    <div class="row"><span>Karigar</span><b>{{ $slipKarigar->name }}</b></div>
    @if($slipKarigar->phone)<div class="row"><span>Mobile</span><span>{{ $slipKarigar->phone }}</span></div>@endif
    @if($slipKarigar->specialization)<div class="row"><span>Work</span><span>{{ $slipKarigar->specialization }}</span></div>@endif
    <div class="row"><span>Given on</span><span>{{ ($order->assigned_at ?? now())->format('d-m-Y') }}</span></div>
    @if($order->expected_delivery)<div class="row"><span>Needed by</span><b>{{ $order->expected_delivery->format('d-m-Y') }}</b></div>@endif
    <div class="dash"></div>

    @foreach($slipItems as $i => $it)
        <div class="row"><b class="big">{{ count($order->itemList()) > 1 ? ($i + 1) . '. ' : '' }}{{ $it['name'] }}</b><b>{{ (float) ($it['weight'] ?? 0) > 0 && count($order->itemList()) > 1 ? $g($it['weight']) : '' }}</b></div>
        @if($it['notes'])<div>{{ $it['notes'] }}</div>@endif
    @endforeach
    @if($order->design_notes)
        <div style="white-space: pre-line">{{ $order->design_notes }}</div>
    @endif
    @foreach($photos as $i => $p)
        <img src="{{ route($rp . 'photo', [$order->id, $i]) }}" alt="Design {{ $i + 1 }}" class="photo">
    @endforeach

    <div class="box">
        <div class="row"><span>Metal</span><b>{{ $order->metal_type }} {{ $touchLabel }}</b></div>
        @if($slipWeight > 0)
            <div class="row"><span>Approx. weight</span><b>{{ $g($slipWeight) }}</b></div>
        @endif
        @if($order->stone_details)
            <div class="row"><span>Stones</span><span style="white-space: pre-line">{{ $order->stone_details }}</span></div>
        @endif
    </div>

    @if($samples->isNotEmpty())
        <div class="box">
            <div><b>Sample given (return with piece)</b></div>
            @foreach($samples as $sm)
                <div class="row"><span>{{ $sm->description }}{{ $sm->notes ? ' — ' . $sm->notes : '' }}</span><span style="white-space: nowrap">{{ $sm->weight ? $g($sm->weight) : '' }}{{ $sm->returned_at ? ' (back)' : '' }}</span></div>
            @endforeach
        </div>
    @endif

    <div class="box">
        <div><b>Metal given</b></div>
        @forelse($issued as $m)
            <div class="row"><span>{{ $m->moved_at->format('d-m') }} {{ $m->voucher_no }} · {{ $g($m->weight) }} @ {{ $pct($m->purity_pct) }}</span><span>fine {{ $g($m->fine_weight) }}</span></div>
        @empty
            <div>Metal not given yet — will be given later.</div>
        @endforelse
        @foreach($balance as $mt => $fine)
            @if(abs($fine) > 0.0005)
                <div class="row" style="border-top: 1px solid #000; margin-top: 2px; padding-top: 2px">
                    <span>{{ $fine > 0 ? 'Fine ' . $mt . ' with karigar' : 'Fine ' . $mt . ' to give karigar' }}</span>
                    <b>{{ $g(abs($fine)) }}{{ $mt === $order->metal_type ? ' = ' . $g($order->inOrderPurity(abs($fine))) . ' ' . $order->purity : '' }}</b>
                </div>
            @endif
        @endforeach
        @foreach($karigarTotal as $mt => $fine)
            @if(abs($fine) > 0.0005)
                <div class="row" style="border-top: 1px solid #000; margin-top: 2px; padding-top: 2px">
                    <span>{{ $fine > 0 ? 'TOTAL fine ' . $mt . ' with karigar' : 'TOTAL fine ' . $mt . ' to give' }} (all orders)</span>
                    <b>{{ $g(abs($fine)) }}{{ $mt === $order->metal_type ? ' = ' . $g($order->inOrderPurity(abs($fine))) . ' ' . $order->purity : '' }}</b>
                </div>
            @endif
        @endforeach
    </div>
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
