@extends('layouts.app')

@section('header', 'Fast Billing')

@section('content')
<form x-data="quickBill()" action="{{ route('quick.store') }}" method="POST"
      @keydown.window.f9.prevent="submit()" @keydown.window.ctrl.s.prevent="submit()"
      @keydown.window.alt.g.prevent="setMetal('Gold')" @keydown.window.alt.s.prevent="setMetal('Silver')"
      @keydown.window.alt.n.prevent="addRow(true)" x-ref="form"
      class="grid grid-cols-1 xl:grid-cols-4 gap-5">
    @csrf
    <input type="hidden" name="is_gst" :value="isGst ? 1 : 0">

    <div class="xl:col-span-3 space-y-4">
        <!-- Metal tabs + bill type -->
        <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-4">
            <div class="inline-flex rounded-xl bg-slate-100 p-1">
                <button type="button" @click="setMetal('Gold')"
                        :class="metal === 'Gold' ? 'bg-amber-500 text-white shadow' : 'text-slate-600 hover:text-slate-900'"
                        class="px-6 py-2 rounded-lg text-sm font-bold transition">🟡 Gold <span class="text-[10px] font-normal opacity-75">Alt+G</span></button>
                <button type="button" @click="setMetal('Silver')"
                        :class="metal === 'Silver' ? 'bg-slate-500 text-white shadow' : 'text-slate-600 hover:text-slate-900'"
                        class="px-6 py-2 rounded-lg text-sm font-bold transition">⚪ Silver <span class="text-[10px] font-normal opacity-75">Alt+S</span></button>
            </div>

            <label class="flex items-center gap-3 cursor-pointer select-none rounded-xl border-2 px-4 py-2 transition"
                   :class="isGst ? 'border-emerald-500 bg-emerald-50' : 'border-slate-300 bg-slate-50'">
                <input type="checkbox" x-model="isGst" class="w-5 h-5 accent-emerald-600">
                <span>
                    <span class="block text-sm font-bold" :class="isGst ? 'text-emerald-800' : 'text-slate-700'">GST Invoice</span>
                    <span class="block text-[11px] text-slate-500" x-text="isGst ? 'Tax invoice · prints on A5' : 'Unticked: Estimate · prints on thermal'"></span>
                </span>
            </label>

            <select name="gst_type" x-model="gstType" x-show="isGst" class="border border-slate-300 rounded-lg px-2 py-2 text-xs">
                <option value="intra">CGST + SGST (same state)</option>
                <option value="inter">IGST (other state)</option>
            </select>

            <!-- Bill date: change it to bill a sale that was missed earlier (back billing) -->
            <label class="flex items-center gap-2 rounded-xl border-2 px-3 py-1.5 transition"
                   :class="billDate !== today ? 'border-amber-500 bg-amber-50' : 'border-slate-200 bg-white'">
                <span class="text-xs font-bold uppercase" :class="billDate !== today ? 'text-amber-800' : 'text-slate-500'">Bill date</span>
                <input type="date" name="billed_at" x-model="billDate" max="{{ now()->toDateString() }}" required
                       class="border border-slate-300 rounded-lg px-2 py-1 text-sm font-semibold bg-white">
                <span x-show="billDate !== today" class="text-[11px] font-bold text-amber-800">⏪ Back-dated</span>
                <button type="button" x-show="billDate !== today" @click="billDate = today" class="text-[11px] text-indigo-600 hover:underline">Today</button>
            </label>
        </div>

        <!-- Customer -->
        <div class="bg-white rounded-xl border border-slate-200 p-4 grid grid-cols-1 md:grid-cols-3 gap-3 text-sm">
            <div>
                <label class="block text-xs font-semibold text-slate-500 uppercase mb-1">Customer mobile</label>
                <input type="text" name="customer_phone" x-model="phone" @input="lookupCustomer()" list="quick-customers" autocomplete="off"
                       placeholder="Leave blank for walk-in" @keydown.enter.prevent="$refs.custName.focus()"
                       class="w-full border border-slate-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-amber-500 focus:outline-none">
                <datalist id="quick-customers">
                    @foreach($customers as $c)
                        <option value="{{ $c->phone }}">{{ $c->name }}</option>
                    @endforeach
                </datalist>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-500 uppercase mb-1">Customer name</label>
                <input type="text" name="customer_name" x-model="name" x-ref="custName" placeholder="New customers are saved automatically"
                       @keydown.enter.prevent="focusCell(0, 'weight')"
                       class="w-full border border-slate-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-amber-500 focus:outline-none">
            </div>
            <div class="flex items-end text-xs text-slate-500" x-text="customerNote"></div>

            <!-- B2B: business buyer with a GST number -->
            <div class="md:col-span-3 border-t border-slate-100 pt-3" x-show="isGst" x-cloak>
                <input type="hidden" name="is_b2b" :value="b2b ? 1 : 0">
                <label class="inline-flex items-center gap-2 cursor-pointer select-none font-bold" :class="b2b ? 'text-indigo-700' : 'text-slate-600'">
                    <input type="checkbox" x-model="b2b" @change="b2bToggled()" class="w-4 h-4 accent-indigo-600"> 🏢 B2B bill (business with GST number)
                </label>
                <div x-show="b2b" class="mt-2 grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 uppercase mb-1">GST number *</label>
                        <input type="text" name="buyer_gstin" x-ref="gstin" x-model="gstin" @input="gstinTyped()" maxlength="15" autocomplete="off" placeholder="15 characters"
                               @keydown.enter.prevent="$refs.company.focus()" :class="gstin && !gstinOk() ? 'border-rose-400' : 'border-slate-300'"
                               class="w-full border rounded-lg px-3 py-2 font-mono uppercase focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                        <div class="text-[11px] mt-0.5" :class="gstinOk() ? 'text-emerald-700' : 'text-rose-600'" x-text="gstinNote()"></div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 uppercase mb-1">Company name *</label>
                        <input type="text" name="buyer_name" x-ref="company" x-model="company" maxlength="150" placeholder="Name on the GST certificate" @keydown.enter.prevent="$refs.compAddress.focus()"
                               class="w-full border border-slate-300 rounded-lg px-3 py-2 font-semibold focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 uppercase mb-1">Company address</label>
                        <input type="text" name="buyer_address" x-ref="compAddress" x-model="compAddress" maxlength="255" placeholder="Needed on a GST tax invoice" @keydown.enter.prevent="focusCell(0, 'weight')"
                               class="w-full border border-slate-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    </div>
                </div>
            </div>
        </div>

        <!-- Lines -->
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-[11px] uppercase text-slate-500">
                        <tr class="border-b border-slate-200">
                            <th class="py-2 pr-2 text-left w-8">#</th>
                            <th class="py-2 px-1 text-left">Item</th>
                            <th class="py-2 px-1 text-left w-24">Purity</th>
                            <th class="py-2 px-1 text-right w-28">Gross wt (g)</th>
                            <th class="py-2 px-1 text-right w-24" title="Stone weight is deducted from the gross weight">Less stone (g)</th>
                            <th class="py-2 px-1 text-right w-32" title="Wastage as % of net weight or fixed grams, charged at the metal rate">Wastage</th>
                            <th class="py-2 px-1 text-right w-32">Rate ₹/g</th>
                            <th class="py-2 px-1 text-left w-28">MC type</th>
                            <th class="py-2 px-1 text-right w-28">MC</th>
                            <th class="py-2 px-1 text-right w-32">Amount</th>
                            <th class="w-8"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(row, i) in rows" :key="row.key">
                            <tr class="border-b border-slate-100 align-middle">
                                <td class="py-1.5 pr-2">
                                    <span class="inline-flex w-6 h-6 rounded-full items-center justify-center text-[10px] font-bold text-white"
                                          :class="row.metal_type === 'Gold' ? 'bg-amber-500' : 'bg-slate-400'" x-text="i + 1"></span>
                                    <input type="hidden" :name="`items[${i}][metal_type]`" :value="row.metal_type">
                                </td>
                                <td class="py-1.5 px-1">
                                    <input type="text" :name="`items[${i}][product_name]`" x-model="row.product_name" list="quick-items"
                                           :data-cell="`${i}-name`" @keydown.enter.prevent="next(i, 'name')"
                                           :placeholder="row.metal_type + ' item'" class="w-full min-w-[140px] border border-slate-300 rounded-lg px-2 py-1.5">
                                </td>
                                <td class="py-1.5 px-1">
                                    <input type="text" maxlength="10" :name="`items[${i}][purity]`" x-model="row.purity" :list="`purity-${row.metal_type}`"
                                           @change="row.purity = row.purity.trim().toUpperCase(); if (rateFor(row.metal_type, row.purity)) row.rate = rateFor(row.metal_type, row.purity)"
                                           :data-cell="`${i}-purity`" @keydown.enter.prevent="next(i, 'purity')" @focus="$event.target.select()"
                                           placeholder="e.g. 22K, 916" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                                </td>
                                <td class="py-1.5 px-1">
                                    <input type="number" step="0.001" min="0" :name="`items[${i}][weight]`" x-model.number="row.weight"
                                           :data-cell="`${i}-weight`" @keydown.enter.prevent="next(i, 'weight')" @focus="$event.target.select()"
                                           class="w-full border border-slate-300 rounded-lg px-2 py-1.5 text-right font-semibold">
                                    <div class="text-[10px] text-slate-500 text-right" x-show="+row.stone > 0">Net <span x-text="line(row).net.toFixed(3)"></span> g</div>
                                </td>
                                <td class="py-1.5 px-1">
                                    <input type="number" step="0.001" min="0" :name="`items[${i}][stone_weight]`" x-model.number="row.stone"
                                           :data-cell="`${i}-stone`" @keydown.enter.prevent="next(i, 'stone')" @focus="$event.target.select()"
                                           :class="line(row).stoneTooHigh ? 'border-rose-500 bg-rose-50' : 'border-slate-300'"
                                           placeholder="0" class="w-full border rounded-lg px-2 py-1.5 text-right">
                                </td>
                                <td class="py-1.5 px-1">
                                    <div class="flex">
                                    <select :name="`items[${i}][wastage_type]`" x-model="row.wastage_type" @change="row.wastage = ''; focusCell(i, 'wastage')" tabindex="-1"
                                            title="% of net weight, or fixed grams" class="shrink-0 bg-slate-50 border border-r-0 border-slate-300 rounded-l-lg px-1 py-1.5 text-xs font-semibold">
                                        <option value="pct">%</option>
                                        <option value="fixed">g</option>
                                    </select>
                                    <input type="number" :step="row.wastage_type === 'fixed' ? '0.001' : '0.01'" min="0" :name="`items[${i}][${row.wastage_type === 'fixed' ? 'wastage_g' : 'wastage_pct'}]`" x-model.number="row.wastage"
                                           :data-cell="`${i}-wastage`" @keydown.enter.prevent="next(i, 'wastage')" @focus="$event.target.select()"
                                           :class="line(row).wastageTooHigh ? 'border-rose-500 bg-rose-50' : 'border-slate-300'"
                                           placeholder="0" class="w-full min-w-0 border rounded-r-lg px-2 py-1.5 text-right">
                                    </div>
                                    <div class="text-[10px] text-rose-600 text-right" x-show="line(row).wastageTooHigh">More than allowed</div>
                                    <div class="text-[10px] text-slate-500 text-right" x-show="row.wastage_type !== 'fixed' && line(row).wastageWt > 0"><span x-text="line(row).wastageWt.toFixed(3)"></span> g</div>
                                </td>
                                <td class="py-1.5 px-1">
                                    <input type="number" step="0.01" min="0" :name="`items[${i}][rate]`" x-model.number="row.rate"
                                           :data-cell="`${i}-rate`" @keydown.enter.prevent="next(i, 'rate')" @focus="$event.target.select()"
                                           class="w-full border border-slate-300 rounded-lg px-2 py-1.5 text-right">
                                </td>
                                <td class="py-1.5 px-1">
                                    <select :name="`items[${i}][mc_type]`" x-model="row.mc_type"
                                            :data-cell="`${i}-mctype`" @keydown.enter.prevent="next(i, 'mctype')"
                                            class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                                        <option value="per_gram">₹ / gram</option>
                                        <option value="fixed">₹ fixed</option>
                                    </select>
                                </td>
                                <td class="py-1.5 px-1">
                                    <input type="number" step="0.01" min="0" :name="`items[${i}][mc_value]`" x-model.number="row.mc_value"
                                           :data-cell="`${i}-mc`" @keydown.enter.prevent="next(i, 'mc')" @focus="$event.target.select()"
                                           class="w-full border border-slate-300 rounded-lg px-2 py-1.5 text-right">
                                </td>
                                <td class="py-1.5 px-1 text-right font-bold text-slate-900 whitespace-nowrap">
                                    <template x-if="isGst">
                                        <input type="number" step="1" min="0" :value="line(row).total" title="Type the final amount (incl. GST); rate and MC adjust automatically"
                                               :data-cell="`${i}-total`" @focus="$event.target.select()"
                                               @change="setTotal(row, $event.target.value)" @keydown.enter.prevent="setTotal(row, $event.target.value); next(i, 'total')"
                                               class="w-32 border-2 border-emerald-400 rounded-lg px-2 py-1.5 text-right font-bold bg-emerald-50">
                                    </template>
                                    <template x-if="!isGst">
                                        <span>₹<span x-text="inr(line(row).total)"></span></span>
                                    </template>
                                    <div class="text-[10px] font-normal text-slate-400" x-show="line(row).wastage > 0">Wastage ₹<span x-text="inr(line(row).wastage)"></span></div>
                                    <div class="text-[10px] font-normal text-slate-400" x-show="line(row).making > 0">MC ₹<span x-text="inr(line(row).making)"></span></div>
                                </td>
                                <td class="py-1.5 pl-1 text-right">
                                    <button type="button" @click="removeRow(i)" class="text-rose-500 hover:text-rose-700 text-lg leading-none" title="Remove line">×</button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
                @foreach($purities as $metalName => $list)
                    <datalist id="purity-{{ $metalName }}">
                        @foreach($list as $p)<option value="{{ $p }}"></option>@endforeach
                    </datalist>
                @endforeach
                <datalist id="quick-items">
                    @foreach(['Ring', 'Chain', 'Necklace', 'Bangle', 'Bracelet', 'Earrings', 'Pendant', 'Mangalsutra', 'Anklet', 'Coin', 'Bar', 'Nose Pin', 'Kada', 'Payal', 'Toe Ring'] as $item)
                        <option value="{{ $item }}">
                    @endforeach
                </datalist>
            </div>

            <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                <button type="button" @click="addRow(true)" class="px-3 py-1.5 rounded-lg border border-dashed border-slate-300 hover:border-amber-500 hover:text-amber-700 font-semibold">+ Add line <span class="font-normal">(Alt+N)</span></button>
                <span>Amount = (gross − stone) × rate + wastage + MC · <kbd class="px-1 border rounded">Enter</kbd> next box · <kbd class="px-1 border rounded">Enter</kbd> on MC adds a line · <kbd class="px-1 border rounded">F9</kbd> / <kbd class="px-1 border rounded">Ctrl+S</kbd> save &amp; print</span>
            </div>
        </div>

        <!-- Old metal exchange: estimates only, kept in the non-GST book -->
        <div class="bg-white rounded-xl border border-slate-200 p-4" x-show="!isGst" x-cloak>
            <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                <div>
                    <div class="font-bold text-slate-800">♻️ Old Metal Exchange</div>
                    <div class="text-[11px] text-slate-500">Deducted from this estimate. Purity optional.</div>
                </div>
                <button type="button" @click="addExchange()" class="px-3 py-1.5 rounded-lg border border-dashed border-slate-300 hover:border-emerald-500 hover:text-emerald-700 text-xs font-semibold">+ Add old metal</button>
            </div>
            @error('exchange')<div class="text-xs text-rose-600 mb-2">{{ $message }}</div>@enderror
            <template x-if="!isGst && exchange.length">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-[11px] uppercase text-slate-500 text-left">
                            <th class="py-1 px-1">Metal</th><th class="py-1 px-1">Purity</th><th class="py-1 px-1">Weight (g)</th>
                            <th class="py-1 px-1">Price ₹/g</th><th class="py-1 px-1 text-right">Value ₹</th><th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(ex, j) in exchange" :key="ex.key">
                            <tr>
                                <td class="py-1 px-1">
                                    <select :name="`exchange[${j}][metal_type]`" x-model="ex.metal_type" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                                        <option value="Gold">Gold</option><option value="Silver">Silver</option>
                                    </select>
                                </td>
                                <td class="py-1 px-1"><input type="text" maxlength="10" :name="`exchange[${j}][purity]`" x-model="ex.purity" :list="`purity-${ex.metal_type}`" placeholder="optional" class="w-full border border-slate-300 rounded-lg px-2 py-1.5"></td>
                                <td class="py-1 px-1"><input type="number" step="0.001" min="0" :name="`exchange[${j}][weight]`" x-model="ex.weight" :data-ex="`${j}-weight`" class="w-full border border-slate-300 rounded-lg px-2 py-1.5"></td>
                                <td class="py-1 px-1"><input type="number" step="0.01" min="0" :name="`exchange[${j}][rate]`" x-model="ex.rate" @input="ex.amount = ''" class="w-full border border-slate-300 rounded-lg px-2 py-1.5"></td>
                                <td class="py-1 px-1"><input type="number" step="1" min="0" :name="`exchange[${j}][amount]`" x-model="ex.amount" :placeholder="exAmount(ex) ? exAmount(ex).toFixed(2) : 'or type value'"
                                           title="Leave blank to use weight × price, or type the agreed value" class="w-32 border border-emerald-300 rounded-lg px-2 py-1.5 text-right font-semibold"></td>
                                <td class="py-1 px-1 text-center"><button type="button" @click="exchange.splice(j, 1)" class="text-rose-500 hover:text-rose-700 font-bold">✕</button></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </template>
        </div>
    </div>

    <!-- Totals & payment -->
    <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-3 h-fit text-sm xl:sticky xl:top-4">
        <div class="rounded-lg px-3 py-2 text-center text-xs font-bold uppercase tracking-wider"
             :class="isGst ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-800 text-white'"
             x-text="isGst ? 'Tax Invoice (A5)' : 'Estimate (Thermal)'"></div>

        <div class="space-y-1.5 text-xs">
            <div class="flex justify-between"><span class="text-slate-500">Gold net weight</span><span x-text="totals().goldWt.toFixed(3) + ' g'"></span></div>
            <div class="flex justify-between"><span class="text-slate-500">Silver net weight</span><span x-text="totals().silverWt.toFixed(3) + ' g'"></span></div>
            <div class="flex justify-between"><span class="text-slate-500">Metal value</span><span>₹<span x-text="inr(totals().metal)"></span></span></div>
            <div class="flex justify-between" x-show="totals().stoneWt > 0"><span class="text-slate-500">Less stone weight</span><span x-text="'- ' + totals().stoneWt.toFixed(3) + ' g'"></span></div>
            <div class="flex justify-between" x-show="totals().wastage > 0"><span class="text-slate-500">Wastage</span><span>₹<span x-text="inr(totals().wastage)"></span></span></div>
            <div class="flex justify-between"><span class="text-slate-500">Making charges</span><span>₹<span x-text="inr(totals().making)"></span></span></div>
            <div class="flex justify-between items-center">
                <span class="text-slate-500">Discount ₹</span>
                <input type="number" step="1" min="0" name="discount_amount" x-model.number="discount" class="w-24 border border-slate-300 rounded px-2 py-1 text-right">
            </div>
            <div class="flex justify-between" x-show="isGst"><span class="text-slate-500">GST 3%</span><span>₹<span x-text="inr(totals().gst)"></span></span></div>
            <div class="flex justify-between"><span class="text-slate-500">Round off</span><span>₹<span x-text="totals().roundOff.toFixed(2)"></span></span></div>
            <div class="flex justify-between text-emerald-700 font-semibold" x-show="totals().exchange > 0"><span>Less: old metal</span><span>- ₹<span x-text="inr(totals().exchange)"></span></span></div>
            <div class="text-rose-600 font-semibold" x-show="totals().exchangeTooHigh">Old metal value is more than the bill.</div>
        </div>

        <div class="flex justify-between items-baseline border-t border-slate-200 pt-3">
            <span class="font-semibold text-slate-700">Total</span>
            <span class="text-2xl font-extrabold text-amber-600">₹<span x-text="inr(totals().total)"></span></span>
        </div>

        <!-- Tax invoice: split the payment across several modes -->
        <template x-if="isGst">
            <div class="space-y-1.5">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-semibold text-slate-500 uppercase">Payment modes</span>
                    <button type="button" @click="addPayment()" class="text-[11px] font-semibold text-emerald-700 hover:underline">+ Add mode</button>
                </div>
                <template x-for="(p, j) in payments" :key="p.key">
                    <div class="flex gap-1 items-center">
                        <select :name="`payments[${j}][method]`" x-model="p.method" class="w-20 border border-slate-300 rounded-lg px-1 py-1.5 text-xs">
                            <option value="cash">Cash</option>
                            <option value="upi">UPI</option>
                            <option value="card">Card</option>
                            <option value="bank_transfer">Bank</option>
                            <option value="cheque">Cheque</option>
                        </select>
                        <input type="number" step="0.01" min="0" :name="`payments[${j}][amount]`" :value="payAmount(j)"
                               @input="p.amount = $event.target.value; p.touched = true" :data-pay="j"
                               class="flex-1 min-w-0 border border-slate-300 rounded-lg px-2 py-1.5 text-xs font-semibold text-right">
                        <input type="text" maxlength="60" :name="`payments[${j}][reference]`" x-model="p.reference" placeholder="Ref / UTR"
                               x-show="p.method !== 'cash'" class="w-20 border border-slate-300 rounded-lg px-1.5 py-1.5 text-[11px]">
                        <button type="button" x-show="payments.length > 1" @click="payments.splice(j, 1)" class="text-rose-500 font-bold px-1">✕</button>
                    </div>
                </template>
                <div class="text-[10px] text-slate-500" x-show="payments.length > 1">First row fills the remaining amount automatically.</div>
                <input type="hidden" name="payment_method" :value="payments.length > 1 ? 'split' : payments[0].method">
                <input type="hidden" name="paid_amount" :value="paidValue()">
            </div>
        </template>
        <div class="grid grid-cols-2 gap-2" x-show="!isGst">
            <div>
                <label class="block text-[11px] font-semibold text-slate-500 uppercase mb-1">Mode</label>
                <select name="payment_method" :disabled="isGst" class="w-full border border-slate-300 rounded-lg px-2 py-2 text-xs">
                    <option value="cash">Cash</option>
                    <option value="upi">UPI</option>
                    <option value="card">Card</option>
                    <option value="bank_transfer">Bank</option>
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-slate-500 uppercase mb-1">Paid ₹</label>
                <input type="number" step="0.01" min="0" name="paid_amount" :disabled="isGst" :value="paidValue()" @input="paid = $event.target.value === '' ? 0 : +$event.target.value; paidTouched = true"
                       class="w-full border border-slate-300 rounded-lg px-2 py-1.5 font-semibold text-right">
            </div>
        </div>
        <div class="flex justify-between text-xs" x-show="totals().total - paidValue() > 0.009">
            <span class="text-slate-500">Balance (on credit)</span>
            <span class="font-semibold text-rose-600">₹<span x-text="inr(totals().total - paidValue())"></span></span>
        </div>

        <button type="button" @click="submit()" :disabled="!canSave()"
                class="w-full py-3 rounded-xl text-white font-bold text-sm disabled:opacity-40 transition"
                :class="isGst ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-slate-900 hover:bg-black'">
            <span x-text="isGst ? 'Save & Print Invoice' : 'Save & Print Estimate'"></span>
            <span class="block text-[10px] font-normal opacity-75">F9</span>
        </button>
        <button type="button" @click="reset()" class="w-full py-1.5 rounded-lg border border-slate-300 text-xs text-slate-600 hover:bg-slate-50">Clear bill</button>
    </div>
</form>
@endsection

@push('scripts')
<script>
function quickBill() {
    const customers = @json($customerMap);
    const companies = @json($companies);
    const shopState = @json($shopState);
    const states = @json(\App\Support\Gstin::STATES);
    return {
        today: @json(now()->toDateString()),
        billDate: @json(old('billed_at', now()->toDateString())),
        rates: @json($rates),
        purities: @json($purities),
        defaults: { Gold: '22K', Silver: '925' },
        metal: 'Gold',
        isGst: false,
        gstType: 'intra',
        b2b: false,
        gstin: '',
        company: '',
        compAddress: '',
        phone: '',
        name: '',
        customerNote: '',
        rows: [],
        exchange: [],
        discount: 0,
        paid: 0,
        paidTouched: false,
        payments: [{ key: 1, method: 'cash', amount: '', reference: '', touched: false }],
        keySeq: 0,

        init() {
            this.addRow(false);
            this.$nextTick(() => this.focusCell(0, 'weight'));
        },

        rateFor(metal, purity) {
            return +((this.rates[metal] || {})[purity] || 0);
        },

        newRow(metal) {
            // Carry purity/MC from the last line of the same metal so repeat items need only the weight
            const last = [...this.rows].reverse().find(r => r.metal_type === metal);
            const purity = last ? last.purity : this.defaults[metal];
            return {
                key: ++this.keySeq,
                metal_type: metal,
                product_name: '',
                purity,
                weight: '',
                stone: '',
                wastage_type: last ? last.wastage_type : 'pct',
                // A % repeats for the next item; fixed grams belong to one piece
                wastage: last && last.wastage_type !== 'fixed' ? last.wastage : '',
                rate: last ? last.rate : this.rateFor(metal, purity),
                mc_type: last ? last.mc_type : 'per_gram',
                mc_value: last ? last.mc_value : '',
            };
        },

        addRow(focus) {
            this.rows.push(this.newRow(this.metal));
            if (focus) this.focusLater(this.rows.length - 1, 'weight');
        },

        removeRow(i) {
            this.rows.splice(i, 1);
            if (!this.rows.length) this.addRow(true);
        },

        setMetal(m) {
            this.metal = m;
            // An empty last line switches with the tab; filled lines keep their metal
            const i = this.rows.length - 1;
            const last = this.rows[i];
            if (last && !(+last.weight)) {
                Object.assign(last, this.newRow(m), { key: last.key });
                this.focusLater(i, 'weight');
            } else {
                this.addRow(true);
            }
        },

        focusLater(i, field) {
            // Wait for Alpine to re-render the row (and its purity options) before focusing
            this.$nextTick(() => setTimeout(() => this.focusCell(i, field), 0));
        },

        next(i, field) {
            // On a tax invoice the amount box is the last stop of each line
            const order = ['name', 'purity', 'weight', 'stone', 'wastage', 'rate', 'mctype', 'mc', ...(this.isGst ? ['total'] : [])];
            const idx = order.indexOf(field);
            if (idx < order.length - 1) return this.focusCell(i, order[idx + 1]);
            if (i === this.rows.length - 1) {
                if (+this.rows[i].weight > 0) this.addRow(true);
            } else {
                this.focusCell(i + 1, 'weight');
            }
        },

        /**
         * Tax invoice: the customer agrees a final amount (incl. 3% GST). Work back to the taxable
         * value, then scale rate and MC together so the line lands on that amount.
         */
        setTotal(row, value) {
            const cur = this.line(row);
            const w = cur.net;
            const target = +value || 0;
            if (w <= 0 || target <= 0) return;

            const taxable = target / 1.03;
            const curTaxable = cur.metal + cur.wastage + cur.making;

            if (curTaxable > 0) {
                row.rate = this.r2((+row.rate || 0) * taxable / curTaxable);
            } else {
                row.rate = this.r2(taxable / (w + cur.wastageWt));
            }
            // MC takes the remainder so the rounding of the rate doesn't move the total
            const after = this.line(row);
            const makingTarget = Math.max(0, taxable - after.metal - after.wastage);
            row.mc_value = row.mc_type === 'fixed' ? this.r2(makingTarget) : this.r2(makingTarget / w);
            if (row.mc_type === 'per_gram' && Math.abs(this.line(row).total - target) >= 0.5) {
                row.mc_type = 'fixed';
                row.mc_value = this.r2(makingTarget);
            }
        },

        focusCell(i, field) {
            const el = this.$root.querySelector(`[data-cell="${i}-${field}"]`);
            if (el) el.focus();
        },

        lookupCustomer() {
            const n = customers[this.phone.trim()];
            if (n) { this.name = n; this.customerNote = '✓ Existing customer'; }
            else this.customerNote = this.phone.trim().length >= 10 ? 'New customer — will be saved with this bill' : '';
            const c = companies.find(c => c.phone === this.phone.trim());
            if (c) this.fillCompany(c);
        },

        fillCompany(c) {
            this.gstin = c.gstin; this.company = c.company; this.compAddress = c.address;
            this.autoSupply();
        },

        b2bToggled() {
            this.autoSupply();
            if (this.b2b && !this.gstin) this.$nextTick(() => this.$refs.gstin.focus());
        },

        gstinTyped() {
            this.gstin = this.gstin.toUpperCase().replace(/[^0-9A-Z]/g, '');
            const c = companies.find(c => c.gstin === this.gstin);
            if (c) {
                this.company = c.company; this.compAddress = c.address;
                if (!this.phone.trim()) { this.phone = c.phone; this.name = customers[c.phone] || ''; this.customerNote = '✓ Existing customer'; }
            }
            this.autoSupply();
        },

        // Same check as App\Support\Gstin
        gstinOk() {
            const g = this.gstin, chars = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
            if (!/^\d{2}[A-Z0-9]{13}$/.test(g) || !states[g.slice(0, 2)]) return false;
            let sum = 0;
            for (let i = 0; i < 14; i++) { const v = chars.indexOf(g[i]) * (i % 2 ? 2 : 1); sum += Math.floor(v / 36) + v % 36; }
            return chars[(36 - sum % 36) % 36] === g[14];
        },

        gstinNote() {
            if (!this.gstin) return '';
            if (this.gstin.length < 15) return this.gstin.length + ' of 15 characters';
            return this.gstinOk() ? '✓ ' + states[this.gstin.slice(0, 2)] : 'Not a correct GST number. Check each character.';
        },

        // Buyer registered in another state → IGST; can still be changed by hand
        autoSupply() {
            this.gstType = this.b2b && this.gstinOk() && shopState && this.gstin.slice(0, 2) !== shopState ? 'inter' : 'intra';
        },

        r2(v) { return Math.round((+v || 0) * 100) / 100; },
        r3(v) { return Math.round((+v || 0) * 1000) / 1000; },

        // Same maths as JewelleryPriceCalculator: net = gross − stone; wastage % of net (or fixed grams) at the metal rate; MC per gram on net
        line(row) {
            const gross = +row.weight || 0;
            const stone = Math.max(0, +row.stone || 0);
            const w = Math.max(0, this.r3(gross - stone));
            const rate = +row.rate || 0;
            const metal = this.r2(w * rate);
            const wasted = Math.max(0, +row.wastage || 0);
            const wastageWt = row.wastage_type === 'fixed' ? this.r3(wasted) : this.r3(w * wasted / 100);
            const wastageTooHigh = w > 0 && (row.wastage_type === 'fixed' ? wastageWt > w : wasted > 100);
            const wastage = this.r2(wastageWt * rate);
            const making = row.mc_type === 'fixed' ? this.r2(row.mc_value) : this.r2(w * (+row.mc_value || 0));
            const taxable = this.r2(metal + wastage + making);
            const gst = this.isGst ? this.r2(taxable * 0.03) : 0;
            return { net: w, stone, stoneTooHigh: gross > 0 && stone >= gross, metal, wastageWt, wastageTooHigh, wastage, making, taxable, gst, total: this.r2(taxable + gst) };
        },

        totals() {
            let metal = 0, making = 0, wastage = 0, taxable = 0, gst = 0, goldWt = 0, silverWt = 0, stoneWt = 0;
            this.rows.forEach(r => {
                const l = this.line(r);
                metal += l.metal; wastage += l.wastage; making += l.making; taxable += l.taxable; gst += l.gst;
                stoneWt += +r.weight > 0 ? l.stone : 0;
                if (r.metal_type === 'Gold') goldWt += l.net; else silverWt += l.net;
            });
            const disc = Math.max(0, +this.discount || 0);
            const net = Math.max(0, taxable - disc);
            if (taxable > 0 && disc > 0) gst = this.r2(gst * net / taxable);
            const gross = net + gst;
            const rounded = Math.round(gross);
            const exchange = this.isGst ? 0 : this.r2(this.exchange.reduce((s, e) => s + this.exAmount(e), 0));
            const total = Math.max(0, this.r2(rounded - exchange));
            return { metal, wastage, stoneWt, making, taxable: net, gst, roundOff: rounded - gross, total, goldWt, silverWt,
                     exchange, exchangeTooHigh: exchange > rounded + 0.5 };
        },

        exAmount(e) {
            return +e.amount > 0 ? +e.amount : this.r2((+e.weight || 0) * (+e.rate || 0));
        },

        addExchange() {
            this.exchange.push({ key: Date.now() + Math.random(), metal_type: this.metal, purity: '', weight: '', rate: '', amount: '' });
            this.$nextTick(() => setTimeout(() => document.querySelector(`[data-ex="${this.exchange.length - 1}-weight"]`)?.focus(), 30));
        },

        paidValue() {
            if (this.isGst) return this.r2(this.payments.reduce((s, p, j) => s + this.payAmount(j), 0));
            return this.paidTouched ? this.paid : this.totals().total;
        },

        // Row 1 takes whatever the other modes leave, until the cashier types in it
        payAmount(j) {
            const p = this.payments[j];
            if (j === 0 && !p.touched) {
                const others = this.payments.slice(1).reduce((s, q) => s + (+q.amount || 0), 0);
                return this.r2(Math.max(0, this.totals().total - others));
            }
            return +p.amount || 0;
        },

        addPayment() {
            const used = this.payments.map(p => p.method);
            const method = ['upi', 'card', 'bank_transfer', 'cash', 'cheque'].find(m => !used.includes(m)) || 'upi';
            this.payments.push({ key: Date.now(), method, amount: '', reference: '', touched: false });
            this.$nextTick(() => setTimeout(() => document.querySelector(`[data-pay="${this.payments.length - 1}"]`)?.focus(), 30));
        },

        canSave() {
            return this.rows.some(r => +r.weight > 0) && this.rows.every(r => !(+r.weight) || (+r.rate > 0 && !this.line(r).stoneTooHigh && !this.line(r).wastageTooHigh))
                && !this.totals().exchangeTooHigh
                && (!this.isGst || !this.b2b || (this.gstinOk() && this.company.trim() !== ''))
                && (this.isGst || this.exchange.every(e => !(+e.weight) || this.exAmount(e) > 0));
        },

        inr(v) { return (+v || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },

        submit() {
            if (!this.canSave()) return;
            // Drop empty trailing lines before posting
            this.rows = this.rows.filter(r => +r.weight > 0);
            this.exchange = this.exchange.filter(e => +e.weight > 0);
            if (this.isGst) {
                this.payments.forEach((p, j) => { p.amount = this.payAmount(j); p.touched = true; });
                this.payments = this.payments.filter(p => +p.amount > 0);
                if (!this.payments.length) this.payments = [{ key: Date.now(), method: 'cash', amount: 0, reference: '', touched: true }];
            }
            this.$nextTick(() => this.$refs.form.submit());
        },

        reset() {
            this.rows = []; this.phone = ''; this.name = ''; this.customerNote = '';
            this.b2b = false; this.gstin = ''; this.company = ''; this.compAddress = ''; this.gstType = 'intra';
            this.discount = 0; this.paid = 0; this.paidTouched = false; this.exchange = [];
            this.payments = [{ key: Date.now(), method: 'cash', amount: '', reference: '', touched: false }];
            this.addRow(true);
        },
    };
}
</script>
@endpush
