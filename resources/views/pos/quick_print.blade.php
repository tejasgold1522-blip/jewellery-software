<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $invoice->is_gst ? 'Tax Invoice ' . $invoice->invoice_no : 'Estimate' }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @if($invoice->is_gst)
            @page { size: A5 portrait; margin: 8mm; }
            .sheet { width: 132mm; min-height: 190mm; }
        @else
            @page { size: 80mm auto; margin: 2mm; }
            .sheet { width: 72mm; font-family: Arial, Helvetica, sans-serif; font-size: 12px !important; line-height: 1.3 !important; font-weight: 600; color: #000; }
            /* Thermal heads can't print grey: everything solid black and heavy */
            .sheet * { color: #000 !important; }
            .sheet .font-bold, .sheet .font-semibold, .sheet .font-extrabold { font-weight: 800 !important; }
            .sheet .text-\[10px\] { font-size: 11px !important; }
        @endif
        @media print {
            body { background: #fff !important; }
            .sheet { box-shadow: none !important; border: 0 !important; margin: 0 !important; padding: 0 !important; }
        }
        .dash { border-top: 1.5px dashed #000; }
    </style>
</head>
<body class="bg-slate-200 text-slate-900 antialiased">

<div class="no-print sticky top-0 z-10 bg-slate-900 text-white px-4 py-2 flex flex-wrap items-center justify-between gap-2 text-sm">
    <span class="font-semibold">{{ $invoice->is_gst ? 'Tax Invoice ' . $invoice->invoice_no . ' · A5' : 'Estimate · Thermal 80mm' }}</span>
    <div class="flex gap-2">
        <button onclick="window.print()" class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-4 py-1.5 rounded-lg">🖨️ Print (Ctrl+P)</button>
        @if($thanksUrl ?? null)
            <a href="{{ $thanksUrl }}" target="_blank" rel="noopener" class="bg-[#25D366] hover:bg-[#1ebe5b] text-white font-bold px-4 py-1.5 rounded-lg">💬 Send thank you</a>
        @endif
        <a href="{{ $backUrl }}" id="new-bill" class="bg-white/10 hover:bg-white/20 px-4 py-1.5 rounded-lg font-semibold">+ New Bill (F2)</a>
    </div>
</div>

@include('pos._quick_sheet', ['invoice' => $invoice, 'amountInWords' => $amountInWords])

<script>
    document.addEventListener('keydown', (e) => {
        if (e.key === 'F2') { e.preventDefault(); document.getElementById('new-bill').click(); }
    });
    @if($autoprint)
        window.addEventListener('load', () => setTimeout(() => window.print(), 300));
    @endif
</script>
</body>
</html>
