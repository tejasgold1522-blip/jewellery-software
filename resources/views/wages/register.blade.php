<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance and wages {{ $week[0] }}</title>
    <style>
        @page { size: A5 landscape; margin: 7mm; }
        @include('wages._style')
        .sheet { width: 210mm; padding: 7mm; font-size: 10px; line-height: 1.25; }
        th, td { padding: 2px 3px; }
        tbody tr { break-inside: avoid; }
        tbody td { height: 9.5mm; }
        .nw { white-space: nowrap; }
    </style>
</head>
<body>
@include('wages._bar', ['title' => 'Attendance and wages · A5'])
@php
    $inr = fn ($v) => '₹' . \App\Support\Inr::format((float) $v, fmod((float) $v, 1) ? 2 : 0);
    $day = fn ($d, $f) => \Illuminate\Support\Carbon::parse($d)->format($f);
    $sum = 0;
@endphp
<div class="sheet">
    @include('wages._head')
    <div class="row" style="margin: 4px 0"><b style="font-size: 13px">Attendance and daily wages</b><b>Week: {{ $day($week[0], 'd-m-Y') }} to {{ $day(end($week), 'd-m-Y') }}</b></div>
    <table>
        <thead>
            <tr><th style="text-align: left">Employee name</th>@foreach($week as $d)<th>{{ $day($d, 'D') }}<br><span style="font-weight: normal">{{ $day($d, 'd-m') }}</span></th>@endforeach
                <th>Total days</th><th>Rate / day</th><th>Total paid</th><th>Payment date</th><th>Voucher</th><th style="width: 34mm">Employee signature</th></tr>
        </thead>
        <tbody>
            @forelse($workers as $w)
                @php
                    $days = $w->days->keyBy(fn ($d) => $d->date->toDateString());
                    $mine = $days->pluck('wage_voucher_id')->filter()->unique()->map(fn ($id) => $vouchers[$id] ?? null)->filter();
                    $sum += $mine->sum('amount');
                @endphp
                <tr>
                    <td><b>{{ $w->name }}</b></td>
                    @foreach($week as $d)<td class="c">{{ ['P' => 'P', 'H' => '½', 'A' => 'A'][$days[$d]->mark ?? ''] ?? '' }}</td>@endforeach
                    <td class="c">{{ (float) $days->sum(fn ($d) => \App\Models\WageDay::VALUE[$d->mark]) }}</td>
                    <td class="r">{{ $days->pluck('rate')->unique()->map($inr)->implode(', ') }}</td>
                    <td class="r"><b>{{ $mine->isEmpty() ? 'Not paid' : $inr($mine->sum('amount')) }}</b></td>
                    <td class="c nw">{{ $mine->map(fn ($v) => $v->paid_on->format('d-m-Y'))->unique()->implode(', ') }}</td>
                    <td class="c nw">{{ $mine->pluck('voucher_no')->implode(', ') }}</td>
                    <td></td>
                </tr>
            @empty
                <tr><td colspan="{{ count($week) + 7 }}" class="c">No attendance marked in this week.</td></tr>
            @endforelse
            <tr><td colspan="{{ count($week) + 3 }}" class="r"><b>Total paid</b></td><td class="r"><b>{{ $inr($sum) }}</b></td><td colspan="3"></td></tr>
        </tbody>
    </table>
    <div style="font-size: 9px; margin-top: 2px">P = present, ½ = half day, A = absent</div>
    <div class="row" style="justify-content: flex-end; align-items: flex-end; gap: 15mm; margin-top: 3mm; break-inside: avoid">
        <div class="seal" style="width: 28mm; height: 24mm">Shop seal</div>
        <div style="width: 50mm"><div class="sign">Authorised signature<br><b>For {{ $businessName }}</b></div></div>
    </div>
</div>
</body>
</html>
