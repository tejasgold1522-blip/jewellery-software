<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $mode === 'card' ? 'Scheme card ' . $scheme->scheme_no : 'Scheme receipt ' . $installment->receipt_no }}</title>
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
        .barcode svg { width: 100%; height: 56px; }
        @media print {
            body { background: #fff !important; }
            .no-print { display: none !important; }
            .sheet { box-shadow: none !important; margin: 0 !important; padding: 0 !important; }
        }
    </style>
</head>
<body class="bg-slate-200 antialiased">
@php
    $inr = fn ($v) => '₹' . \App\Support\Inr::format((float) $v, 2);
    $paidCount = $scheme->paidCount();
    $months = (int) $scheme->duration_months;
    $left = $months - $paidCount;
    $shop = $businessName ?? config('app.name');
@endphp

<div class="no-print sticky top-0 z-10 bg-slate-900 text-white px-4 py-2 flex flex-wrap items-center justify-between gap-2 text-sm">
    <span class="font-semibold">{{ $mode === 'card' ? 'Member card' : 'Payment receipt' }} · Thermal 80mm</span>
    <div class="flex gap-2">
        <button onclick="window.print()" class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-4 py-1.5 rounded-lg">🖨️ Print (Ctrl+P)</button>
        @if($mode === 'receipt')
            <a href="{{ route('schemes.card', $scheme) }}" class="bg-white/10 hover:bg-white/20 px-4 py-1.5 rounded-lg font-semibold">🏷️ Card</a>
        @endif
        <a href="{{ route('schemes.show', $scheme) }}" id="back" class="bg-white/10 hover:bg-white/20 px-4 py-1.5 rounded-lg font-semibold">← Scheme (F2)</a>
        <a href="{{ route('schemes.index') }}" class="bg-white/10 hover:bg-white/20 px-4 py-1.5 rounded-lg font-semibold">Scan next</a>
    </div>
</div>

<div class="sheet mx-auto my-6 bg-white shadow-lg p-3">
    <div style="text-align: center"><b class="big">{{ strtoupper($shop) }}</b></div>
    <div style="text-align: center"><b>{{ $mode === 'card' ? 'SAVINGS SCHEME MEMBER CARD' : 'SCHEME PAYMENT RECEIPT' }}</b></div>
    <div class="dash"></div>

    <div class="row"><span>Scheme No</span><b>{{ $scheme->scheme_no }}</b></div>
    <div class="row"><span>Name</span><span>{{ $scheme->customer->name ?? '' }}</span></div>
    <div class="row"><span>Mobile</span><span>{{ $scheme->customer->phone ?? '' }}</span></div>
    <div class="row"><span>Plan</span><span>{{ $scheme->scheme_name }}</span></div>

    @if($mode === 'receipt')
        <div class="row"><span>Receipt</span><span>{{ $installment->receipt_no }}</span></div>
        <div class="row"><span>Date</span><span>{{ $installment->paid_date?->format('d-m-Y') }} {{ $installment->updated_at->format('h:i A') }}</span></div>
        <div class="dash"></div>
        <div class="box">
            <div><b>AMOUNT RECEIVED - SUCCESSFULLY</b></div>
            <div class="big" style="text-align: right">{{ $inr($installment->amount) }}</div>
            <div class="row"><span>Instalment</span><span>{{ $installment->installment_no }} of {{ $months }}</span></div>
            <div class="row"><span>Mode</span><span>{{ \App\Http\Controllers\GoldSchemeController::METHODS[$installment->method] ?? ucfirst((string) $installment->method) }}</span></div>
        </div>
        <div class="box">
            <div class="row"><span>Total paid ({{ $paidCount }} months)</span><b>{{ $inr($scheme->total_paid) }}</b></div>
            <div class="row"><span>Remaining ({{ $left }} months)</span><b>{{ $inr($scheme->remainingAmount()) }}</b></div>
            <div class="row"><span>Maturity date</span><b>{{ $scheme->maturity_date->format('d-m-Y') }}</b></div>
            @if($scheme->nextPending())
                <div class="row"><span>Next due</span><span>{{ $scheme->nextPending()->due_date->format('d-m-Y') }}</span></div>
            @endif
        </div>
    @else
        <div class="row"><span>Start date</span><span>{{ $scheme->start_date->format('d-m-Y') }}</span></div>
        <div class="box">
            <div class="row"><span>Monthly</span><b>{{ $inr($scheme->monthly_amount) }}</b></div>
            <div class="row"><span>Months</span><b>{{ $months }}</b></div>
            <div class="row"><span>Bonus</span><b>{{ $inr($scheme->bonus_amount) }}</b></div>
            <div class="row"><span>Maturity date</span><b>{{ $scheme->maturity_date->format('d-m-Y') }}</b></div>
            @if($paidCount > 0)
                <div class="row"><span>Paid so far</span><b>{{ $inr($scheme->total_paid) }}</b></div>
            @endif
        </div>
    @endif

    <div class="dash"></div>
    @if($left === 0)
        <div style="text-align: center"><b>ALL {{ $months }} MONTHS PAID - THANK YOU!</b></div>
        <div style="text-align: center">Collect {{ $inr($scheme->maturityValue()) }} worth of jewellery on or after {{ $scheme->maturity_date->format('d-m-Y') }}.</div>
    @else
        <div style="text-align: center"><b>FULL BENEFIT AFTER {{ $months }} MONTHS</b></div>
        <div style="text-align: center">Pay all {{ $months }} monthly instalments to get the bonus of {{ $inr($scheme->bonus_amount) }}. Redeem on or after {{ $scheme->maturity_date->format('d-m-Y') }}.</div>
    @endif
    <div class="dash"></div>

    <div class="barcode" style="text-align: center">{!! \App\Support\Barcode128::svg($scheme->scheme_no, 2, 56) !!}</div>
    <div style="text-align: center"><b>{{ $scheme->scheme_no }}</b></div>
    <div style="text-align: center; font-size: 11px">Bring this card every month. Scan to pay.</div>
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
