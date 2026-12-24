@extends($ordersLayout ?? 'layouts.app')

@php
    $edit = $edit ?? null;
    $val = fn ($field, $default = null) => old($field, $edit ? $edit->{$field} : $default);
    $itemRows = collect(old('items', $edit ? $edit->itemList() : [['name' => old('title', ''), 'weight' => null, 'notes' => '']]))
        ->map(fn ($i) => ['name' => (string) ($i['name'] ?? ''), 'weight' => isset($i['weight']) && (float) $i['weight'] > 0 ? (float) $i['weight'] : null, 'notes' => (string) ($i['notes'] ?? '')])
        ->values()->all() ?: [['name' => '', 'weight' => null, 'notes' => '']];
@endphp
@section('header', $edit ? 'Edit Order ' . $edit->order_no : 'New Custom Design Order')
@section('title', $edit ? 'Edit ' . $edit->order_no : 'New Order')

@section('content')
<form action="{{ $edit ? route($rp . 'update', $edit->id) : route($rp . 'store') }}" method="POST" enctype="multipart/form-data"
      x-data="orderForm()" class="grid grid-cols-1 lg:grid-cols-3 gap-5 text-sm">
    @csrf
    @if($edit)
        @method('PUT')
        <div class="lg:col-span-3 flex items-center gap-3">
            <a href="{{ route($rp . 'show', $edit->id) }}" class="text-slate-600 hover:underline">← Back to order {{ $edit->order_no }}</a>
            <span class="text-xs text-slate-500">Advance receipts are not changed here.</span>
        </div>
    @endif

    @if($errors->any())
        <div class="lg:col-span-3 bg-rose-50 border border-rose-200 text-rose-800 rounded-lg px-4 py-2 text-sm">
            @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
        </div>
    @endif

    <div class="lg:col-span-2 space-y-4">
        @if($edit)
            <div class="bg-white rounded-xl border border-slate-200 p-5 grid grid-cols-1 sm:grid-cols-2 gap-3">
                <label class="block"><span class="text-xs font-semibold text-slate-600">Old bill number <span class="font-normal text-slate-400">— if booked in the old bill book</span></span>
                    <input type="text" name="old_bill_no" value="{{ old('old_bill_no', $edit->old_bill_no) }}" maxlength="40" autocomplete="off" class="mt-1 w-full bg-white border border-slate-300 rounded-lg px-3 py-2 font-bold"></label>
                <label class="block"><span class="text-xs font-semibold text-slate-600">Order date on the old bill</span>
                    <input type="date" name="booked_on" value="{{ old('booked_on', $edit->booked_on?->toDateString()) }}" max="{{ now()->toDateString() }}" class="mt-1 w-full bg-white border border-slate-300 rounded-lg px-3 py-2"></label>
            </div>
        @else
            <div class="rounded-xl border-2 p-4 space-y-3" :class="existing ? 'bg-sky-50 border-sky-300' : 'bg-white border-slate-200'">
                <label class="flex items-center gap-2 font-bold text-slate-800 cursor-pointer">
                    <input type="checkbox" name="existing" value="1" x-model="existing" class="h-4 w-4"> 📒 Existing order (already booked in the old bill book)
                </label>
                <div x-show="existing" x-cloak class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <label class="block"><span class="text-xs font-semibold text-slate-600">Old bill number *</span>
                        <input type="text" name="old_bill_no" value="{{ old('old_bill_no') }}" :disabled="!existing" :required="existing" maxlength="40" autocomplete="off" class="mt-1 w-full bg-white border-2 border-sky-300 rounded-lg px-3 py-2 font-bold"></label>
                    <label class="block"><span class="text-xs font-semibold text-slate-600">Order date on the old bill *</span>
                        <input type="date" name="booked_on" value="{{ old('booked_on') }}" :disabled="!existing" :required="existing" max="{{ now()->toDateString() }}" class="mt-1 w-full bg-white border border-slate-300 rounded-lg px-3 py-2"></label>
                    <p class="sm:col-span-2 text-xs text-slate-600">Enter the rate, amount and delivery date as on the old bill. The advance is saved on the old bill's date.</p>
                </div>
            </div>
        @endif

        <!-- Customer -->
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="font-bold text-slate-800 mb-3">Customer</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <label class="block">
                    <span class="text-xs font-semibold text-slate-600">Mobile *</span>
                    <input type="text" name="customer_phone" x-model="phone" @input="lookup()" list="order-customers" required autofocus autocomplete="off"
                           class="mt-1 w-full bg-white border border-slate-300 rounded-lg px-3 py-2 text-base">
                    <datalist id="order-customers">
                        @foreach($customers as $c)@if($c->phone)<option value="{{ $c->phone }}">{{ $c->name }}</option>@endif @endforeach
                    </datalist>
                </label>
                <label class="block">
                    <span class="text-xs font-semibold text-slate-600">Name <span x-show="known" class="text-emerald-600">· existing customer</span><span x-show="!known && phone.length > 5" class="text-amber-600">· new customer</span></span>
                    <input type="text" name="customer_name" x-model="name" :readonly="known && !editing"
                           class="mt-1 w-full bg-white border border-slate-300 rounded-lg px-3 py-2 text-base" :class="known && !editing ? 'bg-slate-50' : ''">
                </label>
            </div>
        </div>

        <!-- Design -->
        <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-3">
            <h2 class="font-bold text-slate-800">Design</h2>
            <div class="flex flex-wrap gap-3 items-end">
                <div class="inline-flex rounded-xl bg-slate-100 p-1">
                    @foreach(array_keys($purities) as $m)
                        <button type="button" @click="setMetal('{{ $m }}')"
                                :class="metal === '{{ $m }}' ? '{{ $m === 'Gold' ? 'bg-amber-400 text-slate-950' : 'bg-slate-500 text-white' }} shadow font-extrabold' : 'text-slate-600'"
                                class="px-5 py-2 rounded-lg">{{ $m === 'Gold' ? '🟡' : '⚪' }} {{ $m }}</button>
                    @endforeach
                </div>
                <input type="hidden" name="metal_type" :value="metal">
                <label class="block">
                    <span class="text-xs font-semibold text-slate-600">Purity</span>
                    <select name="purity" x-model="purity" @change="rate = rates[metal][purity] || rate" class="mt-1 block bg-white border border-slate-300 rounded-lg px-3 py-2">
                        <template x-for="p in purities[metal]" :key="p"><option :value="p" x-text="p" :selected="p === purity"></option></template>
                    </select>
                </label>
            </div>
            <div>
                <span class="text-xs font-semibold text-slate-600">Items * <span class="font-normal text-slate-400">— one row per piece</span></span>
                <div class="mt-1 space-y-2">
                    <template x-for="(it, i) in items" :key="i">
                        <div class="flex flex-wrap sm:flex-nowrap gap-2 items-center">
                            <span class="w-6 text-center text-xs font-bold text-slate-400" x-text="i + 1"></span>
                            <input type="text" :name="'items[' + i + '][name]'" x-model="it.name" :required="i === 0" placeholder="Item, e.g. Ring, Chain, Bangle pair" maxlength="80"
                                   class="flex-1 min-w-[10rem] bg-white border border-slate-300 rounded-lg px-3 py-2">
                            <input type="number" step="0.001" min="0" :name="'items[' + i + '][weight]'" x-model.number="it.weight" @input="sumWeight()" placeholder="Approx g"
                                   class="w-28 bg-white border border-slate-300 rounded-lg px-3 py-2">
                            <input type="text" :name="'items[' + i + '][notes]'" x-model="it.notes" placeholder="Size / note" maxlength="200"
                                   class="w-36 bg-white border border-slate-300 rounded-lg px-3 py-2">
                            <button type="button" x-show="items.length > 1" @click="items.splice(i, 1); sumWeight()" class="text-rose-600 hover:bg-rose-50 rounded-lg px-2 py-2" title="Remove item">✕</button>
                        </div>
                    </template>
                </div>
                <button type="button" @click="items.push({ name: '', weight: null, notes: '' })" class="mt-2 text-sm font-semibold text-amber-700 hover:underline">+ Add another item</button>
            </div>
            <label class="block">
                <span class="text-xs font-semibold text-slate-600">Description (design, size, stones, finish…)</span>
                <textarea name="design_notes" rows="4" placeholder="Size 14, ruby centre stone, antique finish, name engraving…"
                          class="mt-1 w-full bg-white border border-slate-300 rounded-lg px-3 py-2">{{ $val('design_notes') }}</textarea>
            </label>
            <label class="block">
                <span class="text-xs font-semibold text-slate-600">Stone details <span class="font-normal text-slate-400">(optional — printed for the karigar)</span></span>
                <input type="text" name="stone_details" value="{{ $val('stone_details') }}" maxlength="255" placeholder="e.g. 1 ruby 4mm centre, 12 CZ 2mm"
                       class="mt-1 w-full bg-white border border-slate-300 rounded-lg px-3 py-2">
            </label>

            <div>
                <span class="text-xs font-semibold text-slate-600">Photos (design reference / sketch) — up to 8 <span class="font-normal text-slate-400">· add one by one or several at once</span></span>
                <div class="mt-1 flex flex-wrap gap-3 items-start">
                    @if($edit)
                        @foreach((array) $edit->photos as $i => $ph)
                            <label class="relative w-24 cursor-pointer text-center text-[11px]">
                                <img src="{{ route($rp . 'photo', [$edit->id, $i]) }}" class="w-24 h-24 object-cover rounded-lg border border-slate-200">
                                <span class="mt-0.5 flex items-center justify-center gap-1 text-rose-700"><input type="checkbox" name="remove_photos[]" value="{{ $i }}" class="rounded" @checked(in_array((string) $i, (array) old('remove_photos', []), true))> Remove</span>
                            </label>
                        @endforeach
                    @endif
                    <template x-for="(src, i) in previews" :key="src">
                        <div class="relative">
                            <img :src="src" class="w-24 h-24 object-cover rounded-lg border border-slate-200">
                            <button type="button" @click="removePhoto(i)" title="Remove photo" class="absolute -top-2 -right-2 w-6 h-6 rounded-full bg-rose-600 text-white text-xs font-bold shadow">✕</button>
                        </div>
                    </template>
                    <label x-show="previews.length < maxNew" class="w-24 h-24 rounded-lg border-2 border-dashed border-slate-300 hover:border-amber-400 flex flex-col items-center justify-center cursor-pointer text-slate-500 text-xs text-center">
                        <span class="text-2xl">📷</span><span x-text="previews.length ? 'Add more' : 'Add photos'">Add photos</span>
                        <input type="file" accept="image/*" multiple class="hidden" @change="addPhotos($event)">
                    </label>
                    {{-- The files actually sent: kept in step with the picks above --}}
                    <input type="file" name="photos[]" multiple class="hidden" x-ref="photos">
                </div>
            </div>
        </div>
    </div>

    <div class="space-y-4">
        <!-- Estimate -->
        <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-3">
            <h2 class="font-bold text-slate-800">Estimate</h2>
            <div>
                <span class="text-xs font-semibold text-slate-600">Gold / silver rate</span>
                <input type="hidden" name="rate_type" :value="rateType">
                <div class="mt-1 inline-flex w-full rounded-xl bg-slate-100 p-1 text-sm">
                    <button type="button" @click="rateType = 'fixed'" :class="rateType === 'fixed' ? 'bg-white shadow font-extrabold text-slate-900' : 'text-slate-600'" class="flex-1 py-2 rounded-lg">🔒 Fix today's rate</button>
                    <button type="button" @click="rateType = 'delivery'" :class="rateType === 'delivery' ? 'bg-white shadow font-extrabold text-slate-900' : 'text-slate-600'" class="flex-1 py-2 rounded-lg">📅 Rate on delivery day</button>
                </div>
                <p class="mt-1 text-[11px]" :class="rateType === 'fixed' ? 'text-emerald-700' : 'text-amber-700'"
                   x-text="rateType === 'fixed' ? 'Customer pays this rate even if the market goes up or down.' : 'Customer pays the rate on the day of delivery. Today\'s rate below is only for the estimate.'"></p>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <label class="block"><span class="text-xs font-semibold text-slate-600" x-text="items.length > 1 ? 'Total approx. weight (g)' : 'Approx. weight (g)'">Approx. weight (g)</span>
                    <input type="number" step="0.001" min="0" name="estimated_weight" x-model.number="weight" @input="autoAmount()" :readonly="itemsWeighed()" :class="itemsWeighed() ? 'bg-slate-50' : 'bg-white'" class="mt-1 w-full border border-slate-300 rounded-lg px-3 py-2"></label>
                <label class="block"><span class="text-xs font-semibold text-slate-600" x-text="rateType === 'fixed' ? 'Rate / g (fixed)' : 'Rate / g (today, estimate)'">Rate / g (today)</span>
                    <input type="number" step="0.01" min="0" name="locked_rate" x-model.number="rate" @input="autoAmount()" class="mt-1 w-full bg-white border border-slate-300 rounded-lg px-3 py-2"></label>
                <div class="block col-span-2">
                    <span class="text-xs font-semibold text-slate-600">Wastage <span class="font-normal text-slate-400">— on the whole order</span></span>
                    <div class="mt-1 flex">
                        <select name="wastage_type" x-model="wType" @change="autoAmount()" class="shrink-0 bg-slate-50 border border-r-0 border-slate-300 rounded-l-lg px-2 py-2 text-xs font-semibold">
                            <option value="pct">%</option>
                            <option value="fixed">Fixed g</option>
                        </select>
                        <input x-show="wType === 'pct'" type="number" step="0.01" min="0" max="100" name="wastage_pct" x-model.number="wastage" @input="autoAmount()" :disabled="wType !== 'pct'" placeholder="% of weight" class="w-full min-w-0 bg-white border border-slate-300 rounded-r-lg px-3 py-2">
                        <input x-show="wType === 'fixed'" type="number" step="0.001" min="0" name="wastage_g" x-model.number="wastageG" @input="autoAmount()" :disabled="wType !== 'fixed'" placeholder="grams" class="w-full min-w-0 bg-white border border-slate-300 rounded-r-lg px-3 py-2">
                    </div>
                </div>
                <div class="block col-span-2">
                    <span class="text-xs font-semibold text-slate-600">Making charge</span>
                    <div class="mt-1 flex">
                        <select name="making_charge_type" x-model="mcType" @change="autoAmount()" class="shrink-0 bg-slate-50 border border-r-0 border-slate-300 rounded-l-lg px-2 py-2 text-xs font-semibold">
                            <option value="per_gram">₹ / gram</option>
                            <option value="fixed">Fixed ₹</option>
                        </select>
                        <input type="number" step="0.01" min="0" name="making_charge" x-model.number="mc" @input="autoAmount()" :placeholder="mcType === 'fixed' ? 'Total ₹' : '₹ per g'" class="w-full min-w-0 bg-white border border-slate-300 rounded-r-lg px-3 py-2">
                    </div>
                </div>
                <label class="block"><span class="text-xs font-semibold text-slate-600">Delivery date</span>
                    <input type="date" name="expected_delivery" value="{{ old('expected_delivery', $edit ? $edit->expected_delivery?->toDateString() : now()->addDays(15)->toDateString()) }}" class="mt-1 w-full bg-white border border-slate-300 rounded-lg px-3 py-2"></label>
            </div>
            <label class="block"><span class="text-xs font-semibold text-slate-600">Estimated amount ₹ *</span>
                <input type="number" step="1" min="1" name="estimated_amount" x-model.number="amount" @input="amountTyped = true" required
                       class="mt-1 w-full bg-white border-2 border-amber-300 rounded-lg px-3 py-2 text-lg font-extrabold"></label>
            <p class="text-[11px] text-slate-500">Final bill is made at delivery on the actual weight. GST or non-GST is chosen then.</p>
        </div>

        @if($edit)
            <button class="w-full bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold py-3 rounded-xl text-base">✔ Save changes</button>
        @else
        <!-- Advance -->
        <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-3">
            <h2 class="font-bold text-slate-800" x-text="existing ? 'Advance already paid (total)' : 'Advance received'">Advance received</h2>
            <div class="grid grid-cols-2 gap-3">
                <input type="number" step="1" min="0" name="advance" x-model.number="advance" placeholder="₹ 0" :readonly="method === 'old_metal'"
                       :class="method === 'old_metal' ? 'bg-slate-100' : 'bg-white'" class="border-2 border-emerald-300 rounded-lg px-3 py-2 text-lg font-extrabold">
                <select name="method" x-model="method" @change="if (method === 'old_metal' && !om.rate) omSetMetal(om.metal)" class="bg-white border border-slate-300 rounded-lg px-3 py-2">
                    @foreach($methods as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                </select>
            </div>
            @include('orders._old_metal')
            <input type="text" name="reference" value="{{ old('reference') }}" placeholder="UPI / cheque ref (optional)" class="w-full bg-white border border-slate-300 rounded-lg px-3 py-2">
            <div class="rounded-lg bg-rose-50 border border-rose-200 px-3 py-2 flex justify-between font-bold">
                <span class="text-rose-700">Pending</span>
                <span class="text-rose-700" x-text="'₹' + Math.max(0, (amount || 0) - (advance || 0)).toLocaleString('en-IN')"></span>
            </div>
            <button class="w-full bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold py-3 rounded-xl text-base" x-text="existing ? '✔ Save existing order' : '✔ Book order &amp; print confirmation'">✔ Book order &amp; print confirmation</button>
        </div>
        @endif
    </div>
</form>

<script>
    function orderForm() {
        const customers = @json($customerMap);
        const rates = @json($rates);
        return {
            customers, rates,
            purities: @json($purities),
            editing: @json((bool) $edit),
            existing: @json(!$edit && (old('existing') || (!old('customer_phone') && request()->boolean('existing')))),
            phone: @json(old('customer_phone', $edit?->customer?->phone ?? '')),
            name: @json(old('customer_name', $edit?->customer?->name ?? '')),
            known: false,
            metal: @json($val('metal_type', 'Gold')),
            purity: @json($val('purity', '22K')),
            weight: @json($val('estimated_weight') !== null && (float) $val('estimated_weight') > 0 ? (float) $val('estimated_weight') : null),
            rate: @json($val('locked_rate') !== null && (float) $val('locked_rate') > 0 ? (float) $val('locked_rate') : null),
            rateType: @json($val('rate_type', 'fixed')),
            mc: @json($val('making_charge') !== null && (float) $val('making_charge') > 0 ? (float) $val('making_charge') : null),
            wastage: @json($val('wastage_pct') !== null && (float) $val('wastage_pct') > 0 ? (float) $val('wastage_pct') : null),
            wType: @json($val('wastage_type', 'pct')),
            wastageG: @json($val('wastage_g') !== null && (float) $val('wastage_g') > 0 ? (float) $val('wastage_g') : null),
            items: @json($itemRows),
            itemsWeighed() { return this.items.some(i => (+i.weight || 0) > 0); },
            sumWeight() {
                if (!this.itemsWeighed()) return;
                this.weight = Math.round(this.items.reduce((t, i) => t + (+i.weight || 0), 0) * 1000) / 1000;
                this.autoAmount();
            },
            mcType: @json($val('making_charge_type', 'per_gram')),
            amount: @json($val('estimated_amount') !== null ? (float) $val('estimated_amount') : null),
            advance: @json(old('advance') !== null ? (float) old('advance') : null),
            method: @json(old('method', 'cash')),
            touch: @json(\App\Models\CustomOrder::ORDER_TOUCH),
            om: {
                metal: @json(old('om_metal', old('metal_type', 'Gold'))),
                weight: @json(old('om_weight') !== null ? (float) old('om_weight') : null),
                purity: @json(old('om_purity') !== null ? (float) old('om_purity') : null),
                rate: @json(old('om_rate') !== null ? (float) old('om_rate') : null),
                calc: @json(old('om_calc') !== null ? (float) old('om_calc') : null),
            },
            pureRate(m) { return Math.round(this.rates[m][m === 'Gold' ? '24K' : '999'] || 0); },
            orderMetal() { return this.metal; },
            orderTouch() { return +this.touch[this.purity] || 0; },
            orderRate() { return Math.round(+this.rate || 0); },
            orderPurityName() { return this.purity; },
            omFine() { return +((+this.om.weight || 0) * (+this.om.purity || 0) / 100).toFixed(3); },
            // Old metal matched to the order's purity (e.g. 67% → grams of 22K at 91.6); the match % is editable
            omCredited() { const m = +this.om.calc || 100; return +((+this.om.weight || 0) * (+this.om.purity || 0) / m).toFixed(3); },
            omValue() { return Math.round(this.omCredited() * (+this.om.rate || 0)); },
            omUnit() { return this.om.metal === this.orderMetal() ? this.orderPurityName() : (this.om.metal === 'Gold' ? '24K fine' : '999 fine'); },
            omSetMetal(m) {
                if (m === this.orderMetal()) { this.om.calc = this.orderTouch(); this.om.rate = this.orderRate() || null; }
                else { this.om.calc = 100; this.om.rate = this.pureRate(m) || null; }
            },
            amountTyped: @json(old('estimated_amount') !== null),
            previews: [],
            files: [],
            maxNew: {{ 8 - ($edit ? count((array) $edit->photos) : 0) }},
            init() {
                this.$watch(() => this.method === 'old_metal' ? this.omValue() : null, v => { if (v !== null) this.advance = v; });
                if (!this.purities[this.metal].includes(this.purity)) this.purity = this.purities[this.metal][0];
                if (this.rate === null) this.rate = Math.round(this.rates[this.metal][this.purity] || 0);
                this.lookup();
            },
            lookup() {
                const n = this.customers[this.phone.trim()];
                this.known = !!n;
                if (n) this.name = n;
            },
            setMetal(m) {
                this.metal = m;
                this.purity = m === 'Gold' ? '22K' : '925';
                this.rate = Math.round(this.rates[m][this.purity] || 0);
                this.autoAmount();
            },
            autoAmount() {
                if (this.amountTyped) return;
                const w = +this.weight || 0;
                const rate = +this.rate || 0;
                const wastageWt = this.wType === 'fixed' ? (+this.wastageG || 0) : w * (+this.wastage || 0) / 100;
                const making = this.mcType === 'fixed' ? (+this.mc || 0) : w * (+this.mc || 0);
                if (w > 0) this.amount = Math.round(w * rate + wastageWt * rate + making);
            },
            // Each pick adds to the photos already chosen (up to 8 per order)
            addPhotos(e) {
                for (const f of [...e.target.files]) {
                    if (this.files.length >= this.maxNew) { alert('Up to 8 photos per order.'); break; }
                    this.files.push(f);
                    this.previews.push(URL.createObjectURL(f));
                }
                e.target.value = '';
                this.syncPhotos();
            },
            removePhoto(i) {
                URL.revokeObjectURL(this.previews[i]);
                this.files.splice(i, 1);
                this.previews.splice(i, 1);
                this.syncPhotos();
            },
            syncPhotos() {
                const dt = new DataTransfer();
                this.files.forEach(f => dt.items.add(f));
                this.$refs.photos.files = dt.files;
            },
        };
    }
</script>
@endsection
