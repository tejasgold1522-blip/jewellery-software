@extends('nongst.layout')

@section('header', 'Overview — ' . $from->format('d M Y') . ' to ' . $to->format('d M Y'))

@php
    $inr = fn ($v) => '₹' . \App\Support\Inr::format($v, 2);
    $tabs = ['nongst' => 'Non-GST Bills', 'all' => 'All Bills (GST + Non-GST)', 'receipts' => 'Payments Received', 'customers' => 'Customer Balances'];
@endphp

@section('content')
<div class="space-y-5">
    <form method="GET" class="flex flex-wrap items-end gap-2 text-xs">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div><label class="block text-slate-500">From</label><input type="date" name="from" value="{{ $from->toDateString() }}" class="border border-slate-300 rounded-lg px-2 py-1"></div>
        <div><label class="block text-slate-500">To</label><input type="date" name="to" value="{{ $to->toDateString() }}" class="border border-slate-300 rounded-lg px-2 py-1"></div>
        <button class="bg-indigo-600 text-white px-3 py-1.5 rounded-lg">Apply</button>
        <a href="{{ route('nongst.copies', ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'book' => $tab === 'nongst' ? 'nongst' : 'all']) }}" class="bg-amber-600 hover:bg-amber-700 text-white font-semibold px-3 py-1.5 rounded-lg">⬇ Duplicate copies of bills</a>
    </form>

    <!-- Book comparison -->
    <div class="bg-white border border-slate-200 rounded-xl overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-xs text-slate-500 uppercase">
                <tr><th class="px-4 py-2 text-left">Book</th><th class="px-4 py-2 text-right">Bills</th><th class="px-4 py-2 text-right">Sales</th><th class="px-4 py-2 text-right">GST Collected</th><th class="px-4 py-2 text-right">Payments Received</th><th class="px-4 py-2 text-right">Outstanding (all time)</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach(['gst' => 'GST (Tax Invoices)', 'nongst' => 'Non-GST', 'all' => 'Combined Total'] as $book => $label)
                    <tr class="{{ $book === 'all' ? 'bg-indigo-50/60 font-bold' : '' }} {{ $book === 'nongst' ? 'text-indigo-900' : '' }}">
                        <td class="px-4 py-2.5">{{ $label }}</td>
                        <td class="px-4 py-2.5 text-right">{{ $stats[$book]['bills'] }}</td>
                        <td class="px-4 py-2.5 text-right">{{ $inr($stats[$book]['sales']) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ $inr($stats[$book]['tax']) }}</td>
                        <td class="px-4 py-2.5 text-right text-emerald-700">{{ $inr($stats[$book]['collected']) }}</td>
                        <td class="px-4 py-2.5 text-right text-rose-600">{{ $inr($stats[$book]['outstanding']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="flex flex-wrap gap-1 border-b border-slate-200 text-sm">
        @foreach($tabs as $key => $label)
            <a href="{{ request()->fullUrlWithQuery(['tab' => $key, 'page' => null]) }}" class="px-3 py-2 -mb-px border-b-2 {{ $tab === $key ? 'border-indigo-600 text-indigo-700 font-semibold' : 'border-transparent text-slate-500 hover:text-slate-800' }}">{{ $label }}</a>
        @endforeach
    </div>

    @if(in_array($tab, ['nongst', 'all']))
        <div class="bg-white border border-slate-200 rounded-xl p-4 overflow-x-auto">
            <table class="w-full text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr><th class="px-2 py-2 text-left">Date</th><th class="px-2 py-2 text-left">Bill</th><th class="px-2 py-2 text-left">Book</th><th class="px-2 py-2 text-left">Customer</th><th class="px-2 py-2 text-right">Amount</th><th class="px-2 py-2 text-right">GST</th><th class="px-2 py-2 text-right">Advance / old metal</th><th class="px-2 py-2 text-right">Paid</th><th class="px-2 py-2 text-right">Balance</th><th class="px-2 py-2 text-center">Status</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($invoices as $inv)
                        <tr>
                            <td class="px-2 py-2 whitespace-nowrap">{{ $inv->billed_at->format('d M Y') }}</td>
                            <td class="px-2 py-2 font-medium"><a href="{{ route('nongst.invoice', $inv->id) }}" class="text-indigo-700 hover:underline">{{ $inv->invoice_no }}</a></td>
                            <td class="px-2 py-2"><span class="px-1.5 py-0.5 rounded text-[10px] font-bold {{ $inv->is_gst ? 'bg-amber-100 text-amber-800' : 'bg-indigo-100 text-indigo-800' }}">{{ $inv->is_gst ? 'GST' : 'NON-GST' }}</span></td>
                            <td class="px-2 py-2">
                                @if($inv->customer)
                                    <a href="{{ route('nongst.customer', $inv->customer) }}" class="hover:underline">{{ $inv->customer->name }}</a>
                                @else
                                    Walk-in
                                @endif
                            </td>
                            <td class="px-2 py-2 text-right font-semibold">{{ $inr($inv->saleValue()) }}</td>
                            <td class="px-2 py-2 text-right">{{ $inr($inv->cgst_amount + $inv->sgst_amount + $inv->igst_amount) }}</td>
                            <td class="px-2 py-2 text-right">{{ $inv->adjustedValue() > 0 ? $inr($inv->adjustedValue()) : '' }}</td>
                            <td class="px-2 py-2 text-right">{{ $inr($inv->paid_amount) }}</td>
                            <td class="px-2 py-2 text-right {{ $inv->balance_due > 0 ? 'text-rose-600 font-semibold' : 'text-slate-400' }}">{{ $inr($inv->balance_due) }}</td>
                            <td class="px-2 py-2 text-center">{{ ucfirst($inv->status) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="px-2 py-6 text-center text-slate-400">No bills in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="mt-3">{{ $invoices->links() }}</div>
        </div>
    @elseif($tab === 'receipts')
        <div class="bg-white border border-slate-200 rounded-xl p-4 overflow-x-auto">
            <table class="w-full text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr><th class="px-2 py-2 text-left">Date</th><th class="px-2 py-2 text-left">Receipt</th><th class="px-2 py-2 text-left">Book</th><th class="px-2 py-2 text-left">Customer</th><th class="px-2 py-2 text-left">Mode</th><th class="px-2 py-2 text-right">Amount</th><th class="px-2 py-2 text-right">Advance left</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($receipts as $r)
                        <tr>
                            <td class="px-2 py-2 whitespace-nowrap">{{ $r->received_at->format('d M Y') }}</td>
                            <td class="px-2 py-2 font-medium">{{ $r->receipt_no }}</td>
                            <td class="px-2 py-2"><span class="px-1.5 py-0.5 rounded text-[10px] font-bold {{ $r->is_gst ? 'bg-amber-100 text-amber-800' : 'bg-indigo-100 text-indigo-800' }}">{{ $r->is_gst ? 'GST' : 'NON-GST' }}</span></td>
                            <td class="px-2 py-2"><a href="{{ route('nongst.customer', $r->customer_id) }}" class="hover:underline">{{ $r->customer->name ?? '-' }}</a></td>
                            <td class="px-2 py-2">{{ strtoupper($r->method) }} {{ $r->reference_no }}</td>
                            <td class="px-2 py-2 text-right font-semibold text-emerald-700">{{ $inr($r->amount) }}</td>
                            <td class="px-2 py-2 text-right">{{ $r->unallocated_amount > 0 ? $inr($r->unallocated_amount) : '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-2 py-6 text-center text-slate-400">No customer receipts in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <p class="text-[11px] text-slate-400 mt-2">Walk-in payments taken directly at billing are included in "Payments Received" above but have no receipt.</p>
        </div>
    @else
        <div class="bg-white border border-slate-200 rounded-xl p-4 overflow-x-auto">
            <table class="w-full text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr><th class="px-2 py-2 text-left">Customer</th><th class="px-2 py-2 text-right">GST Due</th><th class="px-2 py-2 text-right">Non-GST Due</th><th class="px-2 py-2 text-right">Total Due</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($customerBalances as $cb)
                        <tr>
                            <td class="px-2 py-2 font-medium"><a href="{{ route('nongst.customer', $cb->customer_id) }}" class="text-indigo-700 hover:underline">{{ $cb->customer->name ?? '#' . $cb->customer_id }}</a></td>
                            <td class="px-2 py-2 text-right">{{ $inr($cb->gst_due) }}</td>
                            <td class="px-2 py-2 text-right">{{ $inr($cb->nongst_due) }}</td>
                            <td class="px-2 py-2 text-right font-semibold text-rose-600">{{ $inr($cb->total_due) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-2 py-6 text-center text-slate-400">No outstanding balances.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
