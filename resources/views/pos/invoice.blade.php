@extends($layout ?? 'layouts.app')

@php($invoiceRoute = $invoiceRoute ?? 'pos.invoice')
@section('header', ($invoice->is_gst ? 'Tax Invoice — ' : 'Non-GST Bill — ') . $invoice->invoice_no)

@section('content')
<div class="space-y-4">
    <div class="no-print flex flex-wrap items-center justify-between gap-3">
        <div class="flex gap-2">
            <a href="{{ route($invoiceRoute, ['invoice' => $invoice->id, 'format' => 'a4']) }}" class="px-3 py-1.5 rounded-lg text-xs font-medium {{ $format === 'a4' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-300' }}">A4 Tax Invoice</a>
            <a href="{{ route($invoiceRoute, ['invoice' => $invoice->id, 'format' => 'thermal']) }}" class="px-3 py-1.5 rounded-lg text-xs font-medium {{ $format === 'thermal' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-300' }}">80mm Thermal Receipt</a>
        </div>
        <div class="flex gap-2">
            <a href="{{ $invoice->is_gst ? route('quick.print', $invoice->id) : route('nongst.invoice.print', $invoice->id) }}" class="bg-slate-900 hover:bg-black text-white px-4 py-1.5 rounded-lg text-xs font-semibold">{{ $invoice->is_gst ? '🖨️ A5 Tax Invoice' : '🖨️ Thermal Estimate' }}</a>
            <button onclick="window.print()" class="bg-amber-600 hover:bg-amber-700 text-white px-4 py-1.5 rounded-lg text-xs font-semibold">🖨️ Print Invoice</button>
            @if(!$invoice->is_gst && !in_array($invoice->status, ['cancelled', 'estimate']))
                <form action="{{ route('nongst.invoice.cancel', $invoice->id) }}" method="POST" onsubmit="return confirm('Cancel this bill and restore stock?')">
                    @csrf
                    <button class="bg-white border border-rose-300 text-rose-700 px-3 py-1.5 rounded-lg text-xs font-medium">Cancel Bill</button>
                </form>
            @endif
            <a href="{{ $backUrl ?? route('pos.index') }}" class="bg-white border border-slate-300 px-3 py-1.5 rounded-lg text-xs font-medium">← Back</a>
        </div>
    </div>

    <div class="bg-white border border-slate-200 rounded-xl p-6 mx-auto {{ $format === 'thermal' ? 'max-w-[340px] text-xs' : 'max-w-4xl text-sm' }}">
        <div class="text-center border-b border-slate-200 pb-4 mb-4">
            @if($invoice->is_gst && $businessLogo && $format !== 'thermal')
                <img src="{{ $businessLogo }}" alt="{{ $businessName }}" class="mx-auto mb-1 h-20 max-w-[260px] object-contain">
            @endif
            <div class="text-xl font-bold text-slate-900">{{ strtoupper($businessName) }}</div>
            @if($invoice->is_gst && !empty($businessTagline) && $businessTagline !== 'Jewellery Suite')<div class="text-xs italic font-semibold text-slate-600">{{ $businessTagline }}</div>@endif
            <div class="text-xs text-slate-500">{{ $invoice->branch->name }} · {{ $invoice->branch->address }}, {{ $invoice->branch->city }}</div>
            @if($invoice->is_gst)
                <div class="text-xs text-slate-500">GSTIN: {{ $invoice->branch->gstin }} · Ph: {{ $invoice->branch->phone }}</div>
                <div class="mt-2 inline-block px-3 py-0.5 rounded bg-amber-100 text-amber-800 font-semibold text-xs uppercase">{{ $invoice->invoice_type }} Invoice</div>
            @else
                <div class="text-xs text-slate-500">Ph: {{ $invoice->branch->phone }}</div>
                <div class="mt-2 inline-block px-3 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold text-xs uppercase">Estimate</div>
            @endif
            @if($invoice->status === 'cancelled')
                <div class="mt-2 text-rose-600 font-bold text-xs uppercase">Cancelled</div>
            @endif
        </div>

        <div class="grid grid-cols-2 gap-4 mb-4 text-xs">
            <div>
                <div><span class="text-slate-500">Invoice No:</span> <span class="font-bold">{{ $invoice->invoice_no }}</span></div>
                <div><span class="text-slate-500">Date:</span> {{ $invoice->billed_at->format('d M Y') }}</div>
                <div><span class="text-slate-500">Salesperson:</span> {{ $invoice->salesperson->name ?? '-' }}</div>
            </div>
            <div class="text-right">
                <div><span class="text-slate-500">Customer:</span> <span class="font-bold">{{ $invoice->billedToName('Walk-in Customer') }}</span></div>
                @if($invoice->isB2b())
                    <div><span class="text-slate-500">GSTIN:</span> <span class="font-bold">{{ $invoice->buyer_gstin }}</span></div>
                    @if($invoice->buyer_address)<div>{{ $invoice->buyer_address }}</div>@endif
                    @if($invoice->placeOfSupply())<div><span class="text-slate-500">Place of supply:</span> {{ $invoice->placeOfSupply() }}</div>@endif
                @endif
                <div><span class="text-slate-500">Phone:</span> {{ $invoice->customer->phone ?? '-' }}</div>
                <div><span class="text-slate-500">PAN:</span> {{ $invoice->customer->pan_number ?? '-' }}</div>
            </div>
        </div>

        <table class="w-full border-collapse text-xs mb-4">
            <thead>
                <tr class="border-y border-slate-300 bg-slate-50">
                    <th class="py-2 px-2 text-left">Item / HUID</th>
                    <th class="py-2 px-2 text-right">Net Wt</th>
                    <th class="py-2 px-2 text-right">Rate</th>
                    <th class="py-2 px-2 text-right">Making</th>
                    <th class="py-2 px-2 text-right">GST</th>
                    <th class="py-2 px-2 text-right">Total</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($invoice->items as $item)
                    <tr>
                        <td class="py-2 px-2">
                            <div class="font-medium">{{ $item->product_name }} ({{ $item->purity }})</div>
                            @if($item->inventoryItem?->huid)
                                <div class="text-[10px] text-slate-500">HUID: {{ $item->inventoryItem->huid }}</div>
                            @endif
                        </td>
                        <td class="py-2 px-2 text-right">{{ \App\Support\Inr::format($item->net_weight, 3) }}g</td>
                        <td class="py-2 px-2 text-right">₹{{ \App\Support\Inr::format($item->metal_rate, 0) }}</td>
                        <td class="py-2 px-2 text-right">₹{{ \App\Support\Inr::format($item->making_charge_amount, 2) }}</td>
                        <td class="py-2 px-2 text-right">₹{{ \App\Support\Inr::format($item->gst_amount, 2) }}</td>
                        <td class="py-2 px-2 text-right font-semibold">₹{{ \App\Support\Inr::format($item->line_total, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="border-t border-slate-300 pt-3 space-y-1 text-xs max-w-xs ml-auto">
            <div class="flex justify-between"><span>Taxable Subtotal:</span><span>₹{{ \App\Support\Inr::format($invoice->subtotal, 2) }}</span></div>
            @if($invoice->cgst_amount > 0)
                <div class="flex justify-between"><span>CGST (1.5%):</span><span>₹{{ \App\Support\Inr::format($invoice->cgst_amount, 2) }}</span></div>
                <div class="flex justify-between"><span>SGST (1.5%):</span><span>₹{{ \App\Support\Inr::format($invoice->sgst_amount, 2) }}</span></div>
            @endif
            @if($invoice->igst_amount > 0)
                <div class="flex justify-between"><span>IGST (3%):</span><span>₹{{ \App\Support\Inr::format($invoice->igst_amount, 2) }}</span></div>
            @endif
            @if($invoice->old_gold_deduction > 0)
                <div class="flex justify-between text-emerald-700"><span>Old Gold Exchange:</span><span>- ₹{{ \App\Support\Inr::format($invoice->old_gold_deduction, 2) }}</span></div>
                @if(! $invoice->is_gst)
                    @foreach($invoice->exchangeLines as $ex)
                        <div class="flex justify-between text-[11px] text-emerald-700/80 pl-3">
                            <span>{{ $ex->metal_type }}{{ $ex->purity ? ' ' . $ex->purity : '' }} · {{ \App\Support\Inr::format($ex->weight, 3) }} g{{ $ex->rate ? ' @ ₹' . \App\Support\Inr::format($ex->rate, 2) : '' }}</span>
                            <span>₹{{ \App\Support\Inr::format($ex->amount, 2) }}</span>
                        </div>
                    @endforeach
                @endif
            @endif
            <div class="flex justify-between text-base font-bold border-t border-slate-300 pt-1.5">
                <span>Grand Total:</span><span>₹{{ \App\Support\Inr::format($invoice->grand_total, 2) }}</span>
            </div>
            <div class="flex justify-between text-slate-600"><span>Paid against this bill:</span><span>₹{{ \App\Support\Inr::format($invoice->paid_amount, 2) }}</span></div>
            @if($invoice->balance_due > 0)
                <div class="flex justify-between text-rose-600 font-semibold"><span>Balance Due:</span><span>₹{{ \App\Support\Inr::format($invoice->balance_due, 2) }}</span></div>
            @endif
            @if($invoice->customer && !in_array($invoice->status, ['cancelled', 'estimate']))
                @php($allocator = app(\App\Services\ReceivableAllocator::class))
                @php($accountDue = $allocator->dueFor($invoice->customer, $invoice->is_gst))
                @php($accountAdvance = $allocator->advanceFor($invoice->customer, $invoice->is_gst))
                <div class="flex justify-between text-slate-700 border-t border-dashed border-slate-300 pt-1.5 mt-1.5"><span>Total account balance:</span><span class="font-semibold">₹{{ \App\Support\Inr::format($accountDue, 2) }}</span></div>
                @if($accountAdvance > 0)
                    <div class="flex justify-between text-emerald-700"><span>Advance with us:</span><span>₹{{ \App\Support\Inr::format($accountAdvance, 2) }}</span></div>
                @endif
            @endif
        </div>

        @if($invoice->payments->isNotEmpty())
            <div class="mt-4 text-[11px] text-slate-500">
                <div class="font-semibold text-slate-600 mb-1">Payments adjusted to this bill</div>
                @foreach($invoice->payments as $p)
                    <div class="flex justify-between"><span>{{ $p->paid_at->format('d M Y') }} · {{ strtoupper($p->method) }} {{ $p->reference_no ? '· ' . $p->reference_no : '' }}</span><span>₹{{ \App\Support\Inr::format($p->amount, 2) }}</span></div>
                @endforeach
            </div>
        @endif

        <div class="mt-6 pt-3 border-t border-slate-200 text-center text-[11px] text-slate-500">
            Thank you for shopping with {{ $businessName ?? 'JewelERP' }}. BIS 100% Hallmarked Jewellery.
        </div>
    </div>
</div>
@endsection

