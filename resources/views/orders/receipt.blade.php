<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order estimate {{ $order->order_no }}</title>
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
        .barcode svg { width: 100%; height: 44px; }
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
    $advance = $order->advanceTotal();
@endphp

<div class="no-print sticky top-0 z-10 bg-slate-900 text-white px-4 py-2 flex flex-wrap items-center justify-between gap-2 text-sm">
    <span class="font-semibold">{{ $payment ? 'Advance receipt ' . $payment->receipt_no : 'Order confirmation' }} · Thermal 80mm</span>
    <div class="flex gap-2">
        <button onclick="window.print()" class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-4 py-1.5 rounded-lg">🖨️ Print (Ctrl+P)</button>
        <a href="{{ $backUrl }}" id="back" class="bg-white/10 hover:bg-white/20 px-4 py-1.5 rounded-lg font-semibold">← Order (F2)</a>
    </div>
</div>

<div class="sheet mx-auto my-6 bg-white shadow-lg p-3">
    <div style="text-align: center" class="big">ESTIMATE</div>
    <div style="text-align: center"><b>{{ $payment ? 'ORDER ADVANCE RECEIPT' : 'CUSTOM ORDER CONFIRMATION' }}</b></div>
    <div class="dash"></div>

    <div class="row"><span>Order No</span><b>{{ $order->order_no }}</b></div>
    @if($order->old_bill_no)<div class="row"><span>Old bill No</span><b>{{ $order->old_bill_no }}</b></div>@endif
    @php($shownAt = $payment?->paid_at ?? $order->orderDate())
    <div class="row"><span>Date</span><span>{{ $shownAt->format($order->booked_on?->eq($shownAt) ? 'd-m-Y' : 'd-m-Y h:i A') }}</span></div>
    <div class="row"><span>Name</span><span>{{ $order->customer->name ?? '' }}</span></div>
    <div class="row"><span>Mobile</span><span>{{ $order->customer->phone ?? '' }}</span></div>
    <div class="dash"></div>

    @foreach($order->itemList() as $i => $it)
        <div class="row"><b>{{ count($order->itemList()) > 1 ? ($i + 1) . '. ' : '' }}{{ $it['name'] }}</b><span>{{ count($order->itemList()) > 1 && (float) ($it['weight'] ?? 0) > 0 ? number_format($it['weight'], 3) . ' g' : '' }}</span></div>
    @endforeach
    <div class="row"><span>Metal</span><span>{{ $order->metal_type }} {{ $order->purity }}</span></div>
    @if((float) $order->estimated_weight > 0)
        <div class="row"><span>{{ count($order->itemList()) > 1 ? 'Total approx. wt' : 'Approx. weight' }}</span><span>{{ \App\Support\Inr::format((float) $order->estimated_weight, 3) }} g</span></div>
    @endif
    @if((float) $order->locked_rate > 0)
        <div class="row"><span>{{ $order->rateOnDelivery() ? 'Today\'s rate / g (est.)' : 'Rate / g (fixed)' }}</span><span>{{ $inr($order->locked_rate) }}</span></div>
    @endif
    @if($order->wastageLabel())
        <div class="row"><span>Wastage</span><span>{{ \Illuminate\Support\Str::after($order->wastageLabel(), 'Wastage ') }}</span></div>
    @endif
    @if((float) $order->making_charge > 0)
        <div class="row"><span>Making charge</span><span>{{ $inr($order->making_charge) }}{{ $order->making_charge_type === 'fixed' ? ' (fixed)' : ' / g' }}</span></div>
    @endif
    @if($order->design_notes)
        <div style="white-space: pre-line; font-size: 11px">{{ \Illuminate\Support\Str::limit($order->design_notes, 300) }}</div>
    @endif
    @if($order->expected_delivery)
        <div class="row"><span>Delivery date</span><b>{{ $order->expected_delivery->format('d-m-Y') }}</b></div>
    @endif

    @if($payment)
        <div class="box">
            <div><b>AMOUNT RECEIVED</b></div>
            <div class="big" style="text-align: right">{{ $inr($payment->amount) }}</div>
            <div class="row"><span>Receipt</span><span>{{ $payment->receipt_no }}</span></div>
            <div class="row"><span>Mode</span><span>{{ $methods[$payment->method] ?? $payment->method }}{{ $payment->reference ? ' · ' . $payment->reference : '' }}</span></div>
            @if($payment->isOldMetal())
                <div class="dash"></div>
                <div><b>OLD {{ strtoupper($payment->metal_type) }} RECEIVED</b></div>
                <div class="row"><span>Weight</span><span>{{ number_format((float) $payment->gross_weight, 3) }} g</span></div>
                <div class="row"><span>Touch</span><span>{{ rtrim(rtrim(number_format((float) $payment->purity_pct, 2), '0'), '.') }}%</span></div>
                <div class="row"><span>Taken as</span><b>{{ number_format($payment->creditedWeight(), 3) }} g {{ $payment->creditedUnit() }}</b></div>
                <div class="row"><span>Rate / g {{ $payment->creditedUnit() }}</span><span>{{ $inr($payment->metal_rate) }}</span></div>
            @endif
        </div>
    @endif

    <div class="box">
        <div class="row"><span>Estimated amount</span><b>{{ $inr($order->estimated_amount) }}</b></div>
        <div class="row"><span>Advance paid{{ $order->payments->count() > 1 ? ' (' . $order->payments->count() . ')' : '' }}</span><b>{{ $inr($advance) }}</b></div>
        <div class="dash"></div>
        <div class="row big"><span>PENDING</span><span>{{ $inr($order->pendingAmount()) }}</span></div>
    </div>

    <div class="dash"></div>
    <div style="font-size: 11px">
        <div style="text-align: center"><b>TERMS &amp; CONDITIONS</b></div>
        <div>1. The order will be given for work only after <b>70% of the estimated amount</b> is paid as advance.</div>
        @if($order->rateOnDelivery())
            <div>2. The gold / silver rate <b>on the day of delivery</b> will be charged. The rate and amount shown here are today's estimate only.</div>
        @else
            <div>2. The gold / silver rate is <b>fixed at the time of ordering</b>{{ (float) $order->locked_rate > 0 ? ' (' . $inr($order->locked_rate) . '/g)' : '' }} and will not change later, even if the market price goes up or down.</div>
        @endif
        <div>3. Final amount is on the actual weight at delivery. The advance is adjusted in the final bill.</div>
        <div>4. Please bring this slip at delivery.</div>
        <div style="text-align: center; margin-top: 4px"><b>Thank you!</b></div>
    </div>
    <div class="dash"></div>
    <div class="barcode" style="text-align: center">{!! \App\Support\Barcode128::svg($order->order_no, 2, 44) !!}</div>
    <div style="text-align: center"><b>{{ $order->order_no }}</b></div>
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
