<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $invoice->is_gst ? 'Tax Invoice ' . $invoice->invoice_no : 'Estimate' }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @if($invoice->is_gst)
            @page { size: A5 portrait; margin: 8mm; }
            .sheet { width: 132mm; min-height: 190mm; }
        @else
            @page { size: 80mm auto; margin: 2mm; }
            .sheet { width: 72mm; font-family: Arial, Helvetica, sans-serif; font-size: 12px !important; line-height: 1.3 !important; font-weight: 600; color: #000; }
            /* Thermal heads can't print grey: everything solid black and heavy */
            .sheet * { color: #000 !important; }
            .sheet .font-bold, .sheet .font-semibold, .sheet .font-extrabold { font-weight: 800 !important; }
            .sheet .text-\[10px\] { font-size: 11px !important; }
        @endif
        @media print {
            body { background: #fff !important; }
            .sheet { box-shadow: none !important; border: 0 !important; margin: 0 !important; padding: 0 !important; }
        }
        .dash { border-top: 1.5px dashed #000; }
    </style>
</head>
<body class="bg-slate-200 text-slate-900 antialiased">
@php
    $gstTotal = $invoice->cgst_amount + $invoice->sgst_amount + $invoice->igst_amount;
    $inr = fn ($v) => \App\Support\Inr::format((float) $v, 2);
@endphp

<div class="no-print sticky top-0 z-10 bg-slate-900 text-white px-4 py-2 flex flex-wrap items-center justify-between gap-2 text-sm">
    <span class="font-semibold">{{ $invoice->is_gst ? 'Tax Invoice ' . $invoice->invoice_no . ' · A5' : 'Estimate · Thermal 80mm' }}</span>
    <div class="flex gap-2">
        <button onclick="window.print()" class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-4 py-1.5 rounded-lg">🖨️ Print (Ctrl+P)</button>
        <a href="{{ $backUrl }}" id="new-bill" class="bg-white/10 hover:bg-white/20 px-4 py-1.5 rounded-lg font-semibold">+ New Bill (F2)</a>
    </div>
</div>

@if($invoice->is_gst)
    {{-- ================= A5 TAX INVOICE ================= --}}
    <div class="sheet mx-auto my-6 bg-white shadow-lg p-6 text-[11px] leading-snug">
        <div class="text-center border-b-2 border-slate-800 pb-2">
            @if($businessLogo)
                <img src="{{ $businessLogo }}" alt="{{ $businessName }}" class="mx-auto mb-1 h-[72px] max-w-[240px] object-contain">
            @endif
            <div class="text-lg font-extrabold tracking-wide">{{ strtoupper($businessName) }}</div>
            @if(!empty($businessTagline) && $businessTagline !== 'Jewellery Suite')<div class="text-[11px] italic font-semibold -mt-0.5 mb-0.5">{{ $businessTagline }}</div>@endif
            <div>{{ $invoice->branch->address }}{{ $invoice->branch->city ? ', ' . $invoice->branch->city : '' }}{{ $invoice->branch->state ? ', ' . $invoice->branch->state : '' }}</div>
            <div>Ph: {{ $invoice->branch->phone }} · GSTIN: <strong>{{ $invoice->branch->gstin }}</strong></div>
            <div class="mt-1.5 inline-block border border-slate-800 px-3 py-0.5 font-bold tracking-widest">TAX INVOICE</div>
        </div>

        <div class="grid grid-cols-2 gap-2 py-2 border-b border-slate-300">
            <div>
                <div class="text-slate-500">Billed to</div>
                <div class="font-bold">{{ $invoice->customer->name ?? 'Cash Customer' }}</div>
                @if($invoice->customer?->phone)<div>Ph: {{ $invoice->customer->phone }}</div>@endif
                @if($invoice->customer?->address)<div>{{ $invoice->customer->address }}</div>@endif
                @if($invoice->customer?->pan_number)<div>PAN: {{ $invoice->customer->pan_number }}</div>@endif
            </div>
            <div class="text-right">
                <div>Invoice No: <strong>{{ $invoice->invoice_no }}</strong></div>
                <div>Date: {{ $invoice->billed_at->format('d-m-Y h:i A') }}</div>
                <div>Supply: {{ $invoice->igst_amount > 0 ? 'Inter-state' : 'Intra-state' }}</div>
            </div>
        </div>

        <table class="w-full mt-2 border-collapse">
            <thead>
                <tr class="border-y border-slate-800 text-[10px] uppercase">
                    <th class="py-1 text-left">#</th>
                    <th class="py-1 text-left">Item</th>
                    <th class="py-1 text-left">HSN</th>
                    <th class="py-1 text-right">Wt (g)</th>
                    <th class="py-1 text-right">Rate</th>
                    <th class="py-1 text-right">MC</th>
                    <th class="py-1 text-right">Taxable</th>
                </tr>
            </thead>
            <tbody>
                @foreach($invoice->items as $i => $item)
                    <tr class="border-b border-slate-200 align-top">
                        <td class="py-1">{{ $i + 1 }}</td>
                        <td class="py-1">{{ $item->product_name }}<div class="text-[10px] text-slate-500">{{ $item->metal_type }} {{ $item->purity }}</div>
                            @if($item->stone_weight > 0)<div class="text-[10px] text-slate-600">Gross {{ \App\Support\Inr::format($item->gross_weight, 3) }} − Stone {{ \App\Support\Inr::format($item->stone_weight, 3) }} = Net {{ \App\Support\Inr::format($item->net_weight, 3) }} g</div>@endif
                            @if($item->wastage_value > 0)<div class="text-[10px] text-slate-600">Wastage {{ (float) $item->wastage_pct }}% ({{ \App\Support\Inr::format($item->wastage_weight, 3) }} g) ₹{{ $inr($item->wastage_value) }}</div>@endif
                        </td>
                        <td class="py-1">7113</td>
                        <td class="py-1 text-right">{{ \App\Support\Inr::format($item->net_weight, 3) }}</td>
                        <td class="py-1 text-right">{{ $inr($item->metal_rate) }}</td>
                        <td class="py-1 text-right">{{ $inr($item->making_charge_amount) }}</td>
                        <td class="py-1 text-right font-semibold">{{ $inr($item->taxable_value) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="flex justify-between gap-4 mt-3">
            <div class="flex-1 text-[10px]">
                <div class="text-slate-500">Amount in words</div>
                <div class="font-semibold">{{ $amountInWords }}</div>
                <div class="mt-2 text-slate-500">Total weight: {{ \App\Support\Inr::format($invoice->items->sum('net_weight'), 3) }} g</div>
            </div>
            <div class="w-52 space-y-0.5">
                <div class="flex justify-between"><span>Taxable value</span><span>{{ $inr($invoice->subtotal) }}</span></div>
                @if($invoice->discount_amount > 0)
                    <div class="flex justify-between"><span>Less: discount</span><span>- {{ $inr($invoice->discount_amount) }}</span></div>
                @endif
                @if($invoice->igst_amount > 0)
                    <div class="flex justify-between"><span>IGST @ 3%</span><span>{{ $inr($invoice->igst_amount) }}</span></div>
                @else
                    <div class="flex justify-between"><span>CGST @ 1.5%</span><span>{{ $inr($invoice->cgst_amount) }}</span></div>
                    <div class="flex justify-between"><span>SGST @ 1.5%</span><span>{{ $inr($invoice->sgst_amount) }}</span></div>
                @endif
                <div class="flex justify-between"><span>Round off</span><span>{{ $inr($invoice->round_off) }}</span></div>
                @if($invoice->advance_adjusted > 0)
                    <div class="flex justify-between font-bold border-t border-slate-400 pt-0.5"><span>Invoice value</span><span>₹{{ $inr($invoice->grand_total + $invoice->advance_adjusted) }}</span></div>
                    <div class="flex justify-between"><span>Less advance received</span><span>- ₹{{ $inr($invoice->advance_adjusted) }}</span></div>
                @endif
                <div class="flex justify-between border-t-2 border-slate-800 pt-1 text-[13px] font-extrabold"><span>{{ $invoice->advance_adjusted > 0 ? 'Net payable' : 'Grand Total' }}</span><span>₹{{ $inr($invoice->grand_total) }}</span></div>
                <div class="flex justify-between text-slate-600"><span>Paid</span><span>{{ $inr($invoice->paid_amount) }}</span></div>
                @foreach($invoice->payments->groupBy('method') as $method => $rows)
                    <div class="flex justify-between text-[10px] text-slate-600 pl-2"><span>{{ ['cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card', 'bank_transfer' => 'Bank', 'cheque' => 'Cheque'][$method] ?? ucfirst($method) }}{{ $rows->pluck('reference_no')->filter()->isNotEmpty() ? ' (' . $rows->pluck('reference_no')->filter()->implode(', ') . ')' : '' }}</span><span>{{ $inr($rows->sum('amount')) }}</span></div>
                @endforeach
                @if($invoice->balance_due > 0)
                    <div class="flex justify-between font-bold"><span>Balance due</span><span>{{ $inr($invoice->balance_due) }}</span></div>
                @endif
            </div>
        </div>

        <div class="flex justify-between items-end mt-10 text-[10px]">
            <div class="text-slate-500 max-w-[60%]">Goods once sold will be taken back or exchanged as per shop policy. Subject to local jurisdiction.</div>
            <div class="text-center">
                <div class="border-t border-slate-800 pt-1 px-4">For {{ $businessName }}<br>Authorised Signatory</div>
            </div>
        </div>
    </div>
@else
    {{-- ================= THERMAL ESTIMATE: no shop name, no GST ================= --}}
    <div class="sheet mx-auto my-6 bg-white shadow-lg p-3 text-[11px] leading-tight">
        <div class="text-center text-base font-extrabold tracking-[0.3em] py-1">ESTIMATE</div>
        <div class="dash my-1"></div>
        <div class="flex justify-between"><span>No: {{ \Illuminate\Support\Str::afterLast($invoice->invoice_no, '-') }}</span><span>{{ $invoice->billed_at->format('d-m-Y h:i A') }}</span></div>
        @if($invoice->customer)
            <div>Name: {{ $invoice->customer->name }}</div>
            <div>Mob: {{ $invoice->customer->phone }}</div>
        @endif
        <div class="dash my-1"></div>

        @foreach($invoice->items as $i => $item)
            <div class="py-0.5">
                <div class="flex justify-between font-bold"><span>{{ $i + 1 }}. {{ $item->product_name }}</span><span>{{ $item->purity }}</span></div>
                <div class="flex justify-between"><span>{{ \App\Support\Inr::format($item->net_weight, 3) }}g x {{ $inr($item->metal_rate) }}</span><span>{{ $inr($item->metal_value) }}</span></div>
                @if($item->stone_weight > 0)
                    <div>Gross {{ \App\Support\Inr::format($item->gross_weight, 3) }} - Stone {{ \App\Support\Inr::format($item->stone_weight, 3) }}</div>
                @endif
                @if($item->wastage_value > 0)
                    <div class="flex justify-between"><span>Wastage {{ (float) $item->wastage_pct }}% ({{ \App\Support\Inr::format($item->wastage_weight, 3) }}g)</span><span>{{ $inr($item->wastage_value) }}</span></div>
                @endif
                @if($item->making_charge_amount > 0)
                    <div class="flex justify-between"><span>MC{{ $item->making_charge_type === 'per_gram' ? ' @' . $inr($item->making_charge_rate) . '/g' : '' }}</span><span>{{ $inr($item->making_charge_amount) }}</span></div>
                @endif
                <div class="flex justify-between font-semibold"><span></span><span>{{ $inr($item->line_total) }}</span></div>
            </div>
        @endforeach

        <div class="dash my-1"></div>
        <div class="flex justify-between"><span>Total Wt</span><span>{{ \App\Support\Inr::format($invoice->items->sum('net_weight'), 3) }} g</span></div>
        @if($invoice->discount_amount > 0)
            <div class="flex justify-between"><span>Discount</span><span>- {{ $inr($invoice->discount_amount) }}</span></div>
        @endif
        @if(abs($invoice->round_off) > 0)
            <div class="flex justify-between"><span>Round off</span><span>{{ $inr($invoice->round_off) }}</span></div>
        @endif
        @if($invoice->exchangeLines->isNotEmpty())
            <div class="dash my-1"></div>
            <div class="font-bold">Old metal exchange</div>
            @foreach($invoice->exchangeLines as $ex)
                <div class="flex justify-between">
                    <span>{{ $ex->metal_type }}{{ $ex->purity ? ' ' . $ex->purity : '' }} {{ \App\Support\Inr::format($ex->weight, 3) }}g{{ $ex->rate ? ' x ' . $inr($ex->rate) : '' }}</span>
                    <span>- {{ $inr($ex->amount) }}</span>
                </div>
            @endforeach
        @endif
        @if($invoice->advance_adjusted > 0)
            <div class="flex justify-between font-bold"><span>Bill value</span><span>{{ $inr($invoice->grand_total + $invoice->advance_adjusted) }}</span></div>
            <div class="flex justify-between"><span>Less advance</span><span>- {{ $inr($invoice->advance_adjusted) }}</span></div>
        @endif
        <div class="flex justify-between text-sm font-extrabold py-0.5"><span>TOTAL</span><span>{{ $inr($invoice->grand_total) }}</span></div>
        <div class="flex justify-between"><span>Paid</span><span>{{ $inr($invoice->paid_amount) }}</span></div>
        @if($invoice->balance_due > 0)
            <div class="flex justify-between font-bold"><span>Balance</span><span>{{ $inr($invoice->balance_due) }}</span></div>
        @endif
        <div class="dash my-1"></div>
        <div class="text-center text-[10px] pb-2">Thank you</div>
    </div>
@endif

<script>
    document.addEventListener('keydown', (e) => {
        if (e.key === 'F2') { e.preventDefault(); document.getElementById('new-bill').click(); }
    });
    @if($autoprint)
        window.addEventListener('load', () => setTimeout(() => window.print(), 300));
    @endif
</script>
</body>
</html>
