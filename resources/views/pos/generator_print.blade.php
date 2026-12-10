<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tax invoices ({{ $invoices->count() }})</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A5 portrait; margin: 8mm; }
        .sheet { width: 132mm; min-height: 190mm; }
        .page { break-after: page; page-break-after: always; }
        .page:last-child { break-after: auto; page-break-after: auto; }
        @media print {
            body { background: #fff !important; }
            .sheet { box-shadow: none !important; border: 0 !important; margin: 0 !important; padding: 0 !important; }
        }
    </style>
</head>
<body class="bg-slate-200 text-slate-900 antialiased">
<div class="no-print sticky top-0 z-10 bg-slate-900 text-white px-4 py-2 flex flex-wrap items-center justify-between gap-2 text-sm">
    <span class="font-semibold">{{ $invoices->count() }} tax invoices · A5 · one bill per page</span>
    <div class="flex gap-2">
        <button onclick="window.print()" class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-4 py-1.5 rounded-lg">🖨️ Print all (Ctrl+P)</button>
        <a href="{{ route('nongst.generator.done') }}" class="bg-white/10 hover:bg-white/20 px-4 py-1.5 rounded-lg font-semibold">← Back</a>
    </div>
</div>
@foreach($invoices as $invoice)
    <div class="page">
        @include('pos._quick_sheet', ['invoice' => $invoice, 'amountInWords' => $words[$invoice->id]])
    </div>
@endforeach
</body>
</html>
