@extends('nongst.layout')

@section('header', 'Bill Generator — Bills made')
@section('title', 'Bills generated')

@php($inr = fn ($v, $d = 0) => \App\Support\Inr::format((float) $v, $d))

@section('content')
<div class="space-y-4 text-sm">
    <div class="flex flex-wrap items-center gap-3">
        <a href="{{ route('nongst.generator.print') }}" class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-extrabold px-5 py-2.5 rounded-xl">🖨️ Print all {{ $invoices->count() }} bills (A5)</a>
        <a href="{{ route('nongst.generator.index') }}" class="bg-white border border-slate-300 hover:bg-slate-50 font-semibold px-4 py-2.5 rounded-xl">+ Generate more</a>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
        <table class="w-full">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="text-left px-3 py-2">Bill no</th>
                    <th class="text-left px-3 py-2">Date</th>
                    <th class="text-left px-3 py-2">Customer</th>
                    <th class="text-right px-3 py-2">Weight</th>
                    <th class="text-right px-3 py-2">Rate</th>
                    <th class="text-right px-3 py-2">MC / g</th>
                    <th class="text-right px-3 py-2">GST</th>
                    <th class="text-right px-3 py-2">Total</th>
                    <th class="text-left px-3 py-2">Paid by</th>
                    <th></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($invoices as $inv)
                    @php($it = $inv->items->first())
                    <tr>
                        <td class="px-3 py-2 font-mono font-bold">{{ $inv->invoice_no }}</td>
                        <td class="px-3 py-2">{{ $inv->billed_at->format('d-m-Y') }}</td>
                        <td class="px-3 py-2">{{ $inv->customer->name ?? ($inv->customer_name ?: 'Walk-in') }}<div class="text-xs text-slate-500">{{ $inv->customer->phone ?? '' }}</div></td>
                        <td class="px-3 py-2 text-right">{{ number_format($it->net_weight ?? 0, 3) }} g</td>
                        <td class="px-3 py-2 text-right">₹{{ $inr($it->metal_rate ?? 0, 2) }}</td>
                        <td class="px-3 py-2 text-right">₹{{ $inr($it->making_charge_rate ?? 0, 2) }}</td>
                        <td class="px-3 py-2 text-right">₹{{ $inr($inv->cgst_amount + $inv->sgst_amount + $inv->igst_amount, 2) }}</td>
                        <td class="px-3 py-2 text-right font-bold">₹{{ $inr($inv->grand_total) }}</td>
                        @php($paidBy = $inv->payments->pluck('method')->merge(\App\Models\CustomerReceipt::where('notes', 'Paid at billing of ' . $inv->invoice_no)->pluck('method'))->unique())
                        <td class="px-3 py-2">{{ $paidBy->map(fn ($m) => $modes[$m] ?? ucfirst($m))->implode(', ') }}</td>
                        <td class="px-3 py-2 text-right"><a href="{{ route('nongst.invoice.print', $inv->id) }}" class="text-indigo-600 hover:underline">🖨️ Print</a></td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot class="bg-slate-50 font-bold">
                <tr>
                    <td class="px-3 py-2" colspan="3">{{ $invoices->count() }} bills</td>
                    <td class="px-3 py-2 text-right">{{ number_format($invoices->sum(fn ($i) => $i->items->sum('net_weight')), 3) }} g</td>
                    <td colspan="2"></td>
                    <td class="px-3 py-2 text-right">₹{{ $inr($invoices->sum(fn ($i) => $i->cgst_amount + $i->sgst_amount + $i->igst_amount), 2) }}</td>
                    <td class="px-3 py-2 text-right">₹{{ $inr($invoices->sum('grand_total')) }}</td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
@endsection
