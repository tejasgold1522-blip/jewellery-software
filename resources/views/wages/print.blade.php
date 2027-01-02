<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Wage voucher {{ $vouchers->count() === 1 ? $vouchers->first()->voucher_no : '' }}</title>
    <style>
        @page { size: A5 portrait; margin: 9mm; }
        @include('wages._style')
        .sheet { width: 148mm; padding: 9mm; position: relative; }
        .sheet + .sheet { break-before: page; }
        .void { position: absolute; top: 40%; left: 0; right: 0; text-align: center; font-size: 60px; font-weight: 800; color: #bbb; transform: rotate(-25deg); }
    </style>
</head>
<body>
@include('wages._bar', ['title' => $vouchers->count() === 1 ? 'Wage voucher ' . $vouchers->first()->voucher_no : $vouchers->count() . ' wage vouchers'])
@php
    $inr = fn ($v) => '₹' . \App\Support\Inr::format((float) $v, 2);
    $names = ['P' => 'P', 'H' => 'Half', 'A' => 'A'];
@endphp
@foreach($vouchers as $v)
    <div class="sheet">
        @if($v->cancelled_at)<div class="void">CANCELLED</div>@endif
        @include('wages._head')
        <div class="c" style="margin: 7px 0"><b style="border: 1px solid #000; padding: 3px 14px; letter-spacing: 1px">WAGE PAYMENT VOUCHER</b></div>
        <div class="row" style="border-top: 2px solid #000; padding-top: 7px"><span>Voucher No: <b>{{ $v->voucher_no }}</b></span><span>Date: <b>{{ $v->paid_on->format('d-m-Y') }}</b></span></div>
        <div style="margin-top: 7px">Paid to: <b style="font-size: 15px">{{ $v->worker->name }}</b>{{ $v->worker->phone ? ' · Ph: ' . $v->worker->phone : '' }}</div>
        @if($v->worker->work)<div>Work: {{ $v->worker->work }}</div>@endif
        <div>Daily wages from <b>{{ $v->from_date->format('d-m-Y') }}</b> to <b>{{ $v->to_date->format('d-m-Y') }}</b></div>

        <table style="margin-top: 9px">
            <tr>@foreach($v->marks as $d => $m)<th>{{ \Illuminate\Support\Carbon::parse($d)->format('D') }}<br><span style="font-weight: normal">{{ \Illuminate\Support\Carbon::parse($d)->format('d-m') }}</span></th>@endforeach</tr>
            <tr>@foreach($v->marks as $m)<td class="c"><b>{{ $names[$m] ?? $m }}</b></td>@endforeach</tr>
        </table>
        <div style="font-size: 10px">P = present, Half = half day, A = absent</div>

        <table style="margin-top: 9px">
            <tr><td>{{ $v->daysText() }} day{{ $v->days == 1 ? '' : 's' }} × {{ $inr($v->rate) }} per day</td><td class="r">{{ $inr($v->days * $v->rate) }}</td></tr>
            @if($v->extra > 0)<tr><td>Extra</td><td class="r">{{ $inr($v->extra) }}</td></tr>@endif
            @if($v->deduction > 0)<tr><td>Less: advance / deduction</td><td class="r">- {{ $inr($v->deduction) }}</td></tr>@endif
            <tr style="font-size: 15px"><td><b>Amount paid</b></td><td class="r"><b>{{ $inr($v->amount) }}</b></td></tr>
        </table>
        <div style="margin-top: 6px">In words: <b>{{ \App\Http\Controllers\QuickBillingController::amountInWords((float) $v->amount) }}</b></div>
        <div>Paid by: <b>{{ \App\Models\WageVoucher::METHODS[$v->method] ?? $v->method }}</b></div>
        @if($v->note)<div>Note: {{ $v->note }}</div>@endif
        <div style="margin-top: 9px">I have received the above amount in full for the days shown.</div>

        <div class="row" style="margin-top: 12px; align-items: flex-end">
            <div style="width: 40mm"><div class="sign">Employee signature<br><b>{{ $v->worker->name }}</b></div></div>
            <div class="seal" style="width: 34mm; height: 34mm">Shop seal</div>
            <div style="width: 40mm"><div class="sign">Authorised signature<br><b>For {{ $businessName }}</b></div></div>
        </div>
    </div>
@endforeach
</body>
</html>
