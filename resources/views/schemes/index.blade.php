@extends('layouts.app')

@section('header', 'Gold Savings Schemes')

@php($inr = fn ($v, $d = 0) => \App\Support\Inr::format($v, $d))

@section('content')
<!-- Scan / search: a barcode scanner types the scheme number and presses Enter -->
<form action="{{ route('schemes.scan') }}" method="GET" class="bg-slate-900 rounded-xl p-4 mb-5 flex flex-wrap items-center gap-3">
    <div class="text-white font-bold text-sm">📷 Scan member card</div>
    <input type="text" name="code" autofocus autocomplete="off" value="{{ $q }}"
           placeholder="Scan barcode, or type scheme no. / mobile and press Enter"
           class="flex-1 min-w-[260px] bg-white text-slate-900 rounded-lg px-4 py-2.5 text-base font-mono focus:outline-none focus:ring-4 focus:ring-amber-400">
    <button class="bg-amber-500 hover:bg-amber-600 text-white font-bold px-5 py-2.5 rounded-lg text-sm">Open</button>
    @if($q !== '')
        <a href="{{ route('schemes.index') }}" class="text-slate-300 text-xs hover:underline">Clear</a>
    @endif
</form>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="bg-white rounded-xl border border-slate-200 p-5 h-fit" x-data="{ isNew: {{ old('new_customer_phone') ? 'true' : 'false' }} }">
        <h2 class="text-base font-semibold text-slate-800 mb-3">Enroll Customer</h2>
        <form action="{{ route('schemes.store') }}" method="POST" class="space-y-3 text-xs">
            @csrf
            <select name="branch_id" class="w-full border border-slate-300 rounded-lg px-3 py-2">@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select>

            <div class="inline-flex rounded-lg bg-slate-100 p-0.5 w-full">
                <button type="button" @click="isNew = false" :class="!isNew ? 'bg-white shadow font-bold' : 'text-slate-500'" class="flex-1 py-1.5 rounded-md">Existing customer</button>
                <button type="button" @click="isNew = true" :class="isNew ? 'bg-white shadow font-bold' : 'text-slate-500'" class="flex-1 py-1.5 rounded-md">+ New customer</button>
            </div>
            <template x-if="!isNew">
                <select name="customer_id" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                    <option value="">— Select customer —</option>
                    @foreach($customers as $c)<option value="{{ $c->id }}" @selected(old('customer_id') == $c->id)>{{ $c->name }} ({{ $c->phone }})</option>@endforeach
                </select>
            </template>
            <template x-if="isNew">
                <div class="grid grid-cols-2 gap-2">
                    <input type="text" name="new_customer_name" value="{{ old('new_customer_name') }}" placeholder="Customer name" class="border border-slate-300 rounded-lg px-2.5 py-2">
                    <input type="text" name="new_customer_phone" value="{{ old('new_customer_phone') }}" placeholder="Mobile" class="border border-slate-300 rounded-lg px-2.5 py-2">
                </div>
            </template>

            <label class="block"><span class="text-slate-500">Scheme name</span>
                <input type="text" name="scheme_name" value="{{ old('scheme_name', 'Jewel Dhan 11+1 Plan') }}" required class="mt-0.5 w-full border border-slate-300 rounded-lg px-3 py-2"></label>
            <div class="grid grid-cols-2 gap-2">
                <label><span class="text-slate-500">Monthly ₹</span>
                    <input type="number" name="monthly_amount" value="{{ old('monthly_amount', 5000) }}" required class="mt-0.5 w-full border border-slate-300 rounded-lg px-2.5 py-2"></label>
                <label><span class="text-slate-500">Months</span>
                    <input type="number" name="duration_months" value="{{ old('duration_months', 11) }}" required class="mt-0.5 w-full border border-slate-300 rounded-lg px-2.5 py-2"></label>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <label><span class="text-slate-500">Bonus on maturity ₹</span>
                    <input type="number" name="bonus_amount" value="{{ old('bonus_amount', 5000) }}" class="mt-0.5 w-full border border-slate-300 rounded-lg px-2.5 py-2"></label>
                <label><span class="text-slate-500">Start date</span>
                    <input type="date" name="start_date" value="{{ old('start_date', date('Y-m-d')) }}" required class="mt-0.5 w-full border border-slate-300 rounded-lg px-2.5 py-2"></label>
            </div>
            <div class="flex items-center gap-2 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                <label class="flex items-center gap-2 font-semibold"><input type="checkbox" name="collect_first" value="1" checked> Collect 1st month now</label>
                <select name="method" class="ml-auto border border-slate-300 rounded px-1.5 py-1">
                    <option value="cash">Cash</option><option value="upi">UPI</option><option value="card">Card</option><option value="bank_transfer">Bank</option>
                </select>
            </div>
            <button class="w-full bg-amber-600 hover:bg-amber-700 text-white font-semibold py-2 rounded-lg">Enroll &amp; Print Barcode Sticker</button>
            <p class="text-[11px] text-slate-500">A barcode sticker (for your label printer) prints after enrolment — stick it on the scheme book and scan it on the next visit to collect.</p>
        </form>
    </div>

    <div class="lg:col-span-2 space-y-3">
        @forelse($schemes as $scheme)
            @php($paid = $scheme->paidCount())
            <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <a href="{{ route('schemes.show', $scheme) }}" class="font-bold text-slate-900 hover:text-amber-700">{{ $scheme->scheme_no }}</a>
                    <span class="text-xs text-slate-500">— {{ $scheme->scheme_name }}</span>
                    <div class="text-xs text-slate-600">{{ $scheme->customer->name ?? '' }} · {{ $scheme->customer->phone ?? '' }}</div>
                    <div class="text-[11px] text-slate-500">₹{{ $inr($scheme->monthly_amount) }}/month · {{ $paid }}/{{ $scheme->duration_months }} paid · Matures {{ $scheme->maturity_date->format('d-m-Y') }}</div>
                    <div class="mt-1 h-1.5 w-56 bg-slate-100 rounded-full overflow-hidden"><div class="h-full bg-emerald-500" style="width: {{ $scheme->duration_months ? round($paid * 100 / $scheme->duration_months) : 0 }}%"></div></div>
                </div>
                <div class="text-right text-xs space-y-1">
                    <div class="font-bold text-emerald-700">Paid ₹{{ $inr($scheme->total_paid) }}</div>
                    <div class="text-rose-600">Remaining ₹{{ $inr($scheme->remainingAmount()) }}</div>
                    <div class="flex gap-2 justify-end">
                        <a href="{{ route('schemes.show', $scheme) }}" class="px-3 py-1 rounded bg-amber-600 text-white font-semibold">Open / Collect</a>
                        <a href="{{ route('schemes.label', $scheme) }}" class="px-3 py-1 rounded border border-slate-300 font-semibold">🏷️ Barcode</a>
                    </div>
                </div>
            </div>
        @empty
            <div class="bg-white rounded-xl border border-slate-200 p-8 text-center text-sm text-slate-500">No schemes {{ $q !== '' ? 'match "' . $q . '"' : 'yet' }}.</div>
        @endforelse
    </div>
</div>
@endsection
