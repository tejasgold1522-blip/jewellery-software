<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Karigar balance {{ $one ? $rows[0]['karigar']->name : 'all' }}</title>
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
        .row > :last-child { text-align: right; white-space: nowrap; }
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
    $g = fn ($v) => number_format(abs((float) $v), 3) . ' g';
    $label = fn ($mt, $v) => $v < -0.0005 ? "Fine {$mt} owed to karigar" : "Fine {$mt} with karigar";
@endphp

<div class="no-print sticky top-0 z-10 bg-slate-900 text-white px-4 py-2 flex flex-wrap items-center justify-between gap-2 text-sm">
    <span class="font-semibold">Karigar balance · Thermal 80mm</span>
    <div class="flex gap-2">
        <button onclick="window.print()" class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-4 py-1.5 rounded-lg">🖨️ Print (Ctrl+P)</button>
        <a href="{{ $backUrl }}" id="back" class="bg-white/10 hover:bg-white/20 px-4 py-1.5 rounded-lg font-semibold">← Karigars (F2)</a>
    </div>
</div>

<div class="sheet mx-auto my-6 bg-white shadow-lg p-3">
    <div style="text-align: center" class="big">KARIGAR BALANCE</div>
    <div style="text-align: center">{{ now()->format('d-m-Y') }}</div>

    @foreach($rows as $r)
        <div class="dash"></div>
        <div class="big">{{ $r['karigar']->name }}</div>
        @if($one && $r['karigar']->phone)<div>Mobile {{ $r['karigar']->phone }}</div>@endif

        @if($one && $r['work'])
            <div class="dash"></div>
            <div><b>Orders with karigar</b></div>
            @foreach($r['work'] as $w)
                <div style="margin-top: 3px">
                    <div class="row"><b>{{ $w['order']->order_no }}</b><span>{{ $w['weight'] > 0 ? $g($w['weight']) . ' ' . $w['order']->purity : 'weight not entered' }}</span></div>
                    <div class="row"><span>{{ $w['names'] }}</span><span>{{ $w['weight'] > 0 ? 'fine ' . $g($w['fine']) : '' }}</span></div>
                </div>
            @endforeach
        @endif

        @if($one && $r['balances'])
            <div class="dash"></div>
            <div><b>Fine metal by order</b></div>
            @foreach($r['balances'] as $b)
                <div class="row"><span>{{ $b['order']->order_no }} {{ $b['metal'] }} {{ $b['fine'] < 0 ? 'owed' : 'with karigar' }}</span><span>{{ $g($b['fine']) }}</span></div>
            @endforeach
        @endif

        <div class="{{ $one ? 'box' : '' }}">
            @foreach(['Gold' => $r['gold'], 'Silver' => $r['silver']] as $mt => $fine)
                @php $t = $r['totals'][$mt]; @endphp
                @if($mt === 'Gold' || $t['count'] || abs($fine) > 0.0005)
                    <div class="row"><span>{{ $mt }} orders ({{ $t['count'] }})</span><b>{{ $g($t['weight']) }}</b></div>
                    <div class="row"><span>Orders in fine {{ $mt }}</span><b>{{ $g($t['fine']) }}</b></div>
                    <div class="row"><b>{{ $label($mt, $fine) }}</b><b class="{{ $one ? 'big' : '' }}">{{ $g($fine) }}</b></div>
                    <div class="row"><b>{{ $r['give'][$mt] < 0 ? 'EXTRA WITH KARIGAR' : 'ACTUAL TO GIVE' }}</b><b class="{{ $one ? 'big' : '' }}">{{ $g($r['give'][$mt]) }}</b></div>
                    @if($mt === 'Gold' && $r['give'][$mt] != 0)<div class="row"><span>= in 22K</span><b>{{ $g($r['give'][$mt] / 0.916) }}</b></div>@endif
                @endif
            @endforeach
        </div>
    @endforeach

    @if(!$one)
        <div class="box">
            <div><b>TOTAL</b></div>
            @foreach($totals as $mt => $t)
                @if($mt === 'Gold' || $t['count'] || $t['with'] > 0 || $t['give'] > 0)
                    <div class="row"><span>{{ $mt }} orders ({{ $t['count'] }})</span><b>{{ $g($t['weight']) }}</b></div>
                    <div class="row"><span>Orders in fine {{ $mt }}</span><b>{{ $g($t['fine']) }}</b></div>
                    <div class="row"><b>Fine {{ $mt }} with karigars</b><b>{{ $g($t['with']) }}</b></div>
                    @if($t['give'] > 0)<div class="row"><b>Fine {{ $mt }} owed</b><b>{{ $g($t['give']) }}</b></div>@endif
                    <div class="row"><b>{{ $t['toGive'] < 0 ? 'EXTRA WITH KARIGAR' : 'ACTUAL TO GIVE' }}</b><b class="big">{{ $g($t['toGive']) }}</b></div>
                    @if($mt === 'Gold' && $t['toGive'] != 0)<div class="row"><span>= in 22K</span><b>{{ $g($t['toGive'] / 0.916) }}</b></div>@endif
                    @if($t['extra'] > 0)<div class="row"><span>Extra with some karigars</span><b>{{ $g($t['extra']) }}</b></div>@endif
                @endif
            @endforeach
        </div>
    @endif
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
