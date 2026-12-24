<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Karigar job slip {{ $order->order_no }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A5 portrait; margin: 8mm; }
        .sheet { width: 132mm; min-height: 190mm; }
        @media print {
            body { background: #fff !important; }
            .no-print { display: none !important; }
            .sheet { box-shadow: none !important; border: 0 !important; margin: 0 !important; padding: 0 !important; min-height: 0 !important; }
        }
    </style>
</head>
<body class="bg-slate-200 text-slate-900 antialiased">
{{-- For the karigar only: design and making details. No prices, no customer name or number. --}}
@php
    $g = fn ($v) => number_format((float) $v, 3) . ' g';
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.') . '%';
    $branch = $order->branch ?? \App\Models\Branch::main();
    $photos = (array) $order->photos;
    $touch = $order->orderPurityPct();
    $touchLabel = $order->purity . ' (' . $pct($touch) . ')';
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
    <span class="font-semibold">Karigar job slip {{ $order->order_no }} · A5 @if(session('success'))<span class="ml-2 text-emerald-300">✓ {{ session('success') }}</span>@endif</span>
    <div class="flex gap-2">
        <button onclick="window.print()" class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-4 py-1.5 rounded-lg">🖨️ Print A5 (Ctrl+P)</button>
        <a href="{{ route($rp . 'jobslip', [$order->id, 'karigar' => $slipKarigar->id]) }}" class="bg-white/10 hover:bg-white/20 px-4 py-1.5 rounded-lg font-semibold">🧾 Thermal 80mm</a>
        @include('orders._karigar_whatsapp', ['karigar' => $slipKarigar, 'class' => 'px-4 py-1.5 rounded-lg'])
        <a href="{{ $backUrl }}#karigar" id="back" class="bg-white/10 hover:bg-white/20 px-4 py-1.5 rounded-lg font-semibold">← Order (F2)</a>
    </div>
</div>

<div class="sheet mx-auto my-6 bg-white shadow-lg p-6 text-[11px] leading-snug">
    <div class="flex items-center justify-between border-b-2 border-slate-800 pb-2">
        <div>
            <div class="text-base font-extrabold tracking-wide">{{ strtoupper($businessName) }}</div>
            @if($branch?->phone)<div>Ph: {{ $branch->phone }}</div>@endif
        </div>
        <div class="text-right">
            <div class="inline-block border-2 border-slate-800 px-3 py-0.5 text-[13px] font-extrabold tracking-widest">KARIGAR JOB SLIP</div>
            <div class="mt-1">Order No: <strong class="text-[13px]">{{ $order->order_no }}</strong></div>
        </div>
    </div>

    <div class="grid grid-cols-2 gap-2 py-2 border-b border-slate-300">
        <div>
            <div class="text-slate-500">Karigar</div>
            <div class="font-bold text-[13px]">{{ $slipKarigar->name }}</div>
            @if($slipKarigar->phone)<div>Mob: {{ $slipKarigar->phone }}</div>@endif
            @if($slipKarigar->specialization)<div>Work: {{ $slipKarigar->specialization }}</div>@endif
        </div>
        <div class="text-right">
            <div>Given on: <strong>{{ ($order->assigned_at ?? now())->format('d-m-Y') }}</strong></div>
            @if($order->expected_delivery)
                <div class="mt-0.5 text-[13px]">Needed by: <strong>{{ $order->expected_delivery->format('d-m-Y') }}</strong></div>
            @endif
        </div>
    </div>

    {{-- Design --}}
    <div class="py-2 border-b border-slate-300">
        @foreach($slipItems as $i => $it)
            <div class="flex justify-between gap-2"><span class="text-[15px] font-extrabold">{{ count($order->itemList()) > 1 ? ($i + 1) . '. ' : '' }}{{ $it['name'] }}{!! $it['notes'] ? ' <span class="text-[12px] font-semibold">— ' . e($it['notes']) . '</span>' : '' !!}</span><span class="font-bold">{{ (float) ($it['weight'] ?? 0) > 0 && count($order->itemList()) > 1 ? $g($it['weight']) : '' }}</span></div>
        @endforeach
        @if($order->design_notes)
            <div class="mt-1 text-[12px] whitespace-pre-line">{{ $order->design_notes }}</div>
        @endif
        @if($photos)
            <div class="mt-2 grid {{ count($photos) === 1 ? 'grid-cols-1' : 'grid-cols-2' }} gap-2">
                @foreach($photos as $i => $p)
                    <img src="{{ route($rp . 'photo', [$order->id, $i]) }}" alt="Design {{ $i + 1 }}"
                         class="w-full {{ count($photos) === 1 ? 'max-h-[80mm]' : 'h-[48mm]' }} object-contain border border-slate-400 rounded bg-white">
                @endforeach
            </div>
        @else
            <div class="mt-2 border border-dashed border-slate-400 rounded p-3 text-center text-slate-500">No design photo — see the notes / sample</div>
        @endif
    </div>

    {{-- Making details --}}
    <table class="w-full mt-2 border-collapse text-[12px]">
        <tbody>
            <tr class="border-b border-slate-200"><td class="py-1">Metal &amp; purity</td><td class="py-1 text-right font-bold">{{ $order->metal_type }} {{ $touchLabel }}</td></tr>
            <tr class="border-b border-slate-200"><td class="py-1">Approx. finished weight</td><td class="py-1 text-right font-bold">{{ $slipWeight > 0 ? $g($slipWeight) : '—' }}</td></tr>
            @if($order->stone_details)
                <tr class="border-b border-slate-200"><td class="py-1 align-top">Stones</td><td class="py-1 text-right font-semibold whitespace-pre-line">{{ $order->stone_details }}</td></tr>
            @endif
        </tbody>
    </table>

    @if($samples->isNotEmpty())
        <div class="mt-2 border border-slate-400 rounded p-2">
            <div class="font-bold mb-0.5">Sample given to karigar (return with the piece)</div>
            @foreach($samples as $sm)
                <div class="flex justify-between"><span>• {{ $sm->description }}{{ $sm->notes ? ' — ' . $sm->notes : '' }}</span><span class="font-semibold">{{ $sm->weight ? $g($sm->weight) : '' }}{{ $sm->returned_at ? ' (returned)' : '' }}</span></div>
            @endforeach
        </div>
    @endif

    <div class="mt-2 border-2 border-slate-800 rounded p-2">
        <div class="font-bold mb-0.5">Metal</div>
        @forelse($issued as $m)
            <div class="flex justify-between"><span>{{ $m->moved_at->format('d-m-Y') }} · {{ $m->voucher_no }} · {{ $m->metal_type }}{{ $m->form ? ' · ' . $m->form : '' }} · {{ $g($m->weight) }} @ {{ $pct($m->purity_pct) }}</span><span class="font-semibold">fine {{ $g($m->fine_weight) }}</span></div>
        @empty
            <div>Metal not given yet — it will be given later / after the piece is received.</div>
        @endforelse
        @foreach($balance as $mt => $fine)
            @if(abs($fine) > 0.0005)
                <div class="flex justify-between border-t border-slate-300 mt-1 pt-1 font-bold text-[12px]">
                    <span>{{ $fine > 0 ? 'Fine ' . $mt . ' with karigar' : 'Fine ' . $mt . ' to give karigar' }}</span>
                    <span>{{ $g(abs($fine)) }}{{ $mt === $order->metal_type ? ' = ' . $g($order->inOrderPurity(abs($fine))) . ' of ' . $order->purity : '' }}</span>
                </div>
            @endif
        @endforeach
        @foreach($karigarTotal as $mt => $fine)
            @if(abs($fine) > 0.0005)
                <div class="flex justify-between border-t border-slate-300 mt-1 pt-1 font-bold text-[12px]">
                    <span>{{ $fine > 0 ? 'TOTAL fine ' . $mt . ' with karigar' : 'TOTAL fine ' . $mt . ' to give' }} (all orders)</span>
                    <span>{{ $g(abs($fine)) }}{{ $mt === $order->metal_type ? ' = ' . $g($order->inOrderPurity(abs($fine))) . ' ' . $order->purity : '' }}</span>
                </div>
            @endif
        @endforeach
    </div>

    <div class="mt-2 border border-slate-400 rounded p-2 min-h-[16mm]">
        <div class="font-bold">Instructions / size</div>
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
