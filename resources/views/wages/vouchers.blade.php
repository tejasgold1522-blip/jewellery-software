@extends('layouts.app')

@section('header', 'Wage Vouchers')

@section('content')
@php
    $inr = fn ($v) => \App\Support\Inr::format((float) $v, 2);
    $good = $vouchers->whereNull('cancelled_at');
@endphp
<div class="space-y-5 text-sm">
    <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap items-end justify-between gap-3">
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <label class="text-xs text-slate-600">Paid from<input type="date" name="from" value="{{ $from }}" class="block border border-slate-300 rounded-lg px-2 py-2 text-sm"></label>
            <label class="text-xs text-slate-600">To<input type="date" name="to" value="{{ $to }}" class="block border border-slate-300 rounded-lg px-2 py-2 text-sm"></label>
            <label class="text-xs text-slate-600">Employee<select name="worker" class="block border border-slate-300 rounded-lg px-2 py-2 text-sm"><option value="">Everyone</option>@foreach($workers as $w)<option value="{{ $w->id }}" @selected((int) $worker === $w->id)>{{ $w->name }}</option>@endforeach</select></label>
            <button class="bg-slate-900 text-white font-semibold px-4 py-2 rounded-lg">Show</button>
        </form>
        <div class="flex items-center gap-3">
            <div class="text-right"><div class="text-xs text-slate-500">{{ $good->count() }} vouchers, total paid</div><div class="text-xl font-bold">₹{{ $inr($good->sum('amount')) }}</div></div>
            @if($good->isNotEmpty())<a href="{{ route('wages.print', ['ids' => $good->sortBy('id')->take(200)->pluck('id')->implode(',')]) }}" class="bg-slate-800 text-white font-semibold px-4 py-2 rounded-lg">🖨️ Print {{ $good->count() > 200 ? 'first 200' : 'all' }}</a>@endif
            <a href="{{ route('wages.index') }}" class="border border-slate-300 font-semibold px-4 py-2 rounded-lg">← Attendance</a>
        </div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-4 overflow-x-auto">
        <table class="w-full min-w-[900px]">
            <thead class="text-xs text-slate-600 border-b border-slate-300"><tr><th class="text-left py-2">Payment date</th><th class="text-left">Voucher</th><th class="text-left">Employee</th><th class="text-left">Days worked</th><th class="text-right">Amount</th><th class="text-left pl-4">Paid by</th><th class="text-left">Signed copy</th><th></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($vouchers as $v)
                    <tr class="{{ $v->cancelled_at ? 'text-slate-400' : '' }}">
                        <td class="py-2.5">{{ $v->paid_on->format('d-m-Y') }}@if($v->created_at->setTimezone('Asia/Kolkata')->toDateString() !== $v->paid_on->toDateString())<div class="text-[11px] text-slate-500">entered {{ $v->created_at->setTimezone('Asia/Kolkata')->format('d-m-Y') }}</div>@endif</td>
                        <td><a href="{{ route('wages.print', ['ids' => $v->id]) }}" class="text-indigo-700 font-semibold hover:underline">{{ $v->voucher_no }}</a>@if($v->cancelled_at)<div class="text-[11px] font-bold">CANCELLED</div>@endif</td>
                        <td class="font-semibold">{{ $v->worker->name }}</td>
                        <td>{{ $v->daysText() }} × ₹{{ $inr($v->rate) }}<div class="text-[11px] text-slate-500">{{ $v->from_date->format('d-m-Y') }} to {{ $v->to_date->format('d-m-Y') }}</div></td>
                        <td class="text-right font-bold {{ $v->cancelled_at ? 'line-through' : '' }}">₹{{ $inr($v->amount) }}</td>
                        <td class="pl-4">{{ \App\Models\WageVoucher::METHODS[$v->method] ?? $v->method }}</td>
                        <td>
                            @if($v->signed_copy)<a href="{{ route('wages.signed', $v->id) }}" target="_blank" class="text-emerald-700 font-semibold hover:underline">✓ View</a>@endif
                            @unless($v->cancelled_at)
                                <form method="POST" action="{{ route('wages.signed.store', $v->id) }}" enctype="multipart/form-data" class="inline">@csrf
                                    <label class="text-indigo-700 cursor-pointer hover:underline">{{ $v->signed_copy ? 'Replace' : 'Add photo' }}<input type="file" name="signed" accept="image/jpeg,image/png,image/webp,application/pdf" class="sr-only" onchange="this.files.length && this.form.submit()"></label>
                                </form>
                            @endunless
                        </td>
                        <td class="text-right">
                            @unless($v->cancelled_at)
                                <form method="POST" action="{{ route('wages.cancel', $v->id) }}" onsubmit="return confirm('Cancel voucher {{ $v->voucher_no }}? Its days become unpaid and the voucher stays in the list as cancelled.')">@csrf<button class="text-rose-700 hover:underline">Cancel</button></form>
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-8 text-center text-slate-500">No wage vouchers in this period.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
