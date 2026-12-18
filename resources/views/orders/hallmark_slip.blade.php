<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hallmark slip {{ $order->order_no }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: 80mm auto; margin: 2mm; }
        /* Thermal heads can't print grey: everything solid black and heavy */
        .sheet { width: 72mm; font-family: Arial, Helvetica, sans-serif; font-size: 12px; line-height: 1.3; font-weight: 600; color: #000; }
        .sheet * { color: #000 !important; }
        .sheet b, .sheet .big { font-weight: 800; }
        .sheet .big { font-size: 15px; }
        .sheet .huge { font-size: 20px; font-weight: 800; letter-spacing: 1px; }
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
{{-- Goes with the piece to the hallmarking centre: item, customer name and order number only. --}}
<div class="no-print sticky top-0 z-10 bg-slate-900 text-white px-4 py-2 flex flex-wrap items-center justify-between gap-2 text-sm">
    <span class="font-semibold">Hallmark slip {{ $order->order_no }} · Thermal 80mm @if(session('success'))<span class="ml-2 text-emerald-300">✓ {{ session('success') }}</span>@endif</span>
    <div class="flex gap-2">
        <button onclick="window.print()" class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-4 py-1.5 rounded-lg">🖨️ Print (Ctrl+P)</button>
        <a href="{{ $backUrl }}#hallmark" id="back" class="bg-white/10 hover:bg-white/20 px-4 py-1.5 rounded-lg font-semibold">← Order (F2)</a>
    </div>
</div>

<div class="sheet mx-auto my-6 bg-white shadow-lg p-3">
    <div style="text-align: center"><b class="big">FOR HALLMARKING</b></div>
    <div class="dash"></div>
    <div style="text-align: center" class="huge">{{ $order->order_no }}</div>
    <div class="dash"></div>
    <div class="row"><span>Customer</span><b>{{ $order->customer->name ?? '' }}</b></div>
    <div class="row"><span>Date</span><span>{{ $order->hallmark_sent_at->format('d-m-Y') }}</span></div>
    <div class="box">
        <div class="big">{{ $order->title }}</div>
        <div class="row"><span>Metal / purity</span><b>{{ $order->metal_type }} {{ $order->purity }}</b></div>
        @if($piece)
            <div class="row"><span>Gross weight</span><b>{{ number_format((float) $piece->weight, 3) }} g</b></div>
        @endif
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
