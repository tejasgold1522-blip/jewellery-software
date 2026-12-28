<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    {{-- The title becomes the PDF file name --}}
    <title>Duplicate bills {{ $from->format('d-m-Y') }} to {{ $to->format('d-m-Y') }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: {{ $size === 'a4' ? 'A4 landscape' : 'A5 portrait' }}; margin: 8mm; }
        .sheet { width: 132mm; min-height: 190mm; }
        .slip .sheet { width: 72mm; min-height: 0; font-family: Arial, Helvetica, sans-serif; font-size: 12px !important; font-weight: 600; }
        .dash { border-top: 1.5px dashed #000; }
        .page { break-after: page; page-break-after: always; }
        .page:last-child { break-after: auto; page-break-after: auto; }
        .two { display: flex; justify-content: center; gap: 10mm; }
        .two > div { width: 132mm; }
        @media print {
            body { background: #fff !important; }
            .no-print { display: none !important; }
            .sheet { box-shadow: none !important; border: 0 !important; margin: 0 auto !important; padding: 0 !important; }
        }
    </style>
</head>
<body class="bg-slate-200 text-slate-900 antialiased">
<div class="no-print sticky top-0 z-10 bg-slate-900 text-white px-4 py-2 flex flex-wrap items-end justify-between gap-3 text-sm">
    <form method="GET" class="flex flex-wrap items-end gap-2">
        <label class="text-xs">From<input type="date" name="from" value="{{ $from->toDateString() }}" class="block bg-white text-slate-900 rounded-lg px-2 py-1.5"></label>
        <label class="text-xs">To<input type="date" name="to" value="{{ $to->toDateString() }}" class="block bg-white text-slate-900 rounded-lg px-2 py-1.5"></label>
        @if($branchId)<input type="hidden" name="branch_id" value="{{ $branchId }}">@endif
        @if($fromFiling)<input type="hidden" name="filing" value="1">@endif
        @if($private)
            <label class="text-xs">Bills<select name="book" class="block bg-white text-slate-900 rounded-lg px-2 py-1.5">@foreach(['all' => 'All bills', 'gst' => 'GST only', 'nongst' => 'Non-GST only'] as $k => $label)<option value="{{ $k }}" @selected($book === $k)>{{ $label }}</option>@endforeach</select></label>
        @endif
        <label class="text-xs">Paper<select name="size" class="block bg-white text-slate-900 rounded-lg px-2 py-1.5"><option value="a5" @selected($size === 'a5')>A5, one bill per page</option><option value="a4" @selected($size === 'a4')>A4, two bills per page</option></select></label>
        <button class="bg-white/10 hover:bg-white/20 px-4 py-1.5 rounded-lg font-semibold">Show</button>
        <span class="py-1.5 font-semibold">{{ $invoices->count() }} duplicate {{ $invoices->count() === 1 ? 'copy' : 'copies' }}</span>
    </form>
    <div class="flex items-center gap-2">
        @if($invoices->isNotEmpty())
            <span class="text-[11px] text-slate-300">To download: choose "Save as PDF" as the printer</span>
            <button onclick="window.print()" class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-4 py-1.5 rounded-lg">⬇ Download PDF / Print</button>
        @endif
        <a href="{{ $backUrl }}" class="bg-white/10 hover:bg-white/20 px-4 py-1.5 rounded-lg font-semibold">← Back</a>
    </div>
</div>

@if($errors->any())
    <div class="no-print m-4 bg-rose-50 border border-rose-200 text-rose-800 rounded-lg px-4 py-2 text-sm">{{ $errors->first() }}</div>
@endif

@forelse($invoices->chunk($size === 'a4' ? 2 : 1) as $group)
    <div class="page {{ $size === 'a4' ? 'two' : '' }}">
        @foreach($group as $invoice)
            <div class="{{ $invoice->is_gst ? '' : 'slip' }}">
                @include('pos._quick_sheet', ['invoice' => $invoice, 'amountInWords' => $words[$invoice->id], 'copyLabel' => 'DUPLICATE COPY'])
            </div>
        @endforeach
    </div>
@empty
    <p class="no-print text-center text-slate-600 py-16">No bills in this period.</p>
@endforelse
@if($autoprint)
    <script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
@endif
</body>
</html>
