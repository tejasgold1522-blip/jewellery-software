@extends('layouts.app')

@section('header', 'Scheme ' . $scheme->scheme_no)

@php($inr = fn ($v, $d = 0) => \App\Support\Inr::format($v, $d))
@php($next = $scheme->nextPending())
@php($paid = $scheme->paidCount())

@section('content')
<form action="{{ route('schemes.scan') }}" method="GET" class="mb-4 flex gap-2">
    <input type="text" name="code" autocomplete="off" placeholder="📷 Scan next card…" class="flex-1 max-w-md border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono">
    <a href="{{ route('schemes.index') }}" class="px-3 py-2 text-sm text-slate-600 hover:underline">← All schemes</a>
</form>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    <div class="lg:col-span-2 space-y-4">
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <div class="flex flex-wrap justify-between gap-3">
                <div>
                    <div class="text-xs text-slate-500">{{ $scheme->scheme_name }}</div>
                    <div class="text-xl font-extrabold text-slate-900">{{ $scheme->customer->name ?? '' }}</div>
                    <div class="text-sm text-slate-600">{{ $scheme->customer->phone ?? '' }}</div>
                </div>
                <div class="text-right text-sm">
                    <div>₹{{ $inr($scheme->monthly_amount) }} × {{ $scheme->duration_months }} months</div>
                    <div class="text-slate-500 text-xs">Started {{ $scheme->start_date->format('d-m-Y') }}</div>
                    <div class="font-bold text-amber-700">Matures {{ $scheme->maturity_date->format('d-m-Y') }}</div>
                </div>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mt-4">
                <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-3"><div class="text-[11px] uppercase text-emerald-700 font-semibold">Paid</div><div class="text-lg font-extrabold">₹{{ $inr($scheme->total_paid) }}</div><div class="text-[11px] text-slate-500">{{ $paid }} of {{ $scheme->duration_months }} months</div></div>
                <div class="rounded-lg bg-rose-50 border border-rose-200 p-3"><div class="text-[11px] uppercase text-rose-700 font-semibold">Remaining</div><div class="text-lg font-extrabold">₹{{ $inr($scheme->remainingAmount()) }}</div><div class="text-[11px] text-slate-500">{{ $scheme->duration_months - $paid }} months left</div></div>
                <div class="rounded-lg bg-amber-50 border border-amber-200 p-3"><div class="text-[11px] uppercase text-amber-700 font-semibold">Bonus</div><div class="text-lg font-extrabold">₹{{ $inr($scheme->bonus_amount) }}</div><div class="text-[11px] text-slate-500">after all {{ $scheme->duration_months }} paid</div></div>
                <div class="rounded-lg bg-slate-50 border border-slate-200 p-3"><div class="text-[11px] uppercase text-slate-600 font-semibold">Maturity value</div><div class="text-lg font-extrabold">₹{{ $inr($scheme->maturityValue()) }}</div><div class="text-[11px] text-slate-500">{{ $scheme->status === 'matured' ? 'Fully paid' : 'on full payment' }}</div></div>
            </div>

            <div class="mt-4 text-xs bg-amber-50 border border-amber-200 rounded-lg px-3 py-2 text-amber-900">
                Full benefit (bonus ₹{{ $inr($scheme->bonus_amount) }}) is given only after all {{ $scheme->duration_months }} monthly payments, on or after {{ $scheme->maturity_date->format('d-m-Y') }}.
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h3 class="font-semibold text-slate-800 mb-3 text-sm">Instalments</h3>
            <table class="w-full text-xs">
                <thead class="text-[11px] uppercase text-slate-500 border-b"><tr><th class="py-1.5 text-left">#</th><th class="text-left">Due</th><th class="text-right">Amount</th><th class="text-left pl-4">Status</th><th class="text-left">Receipt</th><th></th></tr></thead>
                <tbody>
                @foreach($scheme->installments as $inst)
                    <tr class="border-b border-slate-100">
                        <td class="py-1.5">{{ $inst->installment_no }}</td>
                        <td>{{ $inst->due_date->format('M Y') }}</td>
                        <td class="text-right">₹{{ $inr($inst->amount) }}</td>
                        <td class="pl-4">
                            @if($inst->status === 'paid')
                                <span class="text-emerald-700 font-bold">✓ Paid {{ $inst->paid_date?->format('d-m-Y') }}</span> <span class="text-slate-400">{{ $methods[$inst->method] ?? $inst->method }}</span>
                            @else
                                <span class="{{ $inst->due_date->isPast() ? 'text-rose-600 font-semibold' : 'text-slate-500' }}">{{ $inst->due_date->isPast() ? 'Overdue' : 'Pending' }}</span>
                            @endif
                        </td>
                        <td class="font-mono">{{ $inst->receipt_no }}</td>
                        <td class="text-right">
                            @if($inst->status === 'paid')
                                <a href="{{ route('schemes.receipt', $inst) }}" class="text-amber-700 hover:underline">🧾 Reprint</a>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="space-y-4">
        <div class="bg-white rounded-xl border-2 border-amber-400 p-5">
            @if($next)
                <div class="text-xs text-slate-500">Next instalment</div>
                <div class="text-lg font-extrabold">#{{ $next->installment_no }} of {{ $scheme->duration_months }} · ₹{{ $inr($next->amount) }}</div>
                <div class="text-xs text-slate-500 mb-3">Due {{ $next->due_date->format('d-m-Y') }}</div>
                <form action="{{ route('schemes.collect', $scheme) }}" method="POST" class="space-y-2" onsubmit="this.querySelector('button').disabled = true">
                    @csrf
                    <select name="method" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                        @foreach($methods as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                    </select>
                    <button class="w-full bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-3 rounded-xl">Collect ₹{{ $inr($next->amount) }} &amp; Print Receipt</button>
                </form>
            @else
                <div class="text-center py-3">
                    <div class="text-3xl">🎉</div>
                    <div class="font-extrabold text-emerald-700">All {{ $scheme->duration_months }} instalments paid</div>
                    <div class="text-xs text-slate-500">Redeem ₹{{ $inr($scheme->maturityValue()) }} on or after {{ $scheme->maturity_date->format('d-m-Y') }}</div>
                </div>
            @endif
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5 text-center">
            <div class="[&>svg]:w-full [&>svg]:h-14">{!! \App\Support\Barcode128::svg($scheme->scheme_no, 2, 56) !!}</div>
            <div class="font-mono font-bold text-sm">{{ $scheme->scheme_no }}</div>
            <a href="{{ route('schemes.label', $scheme) }}" class="mt-2 inline-block px-4 py-2 rounded-lg bg-slate-900 text-white text-sm font-semibold hover:bg-black">🏷️ Print barcode sticker</a>
            <a href="{{ route('schemes.card', $scheme) }}" class="mt-2 inline-block px-3 py-2 rounded-lg border border-slate-300 text-xs font-semibold hover:bg-slate-50">Thermal card</a>
        </div>

        <form action="{{ route('schemes.destroy', $scheme) }}" method="POST" onsubmit="return confirm('Delete scheme {{ $scheme->scheme_no }} and all instalment records?');" class="text-center">
            @csrf @method('DELETE')
            <button class="text-[11px] text-rose-600 hover:underline">Delete scheme</button>
        </form>
    </div>
</div>
@endsection
