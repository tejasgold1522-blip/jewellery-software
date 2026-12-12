@extends('nongst.layout')

@section('header', 'Edit exchange ' . $voucher)

@section('content')
<form action="{{ route('nongst.bullion.exchange.update', $voucher) }}" method="POST" x-data="exchangeEdit()" class="bg-white border border-slate-200 rounded-xl p-5 space-y-3 text-xs"
      onsubmit="return confirm('Save changes to {{ $voucher }}? Its old lines will be replaced.')">
    @csrf
    @method('PUT')

    @if($errors->any())
        <div class="rounded-lg border border-rose-300 bg-rose-50 px-3 py-2 text-rose-800 font-semibold">{{ $errors->first() }}</div>
    @endif

    <div class="grid grid-cols-1 md:grid-cols-4 gap-2">
        <label class="block md:col-span-2"><span class="block text-slate-500 mb-1">Party</span>
            <select name="customer_id" required class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                @foreach($customers as $c)
                    <option value="{{ $c->id }}" @selected(old('customer_id', $form['customer_id']) == $c->id)>{{ $c->name }} ({{ $c->phone }})</option>
                @endforeach
            </select></label>
        <label class="block"><span class="block text-slate-500 mb-1">Date</span>
            <input type="date" name="entry_date" value="{{ old('entry_date', $form['entry_date']) }}" required class="w-full border border-slate-300 rounded-lg px-2 py-1.5"></label>
        <label class="block"><span class="block text-slate-500 mb-1">Metal</span>
            <select name="metal" x-model="metal" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                <option value="Gold">Gold</option><option value="Silver">Silver</option>
            </select></label>
    </div>

    <div class="space-y-2 border border-amber-200 bg-amber-50/50 rounded-lg p-3">
        <div class="flex items-center justify-between">
            <span class="font-semibold text-slate-700">Impure bars received</span>
            <button type="button" @click="addBar()" class="px-2.5 py-1 rounded-lg border border-dashed border-amber-500 text-amber-800 font-semibold hover:bg-amber-100">+ Add bar</button>
        </div>
        <table class="w-full">
            <thead class="text-[10px] uppercase text-slate-500">
                <tr><th class="text-left w-6">#</th><th class="text-left px-1">Weight (g)</th><th class="text-left px-1">Touch %</th><th class="text-left px-1">Fine to credit (g) — edit to round</th><th></th></tr>
            </thead>
            <tbody>
                <template x-for="(b, i) in bars" :key="b.key">
                    <tr>
                        <td class="font-semibold text-slate-500" x-text="i + 1"></td>
                        <td class="px-1 py-0.5"><input type="number" step="0.001" min="0" :name="`bars[${i}][gross_weight]`" x-model.number="b.gross" @input="b.fineEdit = ''" @keydown.enter.prevent="addBar()" class="w-full border border-slate-300 rounded-lg px-2 py-1.5 bg-white"></td>
                        <td class="px-1 py-0.5"><input type="number" step="0.01" min="0" max="100" :name="`bars[${i}][purity_pct]`" x-model.number="b.purity" @input="b.fineEdit = ''" class="w-full border border-slate-300 rounded-lg px-2 py-1.5 bg-white"></td>
                        <td class="px-1 py-0.5">
                            <input type="number" step="0.001" min="0" :name="`bars[${i}][fine_override]`" x-model="b.fineEdit" :placeholder="barCalc(b).toFixed(3)"
                                   @focus="if (b.fineEdit === '') b.fineEdit = barCalc(b).toFixed(3); $event.target.select()"
                                   class="w-full border-2 border-amber-400 bg-amber-50 rounded-lg px-2 py-1.5 font-semibold">
                            <div class="text-[10px] text-slate-500">Actual: <span x-text="barCalc(b).toFixed(4)"></span> g · not printed</div>
                        </td>
                        <td class="text-right"><button type="button" x-show="bars.length > 1" @click="bars.splice(i, 1)" class="text-rose-500 hover:text-rose-700 px-1" title="Remove bar">✕</button></td>
                    </tr>
                </template>
            </tbody>
            <tfoot>
                <tr class="border-t border-amber-200 font-bold">
                    <td></td>
                    <td class="px-1 pt-1" x-text="barsGross().toFixed(3) + ' g'"></td>
                    <td class="px-1 pt-1 text-slate-500 font-semibold" x-text="bars.length + (bars.length === 1 ? ' bar' : ' bars')"></td>
                    <td class="px-1 pt-1" x-text="'Fine ' + fine().toFixed(3) + ' g'"></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>

        <div class="grid grid-cols-2 md:grid-cols-5 gap-2">
            <label class="block"><span class="block text-slate-500 mb-1">Pure metal purity %</span>
                <input type="number" step="0.01" min="0" max="100" name="pure_purity" x-model.number="purePurity" class="w-full border border-slate-300 rounded-lg px-2 py-1.5"></label>
            <label class="block"><span class="block text-slate-500 mb-1">Pure weight given (g)</span>
                <input type="number" step="0.001" min="0" name="pure_weight" x-model="pureWeight" :placeholder="autoPure().toFixed(3)" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                <span class="block text-[10px] text-slate-400 mt-0.5">Blank = full fine value
                    <button type="button" class="underline text-amber-700" @click="pureWeight = ''">recalculate</button></span></label>
            <label class="block"><span class="block text-slate-500 mb-1">Metal charge (g per kg)</span>
                <input type="number" step="0.001" min="0" max="500" name="metal_charge_per_kg" x-model.number="perKg" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                <span class="block text-[10px] text-slate-500 mt-0.5">Kept: <b x-text="metalCharge().toFixed(3) + ' g'"></b></span></label>
            <label class="block"><span class="block text-slate-500 mb-1">Refining / labour ₹</span>
                <input type="number" step="0.01" min="0" name="exchange_charge" value="{{ old('exchange_charge', $form['exchange_charge'] ?: '') }}" class="w-full border border-slate-300 rounded-lg px-2 py-1.5"></label>
            <div><span class="block text-slate-500 mb-1">Metal balance effect</span>
                <div class="px-2 py-1.5 rounded-lg border font-semibold"
                     :class="Math.abs(exNet()) < 0.0005 ? 'bg-slate-50 border-slate-200' : (exNet() > 0 ? 'bg-rose-50 border-rose-200 text-rose-700' : 'bg-emerald-50 border-emerald-200 text-emerald-700')"
                     x-text="Math.abs(exNet()) < 0.0005 ? 'Even' : Math.abs(exNet()).toFixed(3) + ' g ' + (exNet() > 0 ? 'to collect' : 'to give')"></div></div>
        </div>
        <div class="text-[11px] text-slate-600">
            Fine received <strong x-text="fine().toFixed(3) + ' g'"></strong> ·
            <template x-if="metalCharge() > 0"><span>Metal charge <strong x-text="'− ' + metalCharge().toFixed(3) + ' g'"></strong> ·</span></template>
            Pure given <strong x-text="pureGross().toFixed(3) + ' g @ ' + (purePurity || 0) + '%'"></strong>
            = fine <strong x-text="pureFine().toFixed(3) + ' g'"></strong>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
        <label class="block"><span class="block text-slate-500 mb-1">Charge received now ₹</span>
            <input type="number" step="0.01" min="0" name="settled_now" value="{{ old('settled_now', $form['settled_now'] ?: '') }}" class="w-full border border-slate-300 rounded-lg px-2 py-1.5"></label>
        <label class="block"><span class="block text-slate-500 mb-1">Payment mode</span>
            <select name="payment_method" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                @foreach(['cash' => 'Cash', 'bank_transfer' => 'Bank / RTGS / NEFT', 'upi' => 'UPI', 'cheque' => 'Cheque'] as $k => $l)
                    <option value="{{ $k }}" @selected(old('payment_method', $form['payment_method']) === $k)>{{ $l }}</option>
                @endforeach
            </select></label>
        <label class="block"><span class="block text-slate-500 mb-1">Reference</span>
            <input name="reference_no" value="{{ old('reference_no', $form['reference_no']) }}" class="w-full border border-slate-300 rounded-lg px-2 py-1.5"></label>
    </div>
    <input name="notes" value="{{ old('notes', $form['notes']) }}" placeholder="Notes (optional)" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">

    <div class="flex flex-wrap items-center gap-3">
        <button class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-5 py-2 rounded-lg">Save changes</button>
        <label class="flex items-center gap-1.5"><input type="checkbox" name="print_slip" value="1"> Print thermal slip after saving</label>
        <a href="{{ route('nongst.bullion.party', $form['customer_id']) }}" class="ml-auto text-slate-600 hover:underline">Cancel</a>
    </div>
</form>
@endsection

@push('scripts')
<script>
function exchangeEdit() {
    const start = @json(old('bars') ? collect(old('bars'))->map(fn ($b) => ['gross' => (float) ($b['gross_weight'] ?? 0), 'purity' => (float) ($b['purity_pct'] ?? 0), 'fineEdit' => (string) ($b['fine_override'] ?? '')])->values() : $form['bars']);
    let key = 0;
    return {
        metal: @json(old('metal', $form['metal'])),
        bars: start.map(b => ({ key: ++key, gross: b.gross, purity: b.purity, fineEdit: b.fineEdit || '' })),
        purePurity: @json((float) old('pure_purity', $form['pure_purity'])),
        pureWeight: @json((string) old('pure_weight', $form['pure_weight'])),
        perKg: @json((float) old('metal_charge_per_kg', $form['per_kg'])),
        addBar() {
            const last = this.bars[this.bars.length - 1];
            this.bars.push({ key: ++key, gross: null, purity: last ? last.purity : 99.9, fineEdit: '' });
            this.$nextTick(() => document.querySelector(`[name="bars[${this.bars.length - 1}][gross_weight]"]`)?.focus());
        },
        barCalc(b) { return +((b.gross || 0) * (b.purity || 0) / 100).toFixed(4); },
        barFine(b) { return b.fineEdit !== '' && b.fineEdit !== null ? +(+b.fineEdit || 0).toFixed(3) : +this.barCalc(b).toFixed(3); },
        barsGross() { return +this.bars.reduce((t, b) => t + (+b.gross || 0), 0).toFixed(3); },
        fine() { return +this.bars.reduce((t, b) => t + this.barFine(b), 0).toFixed(3); },
        metalCharge() { return +((this.fine() / 1000) * (+this.perKg || 0)).toFixed(3); },
        autoPure() { return (this.purePurity || 0) > 0 ? (this.fine() - this.metalCharge()) * 100 / this.purePurity : 0; },
        pureGross() { return this.pureWeight === '' || this.pureWeight === null ? +this.autoPure().toFixed(3) : (+this.pureWeight || 0); },
        pureFine() { return +(this.pureGross() * (this.purePurity || 0) / 100).toFixed(3); },
        exNet() { return +(this.pureFine() + this.metalCharge() - this.fine()).toFixed(3); },
    };
}
</script>
@endpush
