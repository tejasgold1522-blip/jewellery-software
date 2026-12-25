<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    {{-- The browser offers this title as the PDF file name --}}
    <title>Karigar ledger {{ $karigar->name }} {{ ($to ?? now())->format('d-m-Y') }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4 portrait; margin: 10mm; }
        .sheet { width: 190mm; font-size: 11px; line-height: 1.35; color: #000; }
        .ledger { width: 100%; border-collapse: collapse; }
        .ledger th, .ledger td { border: 1px solid #94a3b8; padding: 3px 5px; vertical-align: top; }
        .ledger th { background: #f1f5f9; text-align: left; font-size: 10px; }
        .ledger .n { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .ledger thead { display: table-header-group; }
        .ledger tr { break-inside: avoid; }
        .total td { font-weight: 800; background: #f8fafc; }
        .summary { break-inside: avoid; }
        @media print {
            body { background: #fff !important; }
            .no-print { display: none !important; }
            .sheet { width: auto; box-shadow: none !important; margin: 0 !important; padding: 0 !important; }
        }
    </style>
</head>
<body class="bg-slate-200 antialiased">
@php
    $g = fn ($v) => number_format(abs((float) $v), 3) . ' g';
    $n = fn ($v) => (float) $v > 0 ? number_format((float) $v, 3) : '';
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.') . '%';
    $signed = fn ($v) => ($v < 0 ? '−' : '') . number_format(abs((float) $v), 3);
    $as22 = fn ($metal, $v) => $metal === 'Gold' && $v != 0 ? ' = ' . $g($v / 0.916) . ' of 22K' : '';
    $period = array_filter(['from' => $from?->toDateString(), 'to' => $to?->toDateString()]);
@endphp

<div class="no-print sticky top-0 z-10 bg-slate-900 text-white px-4 py-2 flex flex-wrap items-center justify-between gap-2 text-sm">
    <form method="GET" class="flex flex-wrap items-center gap-2">
        <b>{{ $karigar->name }} ledger</b>
        <label>From <input type="date" name="from" value="{{ $from?->toDateString() }}" class="rounded px-2 py-1 bg-white text-slate-900"></label>
        <label>To <input type="date" name="to" value="{{ $to?->toDateString() }}" class="rounded px-2 py-1 bg-white text-slate-900"></label>
        <button class="bg-white/20 hover:bg-white/30 px-3 py-1.5 rounded-lg font-semibold">Show</button>
        @if($period)<a href="{{ route($rp . 'karigars.ledger', $karigar->id) }}" class="underline">All dates</a>@endif
        @error('to')<span class="text-rose-300">{{ $message }}</span>@enderror
    </form>
    <div class="flex flex-wrap gap-2">
        <a href="{{ route($rp . 'karigars.ledger', ['karigar' => $karigar->id, 'download' => 1] + $period) }}" class="bg-emerald-600 hover:bg-emerald-700 font-bold px-4 py-1.5 rounded-lg">⬇ Download Excel</a>
        <button onclick="window.print()" title="To save a PDF, choose Save as PDF as the printer" class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-4 py-1.5 rounded-lg">🖨️ Print / Save as PDF</button>
        <a href="{{ $backUrl }}" id="back" class="bg-white/10 hover:bg-white/20 px-4 py-1.5 rounded-lg font-semibold">← Karigars (F2)</a>
    </div>
</div>

<div class="sheet mx-auto my-6 bg-white shadow-lg p-6">
    <div class="flex justify-between border-b-2 border-slate-800 pb-2">
        <div>
            <div class="text-base font-extrabold">{{ strtoupper($businessName) }}</div>
            <div class="text-[13px] font-bold">KARIGAR METAL LEDGER</div>
        </div>
        <div class="text-right">
            <div class="text-[14px] font-extrabold">{{ $karigar->name }}</div>
            @if($karigar->phone)<div>Mob: {{ $karigar->phone }}</div>@endif
            <div>{{ $from ? $from->format('d-m-Y') : 'Beginning' }} to {{ ($to ?? now())->format('d-m-Y') }}</div>
        </div>
    </div>

    @foreach($ledger as $metal => $s)
        <div class="mt-4 mb-1 text-[13px] font-extrabold">{{ $metal }}</div>
        <table class="ledger">
            <thead><tr><th>Date</th><th>Voucher</th><th>Order</th><th>Details</th><th class="n">Weight g</th><th class="n">Purity</th><th class="n">Given fine</th><th class="n">Taken fine</th><th class="n">Wastage fine</th><th class="n">Balance fine</th></tr></thead>
            <tbody>
                <tr><td colspan="9"><b>Opening balance</b></td><td class="n"><b>{{ $signed($s['opening']) }}</b></td></tr>
                @forelse($s['rows'] as $r)
                    <tr>
                        <td class="whitespace-nowrap">{{ $r['move']->moved_at->format('d-m-Y') }}</td>
                        <td class="whitespace-nowrap">{{ $r['move']->voucher_no }}</td>
                        <td class="whitespace-nowrap">{{ $r['move']->order->order_no }}</td>
                        <td>{{ $r['details'] }}</td>
                        <td class="n">{{ number_format((float) $r['move']->weight, 3) }}</td>
                        <td class="n">{{ $pct($r['move']->purity_pct) }}</td>
                        <td class="n">{{ $n($r['given']) }}</td>
                        <td class="n">{{ $n($r['taken']) }}</td>
                        <td class="n">{{ $n($r['wastage']) }}</td>
                        <td class="n"><b>{{ $signed($r['balance']) }}</b></td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center">No {{ strtolower($metal) }} given or taken in this period.</td></tr>
                @endforelse
                <tr class="total"><td colspan="6">Total</td><td class="n">{{ number_format($s['given'], 3) }}</td><td class="n">{{ number_format($s['taken'], 3) }}</td><td class="n">{{ number_format($s['wastage'], 3) }}</td><td class="n">{{ $signed($s['closing']) }}</td></tr>
            </tbody>
        </table>

        <div class="summary mt-2 ml-auto w-[105mm] border-2 border-slate-800 rounded p-2 text-[12px]">
            <div class="flex justify-between"><span>{{ $s['closing'] < 0 ? "Fine {$metal} owed to karigar" : "Fine {$metal} with karigar" }}</span><b>{{ $g($s['closing']) }}</b></div>
            @if($current)
                @php($give = $row['give'][$metal])
                <div class="flex justify-between"><span>Fine needed for orders in hand ({{ $row['totals'][$metal]['count'] }})</span><b>{{ $g($row['totals'][$metal]['fine']) }}</b></div>
                <div class="flex justify-between border-t border-slate-800 mt-1 pt-1 text-[13px] font-extrabold"><span>{{ $give < 0 ? 'Extra with karigar' : 'Actual fine to give' }}</span><span>{{ $g($give) }}</span></div>
                @if($as22($metal, $give))<div class="text-right font-semibold">{{ $as22($metal, $give) }}</div>@endif
            @endif
        </div>
    @endforeach

    @if($current && $row['work'])
        <div class="mt-4 mb-1 text-[13px] font-extrabold">Orders in hand</div>
        <table class="ledger">
            <thead><tr><th>Order</th><th>Item</th><th>Metal</th><th class="n">Approx. weight g</th><th class="n">Fine needed g</th></tr></thead>
            <tbody>
                @foreach($row['work'] as $w)
                    <tr><td class="whitespace-nowrap">{{ $w['order']->order_no }}</td><td>{{ $w['names'] }}</td><td>{{ $w['order']->metal_type }} {{ $w['order']->purity }}</td><td class="n">{{ $w['weight'] > 0 ? number_format($w['weight'], 3) : 'not entered' }}</td><td class="n">{{ $n($w['fine']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="mt-3 text-[10px]">Fine = weight × purity. Balance: plus means our metal is with the karigar, minus (−) means metal is owed to the karigar.</div>
    <div class="summary mt-12 flex justify-between"><span class="border-t border-slate-800 pt-1 px-4">Karigar sign</span><span class="border-t border-slate-800 pt-1 px-4">Shop sign</span></div>
</div>

<script>
    document.addEventListener('keydown', (e) => {
        if (e.key === 'F2') { e.preventDefault(); document.getElementById('back').click(); }
    });
</script>
</body>
</html>
