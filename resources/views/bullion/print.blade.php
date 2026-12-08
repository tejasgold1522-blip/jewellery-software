<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $mode === 'voucher' ? 'Bullion ' . ($entries->first()->voucher_no ?? '') : 'Bullion statement' }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: 80mm auto; margin: 2mm; }
        .sheet { width: 72mm; font-family: 'Courier New', ui-monospace, monospace; }
        @media print {
            body { background: #fff !important; }
            .no-print { display: none !important; }
            .sheet { box-shadow: none !important; margin: 0 !important; padding: 0 !important; }
        }
        .dash { border-top: 1px dashed #64748b; }
    </style>
</head>
<body class="bg-slate-200 text-slate-900 antialiased">
@php
    $inr = fn ($v) => number_format(abs((float) $v), 2);
    $g = fn ($v) => number_format(abs((float) $v), 3) . 'g';
    $side = fn ($v, $eps) => $v > $eps ? 'COLLECT' : ($v < -$eps ? 'GIVE' : '');
@endphp

<div class="no-print sticky top-0 z-10 bg-slate-900 text-white px-4 py-2 flex flex-wrap items-center justify-between gap-2 text-sm">
    <span class="font-semibold">{{ $mode === 'voucher' ? 'Bullion slip' : 'Bullion statement' }} · Thermal 80mm</span>
    <div class="flex gap-2">
        <button onclick="window.print()" class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-4 py-1.5 rounded-lg">🖨️ Print (Ctrl+P)</button>
        <a href="{{ route('bullion.index') }}" id="back" class="bg-white/10 hover:bg-white/20 px-4 py-1.5 rounded-lg font-semibold">← Bullion Desk (F2)</a>
    </div>
</div>

<div class="sheet mx-auto my-6 bg-white shadow-lg p-3 text-[11px] leading-tight">
    <div class="text-center text-sm font-extrabold tracking-[0.2em] py-1">{{ $mode === 'voucher' ? 'BULLION SLIP' : 'BULLION STATEMENT' }}</div>
    <div class="dash my-1"></div>
    @if($mode === 'voucher')
        <div class="flex justify-between"><span>No: {{ $entries->first()->voucher_no }}</span><span>{{ $entries->first()->entry_date->format('d-m-Y') }}</span></div>
    @else
        <div>{{ \Carbon\Carbon::parse($from)->format('d-m-Y') }} to {{ \Carbon\Carbon::parse($to)->format('d-m-Y') }}</div>
    @endif
    <div class="font-bold">{{ $customer->name ?? '-' }}</div>
    @if($customer?->phone)<div>Mob: {{ $customer->phone }}</div>@endif
    <div class="dash my-1"></div>

    @if($mode === 'statement')
        <div class="flex justify-between font-semibold"><span>Opening</span><span>{{ $side($openingRow['cash'], 0.005) ? '₹' . $inr($openingRow['cash']) . ' ' . $side($openingRow['cash'], 0.005) : '₹0.00' }}</span></div>
        @foreach(['gold' => 'Gold', 'silver' => 'Silver'] as $k => $label)
            @if(abs($openingRow[$k]) >= 0.0005)
                <div class="flex justify-between"><span>{{ $label }}</span><span>{{ $g($openingRow[$k]) }} {{ $side($openingRow[$k], 0.0005) }}</span></div>
            @endif
        @endforeach
        <div class="dash my-1"></div>
    @endif

    @forelse($entries as $e)
        <div class="py-0.5">
            <div class="flex justify-between font-bold">
                <span>{{ $mode === 'statement' ? $e->entry_date->format('d-m') . ' ' : '' }}{{ \Illuminate\Support\Str::before($e->typeLabel(), ' — ') }}</span>
            </div>
            @if($e->fine_weight > 0)
                <div class="flex justify-between"><span>{{ $e->metal }} {{ number_format($e->gross_weight, 3) }}g @ {{ rtrim(rtrim(number_format($e->purity_pct, 2), '0'), '.') }}%</span><span>Fine {{ $g($e->fine_weight) }}</span></div>
            @endif
            @if($e->rate > 0)
                <div class="flex justify-between"><span>Rate ₹{{ $inr($e->rate) }}/g</span><span>{{ $inr($e->metal_amount) }}</span></div>
                @if($e->gst_amount > 0)
                    <div class="flex justify-between"><span>GST {{ rtrim(rtrim(number_format($e->gst_rate, 2), '0'), '.') }}%</span><span>{{ $inr($e->gst_amount) }}</span></div>
                @endif
            @endif
            @if($e->total_amount > 0)
                <div class="flex justify-between font-semibold"><span>{{ in_array($e->type, ['cash_receipt', 'cash_payment']) ? ($e->type === 'cash_receipt' ? 'Received' : 'Paid') . ($e->payment_method ? ' (' . $e->payment_method . ')' : '') : 'Amount' }}</span><span>₹{{ $inr($e->total_amount) }}</span></div>
            @endif
            @if($e->notes)<div class="text-[10px]">{{ $e->notes }}</div>@endif
        </div>
    @empty
        <div class="text-center py-2">No entries in this period.</div>
    @endforelse

    <div class="dash my-1"></div>
    <div class="text-center font-bold py-0.5">{{ $mode === 'voucher' ? 'BALANCE AFTER THIS SLIP' : 'CLOSING BALANCE' }}</div>
    <div class="flex justify-between text-sm font-extrabold">
        <span>Amount</span>
        <span>{{ abs($balance['cash']) >= 0.005 ? '₹' . $inr($balance['cash']) . ' ' . $side($balance['cash'], 0.005) : 'NIL' }}</span>
    </div>
    <div class="flex justify-between font-bold">
        <span>Gold</span><span>{{ abs($balance['gold']) >= 0.0005 ? $g($balance['gold']) . ' ' . $side($balance['gold'], 0.0005) : 'NIL' }}</span>
    </div>
    <div class="flex justify-between font-bold">
        <span>Silver</span><span>{{ abs($balance['silver']) >= 0.0005 ? $g($balance['silver']) . ' ' . $side($balance['silver'], 0.0005) : 'NIL' }}</span>
    </div>
    <div class="text-[9px] mt-1">COLLECT = due from you · GIVE = due to you</div>
    <div class="dash my-1"></div>
    <div class="flex justify-between pt-4 text-[10px]"><span>Party sign</span><span>Auth. sign</span></div>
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
