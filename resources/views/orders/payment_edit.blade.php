@extends($ordersLayout ?? 'layouts.app')

@section('header', 'Edit receipt ' . $payment->receipt_no)
@section('title', 'Edit receipt ' . $payment->receipt_no)

@section('content')
<div class="mb-4 text-sm"><a href="{{ route($rp . 'show', $order->id) }}" class="text-slate-600 hover:underline">← Back to order {{ $order->order_no }}</a></div>

@if($errors->any())
    <div class="mb-4 max-w-lg bg-rose-50 border border-rose-200 text-rose-800 rounded-lg px-4 py-2 text-sm">
        @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
    </div>
@endif

<form action="{{ route($rp . 'payments.update', [$order->id, $payment->id]) }}" method="POST" x-data="receiptForm()" class="max-w-lg bg-white rounded-xl border border-slate-200 p-5 space-y-3 text-sm">
    @csrf
    @method('PUT')
    <div>
        <h2 class="font-bold text-slate-800">Advance receipt {{ $payment->receipt_no }}</h2>
        <p class="text-xs text-slate-500">{{ $order->order_no }} · {{ $order->customer->name ?? '' }}. The receipt number stays the same.</p>
    </div>
    <div class="grid grid-cols-2 gap-2">
        <label class="block"><span class="text-[11px] font-semibold text-slate-600">Amount ₹</span>
            <input x-show="method !== 'old_metal'" type="number" step="0.01" min="0.01" name="amount" x-model="amount" :required="method !== 'old_metal'" :disabled="method === 'old_metal'"
                   class="mt-0.5 w-full bg-white border-2 border-emerald-300 rounded-lg px-3 py-2 text-lg font-extrabold">
            <div x-show="method === 'old_metal'" x-cloak class="mt-0.5 w-full bg-slate-100 border-2 border-emerald-300 rounded-lg px-3 py-2 text-lg font-extrabold" x-text="omValue().toLocaleString('en-IN')"></div></label>
        <label class="block"><span class="text-[11px] font-semibold text-slate-600">Mode</span>
            <select name="method" x-model="method" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-3 py-2.5">@foreach($methods as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></label>
    </div>
    @include('orders._old_metal')
    <div class="grid grid-cols-2 gap-2">
        <label class="block"><span class="text-[11px] font-semibold text-slate-600">Date received</span>
            <input type="date" name="paid_on" required max="{{ now()->toDateString() }}" value="{{ old('paid_on', $payment->paid_at->toDateString()) }}" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-3 py-2"></label>
        <label class="block"><span class="text-[11px] font-semibold text-slate-600">Reference (optional)</span>
            <input type="text" name="reference" maxlength="60" value="{{ old('reference', $payment->reference) }}" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-3 py-2"></label>
    </div>
    <div class="flex gap-2 pt-1">
        <button name="print" value="1" class="flex-1 bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-2.5 rounded-lg">Save &amp; print</button>
        <button class="flex-1 bg-slate-800 hover:bg-slate-900 text-white font-bold py-2.5 rounded-lg">Save only</button>
    </div>
</form>

<script>
    function receiptForm() {
        const d = {!! json_encode($form) !!};
        return {
            method: d.method,
            amount: d.amount,
            om: d.om,
            omCredited() { const m = +this.om.calc || 100; return +((+this.om.weight || 0) * (+this.om.purity || 0) / m).toFixed(3); },
            omValue() { return Math.round(this.omCredited() * (+this.om.rate || 0)); },
            omUnit() { return this.om.metal === d.order.metal ? d.order.purity : (this.om.metal === 'Gold' ? '24K fine' : '999 fine'); },
            omSetMetal(m) {
                if (m === d.order.metal) { this.om.calc = d.order.touch; this.om.rate = d.order.rate || null; }
                else { this.om.calc = 100; this.om.rate = d.pure[m] || null; }
            },
        };
    }
</script>
@endsection
