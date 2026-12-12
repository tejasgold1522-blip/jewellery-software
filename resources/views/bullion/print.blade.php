<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $mode === 'voucher' ? 'Bullion ' . ($entries->first()->voucher_no ?? '') : 'Bullion statement' }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: 80mm auto; margin: 2mm; }
        /* Thermal heads can't print grey: everything solid black and heavy */
        .sheet { width: 72mm; font-family: Arial, Helvetica, sans-serif; font-size: 12px; line-height: 1.3; font-weight: 600; color: #000; }
        .sheet * { color: #000 !important; }
        .sheet b, .sheet .big { font-weight: 800; }
        .sheet .big { font-size: 14px; }
        .dash { border-top: 1.5px dashed #000; margin: 4px 0; }
        .solid { border-top: 2px solid #000; margin: 4px 0; }
        .row { display: flex; justify-content: space-between; gap: 6px; }
        .row > :last-child { text-align: right; }
        .box { border: 2px solid #000; padding: 3px 4px; margin-top: 3px; }
        @media print {
            body { background: #fff !important; }
            .no-print { display: none !important; }
            .sheet { box-shadow: none !important; margin: 0 !important; padding: 0 !important; }
        }
    </style>
</head>
<body class="bg-slate-200 antialiased">
@php
    $inr = fn ($v) => '₹' . \App\Support\Inr::format(abs((float) $v), 2);
    $g = fn ($v) => \App\Support\Inr::format(abs((float) $v), 3) . ' g';
    $eps = ['cash' => 0.005, 'gold' => 0.0005, 'silver' => 0.0005];
    $fmt = fn ($k, $v) => $k === 'cash' ? $inr($v) : $g($v);
    // Written for the party reading the slip: positive = they owe us
    $state = fn ($k, $v) => abs($v) < $eps[$k] ? 'NIL' : ($fmt($k, $v) . ($v > 0 ? ' Due from you' : ' Due to you'));
    $labels = ['cash' => 'AMOUNT', 'gold' => 'GOLD (fine)', 'silver' => 'SILVER (fine)'];
    $show = fn ($k) => collect([$previous[$k] ?? 0, $effect[$k] ?? 0, $balance[$k] ?? 0, $openingRow[$k] ?? 0])->contains(fn ($v) => abs($v) >= $eps[$k]);
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
@endphp

<div class="no-print sticky top-0 z-10 bg-slate-900 text-white px-4 py-2 flex flex-wrap items-center justify-between gap-2 text-sm">
    <span class="font-semibold">{{ $mode === 'voucher' ? 'Bullion slip' : 'Bullion statement' }} · Thermal 80mm</span>
    <div class="flex gap-2">
        <button onclick="window.print()" class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-4 py-1.5 rounded-lg">🖨️ Print (Ctrl+P)</button>
        <a href="{{ route($rp . 'index') }}" id="back" class="bg-white/10 hover:bg-white/20 px-4 py-1.5 rounded-lg font-semibold">← Bullion Desk (F2)</a>
    </div>
</div>

<div class="sheet mx-auto my-6 bg-white shadow-lg p-3">
    <div class="text-center big" style="letter-spacing: .15em">{{ $mode === 'voucher' ? 'BULLION SLIP' : 'BULLION STATEMENT' }}</div>
    <div class="dash"></div>
    @if($mode === 'voucher')
        <div class="row"><span>No: {{ $entries->first()->voucher_no }}</span><span>{{ $entries->first()->entry_date->format('d-m-Y') }}</span></div>
    @else
        <div>{{ \Carbon\Carbon::parse($from)->format('d-m-Y') }} to {{ \Carbon\Carbon::parse($to)->format('d-m-Y') }}</div>
    @endif
    <div><b>{{ $customer->name ?? '-' }}</b></div>
    @if($customer?->phone)<div>Mob: {{ $customer->phone }}</div>@endif
    <div class="dash"></div>

    @if($mode === 'statement')
        <div><b>OPENING BALANCE</b></div>
        @foreach($labels as $k => $label)
            @if($k === 'cash' || $show($k))
                <div>{{ $label }}</div>
                <div style="text-align: right">{{ $state($k, $openingRow[$k]) }}</div>
            @endif
        @endforeach
        <div class="dash"></div>
    @endif

    @forelse($entries as $e)
        <div style="padding: 2px 0">
            <div><b>{{ $mode === 'statement' ? $e->entry_date->format('d-m') . ' ' : '' }}{{ $e->slipLabel() }}</b></div>
            @if($e->fine_weight > 0)
                <div class="row"><span>{{ $e->metal }} {{ \App\Support\Inr::format($e->gross_weight, 3) }}g @ {{ $pct($e->purity_pct) }}%</span><span>Fine {{ $g($e->fine_weight) }}</span></div>
            @endif
            @if($e->rate > 0)
                <div class="row"><span>Rate {{ $inr($e->rate) }}/g</span><span>{{ $inr($e->metal_amount) }}</span></div>
                @if($e->gst_amount > 0)
                    <div class="row"><span>GST {{ $pct($e->gst_rate) }}%</span><span>{{ $inr($e->gst_amount) }}</span></div>
                @endif
            @endif
            @if($e->total_amount > 0)
                <div class="row"><b>{{ in_array($e->type, ['cash_receipt', 'cash_payment']) ? ($e->type === 'cash_receipt' ? 'Received from you' : 'Paid to you') . ($e->payment_method ? ' (' . $e->payment_method . ')' : '') : 'Amount' }}</b><b>{{ $inr($e->total_amount) }}</b></div>
            @endif
            @if($e->notes)<div style="font-size: 11px">{{ $e->notes }}</div>@endif
        </div>
    @empty
        <div class="text-center" style="padding: 6px 0">No entries in this period.</div>
    @endforelse
    @php($bars = $mode === 'voucher' ? $entries->where('type', 'exchange_in') : collect())
    @if($bars->count() > 1)
        <div class="row" style="border-top: 1px solid #000; padding-top: 2px"><b>Total impure ({{ $bars->count() }} bars) {{ \App\Support\Inr::format($bars->sum('gross_weight'), 3) }}g</b><b>Fine {{ $g($bars->sum('fine_weight')) }}</b></div>
    @endif

    <div class="solid"></div>
    @if($mode === 'voucher')
        {{-- Old balance → what this slip changed → new balance, so the party can follow it --}}
        @foreach($labels as $k => $label)
            @if($k === 'cash' || $show($k))
                <div class="box">
                    <div><b>{{ $label }}</b></div>
                    <div>Previous balance</div>
                    <div style="text-align: right">{{ $state($k, $previous[$k]) }}</div>
                    <div class="row">
                        <span>This slip</span>
                        <span>
                            @if(abs($effect[$k]) < $eps[$k]) —
                            @elseif($effect[$k] > 0) + {{ $fmt($k, $effect[$k]) }} {{ $k === 'cash' ? '(added)' : '(given to you)' }}
                            @else − {{ $fmt($k, $effect[$k]) }} {{ $k === 'cash' ? '(less)' : '(received from you)' }}
                            @endif
                        </span>
                    </div>
                    <div class="big" style="border-top: 1px solid #000; margin-top: 2px; padding-top: 2px">NEW BALANCE</div>
                    <div class="big" style="text-align: right">{{ $state($k, $balance[$k]) }}</div>
                </div>
            @endif
        @endforeach
    @else
        <div><b>CLOSING BALANCE</b></div>
        @foreach($labels as $k => $label)
            @if($k === 'cash' || $show($k))
                <div><b>{{ $label }}</b></div>
                <div class="big" style="text-align: right">{{ $state($k, $balance[$k]) }}</div>
            @endif
        @endforeach
    @endif
    <div class="dash"></div>
    <div class="row" style="padding-top: 18px"><span>Party sign</span><span>Auth. sign</span></div>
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
