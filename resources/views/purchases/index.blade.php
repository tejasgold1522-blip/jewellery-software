@extends($purchaseLayout ?? 'layouts.app')

@section('header', 'Purchases — Metal & Stock Bought')

@php
    $inr = fn ($v, $d = 2) => \App\Support\Inr::format((float) $v, $d);
    $supplierMap = $suppliers->mapWithKeys(fn ($s) => [$s->id => ['name' => $s->name, 'gstin' => (string) $s->gstin]]);
    $branchGstin = $branches->mapWithKeys(fn ($b) => [$b->id => (string) $b->gstin]);
@endphp

@section('content')
<div class="grid grid-cols-1 xl:grid-cols-5 gap-5 text-sm">
    <!-- Entry -->
    <div class="xl:col-span-2 space-y-5">
        <form action="{{ route($rp . 'purchases.store') }}" method="POST" x-data="purchaseForm()" class="bg-white rounded-xl border border-slate-200 p-5 space-y-3">
            @csrf
            <input type="hidden" name="is_gst" :value="isGst ? 1 : 0">
            <div class="flex items-center justify-between">
                <h2 class="font-bold text-slate-800">Enter purchase bill</h2>
                <div class="inline-flex rounded-lg bg-slate-100 p-0.5 text-xs font-semibold">
                    <button type="button" @click="isGst = true" :class="isGst ? 'bg-emerald-600 text-white' : 'text-slate-600'" class="px-3 py-1.5 rounded-md">GST bill</button>
                    <button type="button" @click="isGst = false" :class="!isGst ? 'bg-slate-800 text-white' : 'text-slate-600'" class="px-3 py-1.5 rounded-md">Non-GST</button>
                </div>
            </div>

            <!-- Supplier -->
            <div class="grid grid-cols-2 gap-2">
                <label class="col-span-2 block"><span class="text-[11px] font-semibold text-slate-600">Supplier</span>
                    <select name="supplier_id" x-model="supplierId" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-2">
                        <option value="">+ New supplier…</option>
                        @foreach($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}{{ $s->gstin ? ' · ' . $s->gstin : '' }}</option>@endforeach
                    </select></label>
                <input x-show="!supplierId" type="text" name="supplier_name" value="{{ old('supplier_name') }}" placeholder="New supplier name" :disabled="!!supplierId" class="bg-white border border-slate-300 rounded-lg px-2 py-2">
                <input x-show="isGst && (!supplierId || !supplierGstin())" type="text" name="supplier_gstin" x-model="gstin" maxlength="15" placeholder="Supplier GSTIN" :disabled="!isGst || (!!supplierId && !!supplierGstin())"
                       class="bg-white border border-slate-300 rounded-lg px-2 py-2 uppercase font-mono text-xs">
            </div>

            <div class="grid grid-cols-3 gap-2">
                <label class="block"><span class="text-[11px] font-semibold text-slate-600">Bill date</span>
                    <input type="date" name="bill_date" value="{{ old('bill_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5"></label>
                <label class="block"><span class="text-[11px] font-semibold text-slate-600">Supplier bill no</span>
                    <input type="text" name="supplier_bill_no" value="{{ old('supplier_bill_no') }}" :required="isGst" placeholder="e.g. GS/114" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5"></label>
                <label class="block"><span class="text-[11px] font-semibold text-slate-600">Branch</span>
                    <select name="branch_id" x-model="branchId" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5">
                        @foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
                    </select></label>
            </div>

            <!-- What was bought -->
            <div class="rounded-lg border border-slate-200 p-3 space-y-2">
                <div class="flex gap-1">
                    @foreach($metals as $m)
                        <button type="button" @click="setMetal('{{ $m }}')" :class="metal === '{{ $m }}' ? 'bg-amber-500 text-slate-950 font-bold' : 'bg-slate-100 text-slate-600'" class="px-3 py-1 rounded-lg text-xs">{{ $m }}</button>
                    @endforeach
                    <input type="hidden" name="metal_type" :value="metal">
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <input type="text" name="item_name" value="{{ old('item_name') }}" placeholder="Item (e.g. Silver bar)" class="col-span-2 bg-white border border-slate-300 rounded-lg px-2 py-1.5">
                    <input type="text" name="hsn" x-model="hsn" placeholder="HSN" class="bg-white border border-slate-300 rounded-lg px-2 py-1.5 font-mono">
                    <label class="block"><span class="text-[11px] font-semibold text-slate-600">Purity</span>
                        <input type="text" name="purity" value="{{ old('purity') }}" placeholder="999 / 22K" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5"></label>
                    <label class="block"><span class="text-[11px] font-semibold text-slate-600">Weight (g)</span>
                        <input type="number" step="0.001" min="0" name="metal_weight" x-model.number="weight" @input="auto()" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5"></label>
                    <label class="block"><span class="text-[11px] font-semibold text-slate-600">Rate / g ₹</span>
                        <input type="number" step="0.01" min="0" name="metal_rate" x-model.number="rate" @input="auto()" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5"></label>
                    <label class="block col-span-3"><span class="text-[11px] font-semibold text-slate-600">Making / other charges ₹</span>
                        <input type="number" step="0.01" min="0" name="making_amount" x-model.number="making" @input="auto()" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5"></label>
                </div>
            </div>

            <!-- Tax -->
            <div x-show="isGst" class="rounded-lg border-2 border-emerald-200 bg-emerald-50/50 p-3 space-y-2">
                <div class="grid grid-cols-3 gap-2">
                    <label class="block"><span class="text-[11px] font-semibold text-slate-600">Taxable value ₹</span>
                        <input type="number" step="0.01" min="0" name="taxable_value" x-model.number="taxable" @input="taxableTyped = true; autoTotal()" :disabled="!isGst" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5 font-semibold"></label>
                    <label class="block"><span class="text-[11px] font-semibold text-slate-600">GST %</span>
                        <select name="gst_rate" x-model.number="gstRate" @change="gstTyped = false; autoTotal()" :disabled="!isGst" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5">
                            @foreach($gstRates as $r)<option value="{{ $r }}">{{ $r }}%</option>@endforeach
                        </select></label>
                    <label class="block"><span class="text-[11px] font-semibold text-slate-600">Supply</span>
                        <select name="gst_type" x-model="gstType" :disabled="!isGst" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5">
                            <option value="intra">CGST + SGST</option><option value="inter">IGST</option>
                        </select></label>
                </div>
                <div class="flex items-end gap-2">
                    <label class="block w-36"><span class="text-[11px] font-semibold text-slate-600">GST amount ₹ (as on bill)</span>
                        <input type="number" step="0.01" min="0" name="gst_amount" :value="gstAmount()" @input="gst = +$event.target.value; gstTyped = true; autoTotal()" :disabled="!isGst" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5 font-semibold"></label>
                    <div class="text-xs text-emerald-800 pb-2" x-text="gstType === 'inter' ? 'IGST ₹' + fmt(gstAmount()) : 'CGST ₹' + fmt(gstAmount() / 2) + ' + SGST ₹' + fmt(gstAmount() / 2)"></div>
                </div>
            </div>

            <div class="grid grid-cols-3 gap-2">
                <label class="block"><span class="text-[11px] font-semibold text-slate-600">Bill total ₹</span>
                    <input type="number" step="0.01" min="0" name="total_amount" x-model.number="total" @input="totalTyped = true" required class="mt-0.5 w-full bg-white border-2 border-amber-400 rounded-lg px-2 py-1.5 text-base font-extrabold"></label>
                <label class="block"><span class="text-[11px] font-semibold text-slate-600">Paid now ₹</span>
                    <input type="number" step="0.01" min="0" name="paid_amount" value="{{ old('paid_amount', 0) }}" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5"></label>
                <label class="block"><span class="text-[11px] font-semibold text-slate-600">Paid by</span>
                    <select name="payment_method" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5">
                        @foreach($methods as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                    </select></label>
            </div>
            <input type="text" name="notes" value="{{ old('notes') }}" placeholder="Notes (optional)" class="w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5">
            <button class="w-full font-extrabold py-2.5 rounded-xl text-white" :class="isGst ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-slate-800 hover:bg-slate-900'"
                    x-text="isGst ? 'Save GST purchase (input GST ₹' + fmt(gstAmount()) + ')' : 'Save non-GST purchase'"></button>
        </form>

        <form action="{{ route($rp . 'suppliers.store') }}" method="POST" class="bg-white rounded-xl border border-slate-200 p-5 space-y-2 text-xs">
            @csrf
            <h2 class="text-sm font-bold text-slate-800">Add supplier</h2>
            <input type="text" name="name" required placeholder="Supplier name" class="w-full border border-slate-300 rounded-lg px-3 py-2">
            <div class="grid grid-cols-2 gap-2">
                <input type="text" name="phone" placeholder="Phone" class="border border-slate-300 rounded-lg px-2.5 py-2">
                <input type="text" name="gstin" maxlength="15" placeholder="GSTIN" class="border border-slate-300 rounded-lg px-2.5 py-2 uppercase font-mono">
            </div>
            <select name="category" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                <option value="gold_supplier">Gold supplier</option>
                <option value="silver_supplier">Silver supplier</option>
                <option value="diamond_supplier">Diamond supplier</option>
                <option value="manufacturer">Jewellery manufacturer</option>
                <option value="other_supplier">Other</option>
            </select>
            <button class="w-full bg-slate-900 text-white font-semibold py-2 rounded-lg">Save supplier</button>
        </form>
    </div>

    <!-- Lists -->
    <div class="xl:col-span-3 space-y-5">
        <div class="grid grid-cols-2 gap-3">
            <div class="bg-white rounded-xl border-2 border-emerald-200 p-4">
                <div class="text-xs text-slate-500">Input GST this month (input tax credit)</div>
                <div class="text-2xl font-extrabold text-emerald-700">₹{{ $inr($itcMonth) }}</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 flex items-center">
                @unless($privateBooks)
                    <a href="{{ route('finance.index') }}" class="text-indigo-700 font-semibold hover:underline text-xs">📥 Download GST report (sales + input tax credit) in Finance →</a>
                @else
                    <div class="text-xs text-slate-500">GST and non-GST purchase bills</div>
                @endunless
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-4 overflow-x-auto">
            <h2 class="font-bold text-slate-800 mb-2">Purchase bills</h2>
            <table class="w-full text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase text-[10px]">
                    <tr><th class="px-2 py-2 text-left">Bill / date</th><th class="px-2 py-2 text-left">Supplier · their bill</th><th class="px-2 py-2 text-left">Item</th>
                        <th class="px-2 py-2 text-right">Taxable</th><th class="px-2 py-2 text-right">GST (ITC)</th><th class="px-2 py-2 text-right">Total</th><th class="px-2 py-2 text-right">Due</th><th></th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($purchaseInvoices as $pi)
                        @php $due = max(0, $pi->total_amount - $pi->paid_amount); @endphp
                        <tr>
                            <td class="px-2 py-2"><div class="font-bold font-mono">{{ $pi->bill_no }}</div><div class="text-slate-500">{{ $pi->bill_date?->format('d-m-Y') }}</div>
                                @if(!$pi->is_gst)<span class="text-[10px] font-bold bg-slate-800 text-white px-1.5 rounded">NON-GST</span>@endif</td>
                            <td class="px-2 py-2"><div class="font-semibold">{{ $pi->supplier->name ?? '' }}</div><div class="text-slate-500">{{ $pi->supplier_bill_no }}</div></td>
                            <td class="px-2 py-2">{{ $pi->item_name ?: $pi->metal_type }}{{ $pi->purity ? ' ' . $pi->purity : '' }}
                                @if((float) $pi->metal_weight > 0)<div class="text-slate-500">{{ number_format($pi->metal_weight, 3) }} g</div>@endif</td>
                            <td class="px-2 py-2 text-right">₹{{ $inr($pi->taxable_value ?: $pi->total_amount) }}</td>
                            <td class="px-2 py-2 text-right font-semibold text-emerald-700">{{ $pi->is_gst ? '₹' . $inr($pi->totalGst() ?: $pi->gst_amount) : '—' }}
                                @if($pi->is_gst)<div class="text-[10px] text-slate-500 font-normal">{{ (float) $pi->gst_rate }}% {{ $pi->gst_type === 'inter' ? 'IGST' : 'C+S' }}</div>@endif</td>
                            <td class="px-2 py-2 text-right font-semibold">₹{{ $inr($pi->total_amount) }}</td>
                            <td class="px-2 py-2 text-right font-semibold {{ $due > 0 ? 'text-rose-600' : 'text-emerald-700' }}">{{ $due > 0 ? '₹' . $inr($due) : 'Paid' }}</td>
                            <td class="px-2 py-2 text-right whitespace-nowrap">
                                @if($due > 0)
                                    <form action="{{ route($rp . 'suppliers.pay') }}" method="POST" class="inline-flex gap-1">
                                        @csrf
                                        <input type="hidden" name="purchase_invoice_id" value="{{ $pi->id }}">
                                        <input type="hidden" name="payment_date" value="{{ date('Y-m-d') }}">
                                        <input type="number" step="0.01" name="amount" value="{{ $due }}" class="border rounded px-1.5 py-0.5 w-20 text-[11px]">
                                        <select name="method" class="border rounded px-1 py-0.5 text-[11px]">@foreach($methods as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                                        <button class="bg-emerald-600 text-white px-2 py-0.5 rounded text-[11px]">Pay</button>
                                    </form>
                                @endif
                                <form action="{{ route($rp . 'purchases.destroy', $pi->id) }}" method="POST" class="inline" onsubmit="return confirm('Delete purchase bill {{ $pi->bill_no }}?');">
                                    @csrf @method('DELETE')
                                    <button class="text-[11px] text-rose-600 hover:underline ml-1">Delete</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-2 py-4 text-slate-500">No purchase bills yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <h3 class="font-bold text-slate-800 mb-2">Suppliers</h3>
            <table class="w-full text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase text-[10px]">
                    <tr><th class="px-2 py-2 text-left">Supplier</th><th class="px-2 py-2 text-left">GSTIN</th><th class="px-2 py-2 text-right">Total billed</th><th class="px-2 py-2 text-right">Outstanding</th><th></th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($suppliers as $s)
                        <tr>
                            <td class="px-2 py-2 font-semibold">{{ $s->name }}</td>
                            <td class="px-2 py-2 font-mono">{{ $s->gstin ?: '—' }}</td>
                            <td class="px-2 py-2 text-right">₹{{ $inr($s->purchase_invoices_sum_total_amount ?? 0, 0) }}</td>
                            <td class="px-2 py-2 text-right text-rose-600 font-semibold">₹{{ $inr(($s->purchase_invoices_sum_total_amount ?? 0) - ($s->purchase_invoices_sum_paid_amount ?? 0), 0) }}</td>
                            <td class="px-2 py-2 text-right">
                                @unless($privateBooks)
                                    <form action="{{ route('suppliers.destroy', $s) }}" method="POST" class="inline" onsubmit="return confirm('Delete supplier {{ $s->name }}?');">
                                        @csrf @method('DELETE')
                                        <button class="text-[11px] text-rose-600 hover:underline">Delete</button>
                                    </form>
                                @endunless
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    function purchaseForm() {
        const suppliers = @json($supplierMap);
        const branchGstin = @json($branchGstin);
        const hsnFor = @json($hsn);
        return {
            isGst: @json(old('is_gst') !== null ? (bool) old('is_gst') : true),
            supplierId: @json((string) old('supplier_id', '')),
            gstin: @json(old('supplier_gstin', '')),
            branchId: @json((string) old('branch_id', $branches->first()?->id)),
            metal: @json(old('metal_type', 'Silver')),
            hsn: @json(old('hsn', $hsn[old('metal_type', 'Silver')] ?? '')),
            weight: @json(old('metal_weight') !== null ? (float) old('metal_weight') : null),
            rate: @json(old('metal_rate') !== null ? (float) old('metal_rate') : null),
            making: @json(old('making_amount') !== null ? (float) old('making_amount') : null),
            taxable: @json(old('taxable_value') !== null ? (float) old('taxable_value') : null),
            gstRate: @json(old('gst_rate') !== null ? (float) old('gst_rate') : 3),
            gst: @json(old('gst_amount') !== null ? (float) old('gst_amount') : null),
            gstType: @json(old('gst_type', 'intra')),
            total: @json(old('total_amount') !== null ? (float) old('total_amount') : null),
            taxableTyped: @json(old('taxable_value') !== null),
            gstTyped: @json(old('gst_amount') !== null && old('gst_amount') !== ''),
            totalTyped: @json(old('total_amount') !== null),
            init() {
                this.$watch('supplierId', () => this.autoSupply());
                this.$watch('gstin', () => this.autoSupply());
                this.$watch('branchId', () => this.autoSupply());
                this.$watch('isGst', () => this.autoTotal());
                this.autoSupply();
            },
            supplierGstin() { return this.supplierId && suppliers[this.supplierId] ? suppliers[this.supplierId].gstin : ''; },
            // Supplier in another state (GSTIN state code differs from the branch's) → IGST
            autoSupply() {
                const s = (this.supplierGstin() || this.gstin || '').slice(0, 2), b = (branchGstin[this.branchId] || '').slice(0, 2);
                if (s.length === 2 && b.length === 2) this.gstType = s === b ? 'intra' : 'inter';
            },
            setMetal(m) { this.metal = m; this.hsn = hsnFor[m] || ''; },
            base() { return Math.round(((+this.weight || 0) * (+this.rate || 0) + (+this.making || 0)) * 100) / 100; },
            auto() { if (!this.taxableTyped && this.base() > 0) this.taxable = this.base(); this.autoTotal(); },
            gstAmount() {
                if (!this.isGst) return 0;
                return this.gstTyped ? (+this.gst || 0) : Math.round((+this.taxable || 0) * (+this.gstRate || 0)) / 100;
            },
            autoTotal() {
                if (this.totalTyped) return;
                const t = this.isGst ? (+this.taxable || 0) + this.gstAmount() : this.base();
                this.total = t > 0 ? Math.round(t) : null;
            },
            fmt(v) { return (+v || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
        };
    }
</script>
@endsection
