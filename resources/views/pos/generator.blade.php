@extends('nongst.layout')

@section('header', 'Bill Generator — Silver')
@section('title', 'Bill Generator')

@section('content')
<form action="{{ route('nongst.generator.store') }}" method="POST" x-data="billGen()" class="space-y-4 text-sm" @submit="if (!confirm('Generate ' + filled().length + ' GST bills dated ' + billDate.split('-').reverse().join('-') + ', totalling ₹' + fmt(sum('all')) + '?')) $event.preventDefault()">
    @csrf

    @if($errors->any())
        <div class="bg-rose-50 border border-rose-200 text-rose-800 rounded-lg px-4 py-2">
            @foreach(collect($errors->all())->unique()->take(6) as $e)<div>{{ $e }}</div>@endforeach
        </div>
    @endif

    <p class="text-xs text-slate-500">For sales that were paid (UPI / cash) but not billed. Enter who paid how much — each bill's silver weight and making charge are worked out so the bill total equals the amount received. No wastage, no stone.</p>

    <!-- Settings for the whole batch -->
    <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap items-end gap-3">
        <!-- One date for every bill in this batch -->
        <label class="block rounded-xl border-2 px-3 py-1.5" :class="billDate !== today ? 'border-amber-500 bg-amber-50' : 'border-slate-200'">
            <span class="text-[11px] font-bold uppercase" :class="billDate !== today ? 'text-amber-800' : 'text-slate-500'">Bill date <span x-show="billDate !== today">· ⏪ back-dated</span></span>
            <input type="date" name="bill_date" x-model="billDate" max="{{ now()->toDateString() }}" required class="mt-0.5 block bg-white border border-slate-300 rounded-lg px-2 py-1.5 font-semibold">
        </label>
        <div class="rounded-xl border-2 border-emerald-500 bg-emerald-50 px-3 py-2">
            <span class="block font-bold text-emerald-800">GST Tax Invoices</span>
            <span class="block text-[11px] text-slate-500">Amount includes 3% GST · A5</span>
        </div>
        <select name="gst_type" class="bg-white border border-slate-300 rounded-lg px-2 py-2 text-xs">
            <option value="intra">CGST + SGST</option><option value="inter">IGST</option>
        </select>
        <label class="block"><span class="text-[11px] font-semibold text-slate-500 uppercase">Silver purity</span>
            <select name="purity" x-model="purity" @change="rate = rates[purity]" class="mt-0.5 block bg-white border border-slate-300 rounded-lg px-3 py-2">
                @foreach($purities as $p)<option value="{{ $p }}" @selected(old('purity', '925') === $p)>{{ $p }}</option>@endforeach
            </select></label>
        <label class="block"><span class="text-[11px] font-semibold text-slate-500 uppercase">Rate / g</span>
            <input type="number" step="0.01" min="0" name="rate" x-model.number="rate" required class="mt-0.5 block w-28 bg-white border border-slate-300 rounded-lg px-3 py-2 font-bold"></label>
        <label class="block"><span class="text-[11px] font-semibold text-slate-500 uppercase">Making / g (approx.)</span>
            <input type="number" step="0.01" min="0" name="mc_per_gram" x-model.number="mc" class="mt-0.5 block w-28 bg-white border border-slate-300 rounded-lg px-3 py-2 font-bold"></label>
        <label class="block flex-1 min-w-[160px]"><span class="text-[11px] font-semibold text-slate-500 uppercase">Item name on bill</span>
            <input type="text" name="item_name" value="{{ old('item_name', 'Silver Ornament') }}" class="mt-0.5 block w-full bg-white border border-slate-300 rounded-lg px-3 py-2"></label>
    </div>

    <!-- Paste many at once -->
    <details class="bg-white rounded-xl border border-slate-200 px-4 py-2">
        <summary class="cursor-pointer font-semibold text-slate-700">📋 Paste a list (from WhatsApp / Excel / UPI statement)</summary>
        <div class="mt-2 space-y-2">
            <p class="text-xs text-slate-500">One person per line: <b>mobile, name, amount, upi/cash</b> (commas or tabs). Mode is optional (UPI if left out).
                Split payment: add the UPI part, e.g. <b>12000, upi 10000</b> (or the cash part, <b>cash 2000</b>) — the rest is the other mode.</p>
            <textarea x-model="pasteText" rows="5" placeholder="9876543210, Ramesh, 2500, upi&#10;9123456780, Sunita, 1800, cash&#10;9988776655, Kumar, 12000, upi 10000" class="w-full bg-white border border-slate-300 rounded-lg px-3 py-2 font-mono text-xs"></textarea>
            <button type="button" @click="paste()" class="bg-slate-800 text-white px-4 py-1.5 rounded-lg font-semibold text-xs">Add these rows</button>
        </div>
    </details>

    <!-- Rows -->
    <div class="bg-white rounded-xl border border-slate-200 p-4 overflow-x-auto">
        <table class="w-full">
            <thead class="text-[11px] uppercase text-slate-500">
                <tr class="border-b border-slate-200">
                    <th class="py-2 text-left w-8">#</th>
                    <th class="py-2 px-1 text-left">Mobile</th>
                    <th class="py-2 px-1 text-left">Name</th>
                    <th class="py-2 px-1 text-right">Amount ₹</th>
                    <th class="py-2 px-1 text-left">Paid by</th>
                    <th class="py-2 px-1 text-left">UPI ref</th>
                    <th class="py-2 px-1 text-right bg-indigo-50">Weight</th>
                    <th class="py-2 px-1 text-right bg-indigo-50">MC / g</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <template x-for="(row, i) in rows" :key="row.key">
                    <tr class="border-b border-slate-100">
                        <td class="py-1 text-slate-400" x-text="i + 1"></td>
                        <td class="px-1"><input type="text" :name="`rows[${i}][phone]`" x-model="row.phone" @input="lookup(row)" list="gen-customers" autocomplete="off" class="w-32 bg-white border border-slate-300 rounded px-2 py-1"></td>
                        <td class="px-1"><input type="text" :name="`rows[${i}][name]`" x-model="row.name" class="w-40 bg-white border border-slate-300 rounded px-2 py-1"></td>
                        <td class="px-1"><input type="number" step="1" min="1" :name="`rows[${i}][amount]`" x-model.number="row.amount" @keydown.enter.prevent="addRow(true)" class="w-28 bg-white border-2 border-emerald-300 rounded px-2 py-1 text-right font-bold"></td>
                        <td class="px-1">
                            <input type="hidden" :name="`rows[${i}][mode]`" :value="row.mode">
                            <div class="inline-flex rounded-lg bg-slate-100 p-0.5 text-xs">
                                <button type="button" @click="row.mode = 'upi'" :class="row.mode === 'upi' ? 'bg-indigo-600 text-white font-bold' : 'text-slate-600'" class="px-2.5 py-1 rounded-md">UPI</button>
                                <button type="button" @click="row.mode = 'cash'" :class="row.mode === 'cash' ? 'bg-emerald-600 text-white font-bold' : 'text-slate-600'" class="px-2.5 py-1 rounded-md">Cash</button>
                                <button type="button" @click="row.mode = 'split'" :class="row.mode === 'split' ? 'bg-amber-500 text-slate-950 font-bold' : 'text-slate-600'" class="px-2.5 py-1 rounded-md">Split</button>
                            </div>
                            <div x-show="row.mode === 'split'" class="mt-1 flex items-center gap-1 text-xs">
                                <span class="text-indigo-700 font-semibold">UPI ₹</span>
                                <input type="number" step="1" min="1" :name="`rows[${i}][upi_amount]`" x-model.number="row.upi" :disabled="row.mode !== 'split'"
                                       class="w-24 bg-white border border-indigo-300 rounded px-2 py-0.5 text-right font-semibold">
                                <span class="text-emerald-700 font-semibold" x-text="'+ Cash ₹' + fmt(cashPart(row))"
                                      :class="cashPart(row) <= 0 && +row.upi > 0 ? 'text-rose-600' : ''"></span>
                            </div>
                        </td>
                        <td class="px-1"><input type="text" :name="`rows[${i}][reference]`" x-model="row.reference" x-show="row.mode !== 'cash'" placeholder="optional" class="w-28 bg-white border border-slate-300 rounded px-2 py-1 text-xs"></td>
                        <td class="px-1 text-right font-semibold bg-indigo-50/50" x-text="plan(row) ? plan(row).weight.toFixed(3) + ' g' : '—'"></td>
                        <td class="px-1 text-right bg-indigo-50/50" x-text="plan(row) ? '₹' + plan(row).mc.toFixed(2) : '—'"></td>
                        <td class="px-1 text-right"><button type="button" @click="rows.splice(i, 1); if (!rows.length) addRow()" class="text-rose-500 hover:text-rose-700 text-xs">✕</button></td>
                    </tr>
                </template>
            </tbody>
        </table>
        <datalist id="gen-customers">@foreach($customerMap as $phone => $n)<option value="{{ $phone }}">{{ $n }}</option>@endforeach</datalist>
        <button type="button" @click="addRow(true)" class="mt-2 text-indigo-600 font-semibold hover:underline text-xs">+ Add person (Enter on amount)</button>
    </div>

    <!-- Totals -->
    <div class="bg-slate-900 text-white rounded-xl p-4 flex flex-wrap items-center gap-6">
        <div><div class="text-[11px] uppercase text-slate-400">Bills</div><div class="text-xl font-extrabold" x-text="filled().length"></div></div>
        <div><div class="text-[11px] uppercase text-slate-400">UPI</div><div class="text-xl font-extrabold" x-text="'₹' + fmt(sum('upi'))"></div></div>
        <div><div class="text-[11px] uppercase text-slate-400">Cash</div><div class="text-xl font-extrabold" x-text="'₹' + fmt(sum('cash'))"></div></div>
        <div><div class="text-[11px] uppercase text-slate-400">Total</div><div class="text-2xl font-extrabold text-amber-400" x-text="'₹' + fmt(sum('all'))"></div></div>
        <div><div class="text-[11px] uppercase text-slate-400">Silver weight</div><div class="text-xl font-extrabold" x-text="totalWeight().toFixed(3) + ' g'"></div></div>
        <div class="flex-1"></div>
        <button class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-extrabold px-6 py-3 rounded-xl" :disabled="!filled().length">⚡ Generate bills</button>
    </div>
</form>

<script>
    function billGen() {
        const today = @json(now()->toDateString());
        const oldRows = @json(old('rows', []));
        let key = 0;
        const blank = (r = {}) => ({ key: ++key, phone: r.phone || '', name: r.name || '', amount: r.amount ? +r.amount : null, mode: r.mode || 'upi', reference: r.reference || '',
                                       upi: (r.upi ?? r.upi_amount) ? +(r.upi ?? r.upi_amount) : null });
        return {
            today,
            customers: @json($customerMap),
            rates: @json($rates),
            isGst: true,
            billDate: @json(old('bill_date', now()->toDateString())),
            purity: @json(old('purity', '925')),
            rate: null,
            mc: @json(old('mc_per_gram') !== null ? (float) old('mc_per_gram') : 10),
            rows: oldRows.length ? oldRows.map(blank) : [blank()],
            pasteText: '',
            init() { this.rate = @json(old('rate') !== null ? (float) old('rate') : null) ?? Math.round(this.rates[this.purity] * 100) / 100; },
            addRow(focus = false) {
                const last = this.rows[this.rows.length - 1];
                this.rows.push(blank({ mode: last ? last.mode : 'upi' }));
                if (focus) this.$nextTick(() => document.querySelector(`[name="rows[${this.rows.length - 1}][phone]"]`)?.focus());
            },
            lookup(row) { const n = this.customers[row.phone.trim()]; if (n) row.name = n; },
            plan(row) {
                const a = Math.round(+row.amount || 0), r = +this.rate || 0, m = +this.mc || 0;
                if (a <= 0 || r <= 0) return null;
                const taxable = this.isGst ? a / 1.03 : a;
                const w = Math.floor(taxable / (r + m) * 1000) / 1000;
                if (w < 0.001) return null;
                return { weight: w, mc: Math.max(0, (taxable - w * r) / w) };
            },
            filled() { return this.rows.filter(r => +r.amount > 0); },
            cashPart(row) { return Math.round(+row.amount || 0) - Math.round(+row.upi || 0); },
            // Split rows count their UPI part under UPI and the rest under Cash
            part(r, mode) {
                const a = Math.round(+r.amount);
                if (mode === 'all') return a;
                if (r.mode === 'split') return mode === 'upi' ? Math.round(+r.upi || 0) : this.cashPart(r);
                return r.mode === mode ? a : 0;
            },
            sum(mode) { return this.filled().reduce((s, r) => s + this.part(r, mode), 0); },
            totalWeight() { return this.filled().reduce((s, r) => s + (this.plan(r)?.weight || 0), 0); },
            fmt(v) { return (+v).toLocaleString('en-IN'); },
            paste() {
                const added = [];
                this.pasteText.split(/\r?\n/).forEach(line => {
                    if (!line.trim()) return;
                    // Split on tabs/semicolons and on commas — but not a comma inside an amount like 2,350 or 1,25,000
                    line = line.replace(/(\d{10}),/g, '$1;'); // a 10-digit mobile followed by a comma is never part of an amount
                    const parts = line.split(/[\t;]+|,\s+|(?<!\d),|,(?!\d)/).map(s => s.trim()).filter(Boolean);
                    let phone = '', name = '', amount = null, mode = 'upi', upiPart = null, cashGiven = null;
                    parts.forEach(p => {
                        const low = p.toLowerCase();
                        const sp = low.match(/^(upi|cash|split)\s*[:=]?\s*₹?\s*([\d,]+)$/); // "upi 10000" / "cash 2000" → split payment
                        if (sp) { const v = Math.round(+sp[2].replace(/,/g, '')); if (sp[1] === 'cash') cashGiven = v; else upiPart = v; }
                        else if (low === 'upi' || low === 'cash') mode = low;
                        else if (/^\+?\d[\d\s]{8,}$/.test(p)) phone = p.replace(/\D/g, '').slice(-10);
                        else if (/^₹?\s*[\d,]+(\.\d+)?$/.test(p)) amount = Math.round(+p.replace(/[₹,\s]/g, ''));
                        else name = name ? name + ' ' + p : p;
                    });
                    if (!amount) return;
                    if (cashGiven !== null && upiPart === null) upiPart = amount - cashGiven;
                    if (upiPart !== null) {
                        if (upiPart >= amount) { mode = 'upi'; upiPart = null; }          // all of it by UPI
                        else if (upiPart <= 0) { mode = 'cash'; upiPart = null; }         // all of it in cash
                        else mode = 'split';
                    }
                    if (!name && this.customers[phone]) name = this.customers[phone];
                    added.push(blank({ phone, name, amount, mode, upi: upiPart }));
                });
                if (!added.length) { alert('No amounts found in the pasted text.'); return; }
                this.rows = this.rows.filter(r => +r.amount > 0 || r.phone).concat(added);
                this.pasteText = '';
            },
        };
    }
</script>
@endsection
