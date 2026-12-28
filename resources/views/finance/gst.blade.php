@extends('layouts.app')

@section('header', 'GST Filing — Output GST, Input Tax Credit & Net Payable')

@php
    $inr = fn ($v, $d = 2) => \App\Support\Inr::format((float) $v, $d);
    $sgn = fn ($v) => ((float) $v < 0 ? '−₹' : '₹') . \App\Support\Inr::format(abs((float) $v), 2);
    $o = $gst['output'];
    $itc = $gst['itc'];
    $net = $gst['net'];
    $q = array_filter(['from' => $gst['from'], 'to' => $gst['to'], 'branch_id' => $branchId]);
    $fromC = \Carbon\Carbon::parse($gst['from']);
    $toC = \Carbon\Carbon::parse($gst['to']);
@endphp

@section('content')
<div class="space-y-5 text-sm">
    <!-- Period -->
    <form method="GET" action="{{ route('finance.gst') }}" class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap items-end gap-3">
        <label class="text-xs font-semibold text-slate-600">From
            <input type="date" name="from" value="{{ $gst['from'] }}" class="mt-0.5 block bg-white border border-slate-300 rounded-lg px-2 py-1.5"></label>
        <label class="text-xs font-semibold text-slate-600">To
            <input type="date" name="to" value="{{ $gst['to'] }}" class="mt-0.5 block bg-white border border-slate-300 rounded-lg px-2 py-1.5"></label>
        @if($branches->count() > 1)
            <label class="text-xs font-semibold text-slate-600">Branch
                <select name="branch_id" class="mt-0.5 block bg-white border border-slate-300 rounded-lg px-2 py-1.5">
                    <option value="">All branches</option>
                    @foreach($branches as $b)<option value="{{ $b->id }}" @selected($branchId == $b->id)>{{ $b->name }}</option>@endforeach
                </select></label>
        @endif
        <button class="bg-slate-800 text-white font-semibold px-4 py-2 rounded-lg">Show</button>
        <div class="flex gap-1 text-xs">
            @foreach([0, 1, 2] as $back)
                @php $m = now()->startOfMonth()->subMonthsNoOverflow($back); @endphp
                <a href="{{ route('finance.gst', ['from' => $m->toDateString(), 'to' => $back ? $m->copy()->endOfMonth()->toDateString() : now()->toDateString(), 'branch_id' => $branchId]) }}"
                   class="px-2.5 py-2 rounded-lg font-semibold {{ $gst['from'] === $m->toDateString() ? 'bg-amber-500 text-slate-950' : 'bg-slate-100 hover:bg-slate-200' }}">{{ $m->format('M Y') }}</a>
            @endforeach
        </div>
        <div class="flex-1"></div>
        <a href="{{ route('pos.copies', ['from' => $fromC->toDateString(), 'to' => $toC->toDateString(), 'filing' => 1, 'autoprint' => 1] + array_filter(['branch_id' => $branchId])) }}" target="_blank" rel="noopener"
           class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-5 py-2 rounded-lg">🖨️ Print all duplicate bills</a>
        <a href="{{ route('finance.gst-sales', $q) }}" class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold px-5 py-2 rounded-lg">⬇ Download for filing (Excel)</a>
    </form>

    <div class="text-xs text-slate-500">Period {{ $fromC->format('d-m-Y') }} to {{ $toC->format('d-m-Y') }}</div>

    <!-- Net -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="bg-white rounded-xl border-2 border-indigo-200 p-4">
            <div class="text-xs font-semibold text-indigo-700 uppercase">Output GST (sales)</div>
            <div class="text-2xl font-extrabold text-slate-900 mt-1">₹{{ $inr($o['gst']) }}</div>
            <div class="text-xs text-slate-500 mt-1">{{ $o['count'] }} invoices · taxable ₹{{ $inr($o['taxable']) }}</div>
            <div class="text-[11px] text-slate-500">CGST ₹{{ $inr($o['cgst']) }} · SGST ₹{{ $inr($o['sgst']) }} · IGST ₹{{ $inr($o['igst']) }}</div>
        </div>
        <div class="bg-white rounded-xl border-2 border-emerald-200 p-4">
            <div class="text-xs font-semibold text-emerald-700 uppercase">Input GST (purchases — ITC)</div>
            <div class="text-2xl font-extrabold text-slate-900 mt-1">₹{{ $inr($itc['gst']) }}</div>
            <div class="text-xs text-slate-500 mt-1">{{ $itc['count'] }} purchase bills · taxable ₹{{ $inr($itc['taxable']) }}</div>
            <div class="text-[11px] text-slate-500">CGST ₹{{ $inr($itc['cgst']) }} · SGST ₹{{ $inr($itc['sgst']) }} · IGST ₹{{ $inr($itc['igst']) }}</div>
        </div>
        <div class="rounded-xl p-4 {{ $net['total'] >= 0 ? 'bg-rose-600' : 'bg-emerald-600' }} text-white">
            <div class="text-xs font-semibold uppercase opacity-90">{{ $net['total'] >= 0 ? 'Net GST payable' : 'Credit carried forward' }}</div>
            <div class="text-3xl font-extrabold mt-1">₹{{ $inr(abs($net['total'])) }}</div>
            <div class="text-[11px] opacity-90 mt-1">CGST {{ $sgn($net['cgst']) }} · SGST {{ $sgn($net['sgst']) }} · IGST {{ $sgn($net['igst']) }}</div>
            <div class="text-[10px] opacity-75">Output GST − input tax credit, before setting IGST credit against CGST / SGST</div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <!-- Rate-wise -->
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <h2 class="font-bold text-slate-800 mb-2">Sales — rate-wise (GSTR-1 B2C)</h2>
            <table class="w-full text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase text-[10px]"><tr><th class="px-2 py-1.5 text-left">Rate</th><th class="px-2 text-right">Invoices</th><th class="px-2 text-right">Taxable</th><th class="px-2 text-right">CGST</th><th class="px-2 text-right">SGST</th><th class="px-2 text-right">IGST</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($gst['rateWise'] as $r)
                        <tr><td class="px-2 py-1.5 font-semibold">{{ (float) $r['rate'] }}%</td><td class="px-2 text-right">{{ $r['invoices'] }}</td><td class="px-2 text-right">₹{{ $inr($r['taxable']) }}</td>
                            <td class="px-2 text-right">₹{{ $inr($r['cgst']) }}</td><td class="px-2 text-right">₹{{ $inr($r['sgst']) }}</td><td class="px-2 text-right">₹{{ $inr($r['igst']) }}</td></tr>
                    @empty
                        <tr><td colspan="6" class="px-2 py-3 text-slate-500">No GST sales in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <!-- HSN-wise -->
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <h2 class="font-bold text-slate-800 mb-2">Sales — HSN summary</h2>
            <table class="w-full text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase text-[10px]"><tr><th class="px-2 py-1.5 text-left">HSN</th><th class="px-2 text-left">Description</th><th class="px-2 text-right">Qty (g)</th><th class="px-2 text-right">Taxable</th><th class="px-2 text-right">Total GST</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($gst['hsnWise'] as $r)
                        <tr><td class="px-2 py-1.5 font-mono">{{ $r['hsn'] }}</td><td class="px-2">{{ $r['description'] }}</td><td class="px-2 text-right">{{ number_format($r['weight'], 3) }}</td>
                            <td class="px-2 text-right">₹{{ $inr($r['taxable']) }}</td><td class="px-2 text-right">₹{{ $inr($r['gst']) }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="px-2 py-3 text-slate-500">—</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Sales invoices -->
    <div class="bg-white rounded-xl border border-slate-200 p-4 overflow-x-auto">
        <h2 class="font-bold text-slate-800 mb-2">Sales invoices (output GST)</h2>
        <table class="w-full text-xs">
            <thead class="bg-slate-50 text-slate-500 uppercase text-[10px]">
                <tr><th class="px-2 py-1.5 text-left">Date</th><th class="px-2 text-left">Invoice</th><th class="px-2 text-left">Customer</th><th class="px-2 text-right">Weight</th><th class="px-2 text-right">Taxable</th>
                    <th class="px-2 text-right">CGST</th><th class="px-2 text-right">SGST</th><th class="px-2 text-right">IGST</th><th class="px-2 text-right">Invoice value</th><th class="px-2 text-left">Paid by</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($gst['sales'] as $r)
                    <tr>
                        <td class="px-2 py-1.5 whitespace-nowrap">{{ $r['date']?->format('d-m-Y') }}</td>
                        <td class="px-2 font-mono"><a href="{{ route('pos.invoice', $r['id']) }}" class="text-amber-700 hover:underline">{{ $r['invoice_no'] }}</a></td>
                        <td class="px-2">{{ $r['customer'] }}</td>
                        <td class="px-2 text-right">{{ number_format($r['weight'], 3) }} g</td>
                        <td class="px-2 text-right">₹{{ $inr($r['taxable']) }}</td>
                        <td class="px-2 text-right">₹{{ $inr($r['cgst']) }}</td>
                        <td class="px-2 text-right">₹{{ $inr($r['sgst']) }}</td>
                        <td class="px-2 text-right">₹{{ $inr($r['igst']) }}</td>
                        <td class="px-2 text-right font-semibold">₹{{ $inr($r['value']) }}</td>
                        <td class="px-2">{{ $r['paid_by'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="px-2 py-3 text-slate-500">No GST sales in this period.</td></tr>
                @endforelse
            </tbody>
            @if($o['count'])
                <tfoot class="font-bold border-t-2 border-slate-300"><tr>
                    <td class="px-2 py-1.5" colspan="3">Total · {{ $o['count'] }} invoices</td><td class="px-2 text-right">{{ number_format($o['weight'], 3) }} g</td>
                    <td class="px-2 text-right">₹{{ $inr($o['taxable']) }}</td><td class="px-2 text-right">₹{{ $inr($o['cgst']) }}</td><td class="px-2 text-right">₹{{ $inr($o['sgst']) }}</td>
                    <td class="px-2 text-right">₹{{ $inr($o['igst']) }}</td><td class="px-2 text-right">₹{{ $inr($o['value']) }}</td><td></td></tr></tfoot>
            @endif
        </table>
    </div>

    <!-- Purchases -->
    <div class="bg-white rounded-xl border border-slate-200 p-4 overflow-x-auto">
        <div class="flex items-center justify-between mb-2">
            <h2 class="font-bold text-slate-800">Purchase bills (input tax credit)</h2>
            <a href="{{ route('purchases.index') }}" class="text-xs text-indigo-700 font-semibold hover:underline">+ Enter purchase bill</a>
        </div>
        <table class="w-full text-xs">
            <thead class="bg-slate-50 text-slate-500 uppercase text-[10px]">
                <tr><th class="px-2 py-1.5 text-left">Date</th><th class="px-2 text-left">Supplier bill</th><th class="px-2 text-left">Supplier · GSTIN</th><th class="px-2 text-left">Item</th><th class="px-2 text-right">Taxable</th>
                    <th class="px-2 text-right">CGST</th><th class="px-2 text-right">SGST</th><th class="px-2 text-right">IGST</th><th class="px-2 text-right">Bill total</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($gst['purchases'] as $r)
                    <tr>
                        <td class="px-2 py-1.5 whitespace-nowrap">{{ $r['date']?->format('d-m-Y') }}</td>
                        <td class="px-2"><div class="font-semibold">{{ $r['supplier_bill_no'] }}</div><div class="text-slate-400 font-mono">{{ $r['bill_no'] }}</div></td>
                        <td class="px-2"><div>{{ $r['supplier'] }}</div><div class="font-mono text-slate-500">{{ $r['gstin'] }}</div></td>
                        <td class="px-2">{{ $r['item'] }}</td>
                        <td class="px-2 text-right">₹{{ $inr($r['taxable']) }}</td>
                        <td class="px-2 text-right">₹{{ $inr($r['cgst']) }}</td>
                        <td class="px-2 text-right">₹{{ $inr($r['sgst']) }}</td>
                        <td class="px-2 text-right">₹{{ $inr($r['igst']) }}</td>
                        <td class="px-2 text-right font-semibold">₹{{ $inr($r['total']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="px-2 py-3 text-slate-500">No GST purchase bills in this period.</td></tr>
                @endforelse
            </tbody>
            @if($itc['count'])
                <tfoot class="font-bold border-t-2 border-slate-300"><tr>
                    <td class="px-2 py-1.5" colspan="4">Total · {{ $itc['count'] }} bills</td><td class="px-2 text-right">₹{{ $inr($itc['taxable']) }}</td>
                    <td class="px-2 text-right">₹{{ $inr($itc['cgst']) }}</td><td class="px-2 text-right">₹{{ $inr($itc['sgst']) }}</td><td class="px-2 text-right">₹{{ $inr($itc['igst']) }}</td>
                    <td class="px-2 text-right">₹{{ $inr($itc['total']) }}</td></tr></tfoot>
            @endif
        </table>
    </div>
</div>
@endsection
