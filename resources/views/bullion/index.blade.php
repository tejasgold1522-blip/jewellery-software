@extends($bullionLayout ?? 'layouts.app')

@section('header', 'Bullion Desk — Gold & Silver Trading')

@php
    $metalFmt = fn ($v) => \App\Support\Inr::format(abs($v), 3) . 'g';
@endphp

@section('content')
<div class="space-y-6">
    @if($privateBooks ?? false)
    <!-- Position summary -->
    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3">
        <div class="bg-white border border-slate-200 rounded-xl p-4">
            <div class="text-[11px] uppercase text-slate-500 font-semibold">Money to collect</div>
            <div class="text-lg font-bold text-rose-600">₹{{ \App\Support\Inr::format($totals['receivable'], 2) }}</div>
        </div>
        <div class="bg-white border border-slate-200 rounded-xl p-4">
            <div class="text-[11px] uppercase text-slate-500 font-semibold">Money to pay</div>
            <div class="text-lg font-bold text-emerald-700">₹{{ \App\Support\Inr::format($totals['payable'], 2) }}</div>
        </div>
        <div class="bg-white border border-amber-200 rounded-xl p-4">
            <div class="text-[11px] uppercase text-amber-700 font-semibold">Gold to collect</div>
            <div class="text-lg font-bold text-slate-900">{{ $metalFmt($totals['gold_collect']) }}</div>
        </div>
        <div class="bg-white border border-amber-200 rounded-xl p-4">
            <div class="text-[11px] uppercase text-amber-700 font-semibold">Gold to give</div>
            <div class="text-lg font-bold text-slate-900">{{ $metalFmt($totals['gold_give']) }}</div>
        </div>
        <div class="bg-white border border-slate-300 rounded-xl p-4">
            <div class="text-[11px] uppercase text-slate-500 font-semibold">Silver to collect</div>
            <div class="text-lg font-bold text-slate-900">{{ $metalFmt($totals['silver_collect']) }}</div>
        </div>
        <div class="bg-white border border-slate-300 rounded-xl p-4">
            <div class="text-[11px] uppercase text-slate-500 font-semibold">Silver to give</div>
            <div class="text-lg font-bold text-slate-900">{{ $metalFmt($totals['silver_give']) }}</div>
        </div>
    </div>

    @endif

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <!-- New transaction -->
        <form x-data="bullionForm()" action="{{ route($rp . 'store') }}" method="POST" class="xl:col-span-2 bg-white border border-slate-200 rounded-xl p-5 space-y-3 text-xs">
            @csrf
            <h2 class="text-sm font-semibold text-slate-800">New Bullion Transaction @if($privateBooks ?? false)<span class="ml-1 rounded px-1.5 py-0.5 text-[10px] font-bold bg-rose-100 text-rose-800">NON-GST</span>@endif</h2>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                <div class="md:col-span-2">
                    <label class="block text-slate-500 mb-1">Transaction type</label>
                    <select name="type" x-model="type" class="w-full border border-slate-300 rounded-lg px-2 py-2">
                        <optgroup label="Selling">
                            <option value="metal_delivery">Deliver booked / pending metal to party (no new charge)</option>
                            <option value="sale_fixed">Sale — deliver metal now, rate fixed now</option>
                            <option value="metal_issue">Give metal on credit (rate fix later) / deliver against booking</option>
                            <option value="rate_fix_sale">Rate booking / advance — fix sale price (deliver later or against credit metal)</option>
                        </optgroup>
                        <optgroup label="Buying">
                            <option value="purchase_fixed">Purchase — receive metal now, rate fixed now</option>
                            <option value="metal_receipt">Receive metal (rate fix later) / party returns metal</option>
                            <option value="rate_fix_purchase">Fix purchase price against metal received</option>
                        </optgroup>
                        <optgroup label="Exchange">
                            <option value="exchange">Impure → pure exchange (old / impure metal in, pure metal out)</option>
                        </optgroup>
                        <optgroup label="Money">
                            <option value="cash_receipt">Payment received from party</option>
                            <option value="cash_payment">Payment made to party</option>
                        </optgroup>
                    </select>
                </div>
                <div>
                    <label class="block text-slate-500 mb-1">Date</label>
                    <input type="date" name="entry_date" value="{{ old('entry_date', now()->toDateString()) }}" required class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                </div>
            </div>

            <div>
                <label class="block text-slate-500 mb-1">Party</label>
                <div class="flex gap-2">
                    <select name="customer_id" required x-model="party" class="w-full border border-slate-300 rounded-lg px-2 py-2">
                        <option value="">Select party / customer…</option>
                        @foreach($customers as $c)
                            <option value="{{ $c->id }}" @selected(old('customer_id', session('new_party_id')) == $c->id)>{{ $c->name }} ({{ $c->phone }})</option>
                        @endforeach
                    </select>
                    <button type="button" @click="document.getElementById('party_name').focus()" class="whitespace-nowrap px-3 rounded-lg border border-dashed border-amber-400 text-amber-700 font-semibold hover:bg-amber-50">+ New party</button>
                </div>
            </div>

            @if($privateBooks ?? false)
            <!-- Selected party's position right now -->
            <div x-show="party" x-cloak class="grid grid-cols-3 gap-2">
                <template x-for="k in ['cash', 'gold', 'silver']" :key="k">
                    <div class="rounded-lg border px-3 py-2"
                         :class="bal(k) > 0.0005 ? 'border-rose-200 bg-rose-50' : (bal(k) < -0.0005 ? 'border-emerald-200 bg-emerald-50' : 'border-slate-200 bg-slate-50')">
                        <div class="text-[10px] uppercase tracking-wider text-slate-500" x-text="k === 'cash' ? 'Amount' : (k === 'gold' ? 'Gold (fine)' : 'Silver (fine)')"></div>
                        <div class="text-sm font-bold" :class="bal(k) > 0.0005 ? 'text-rose-700' : (bal(k) < -0.0005 ? 'text-emerald-700' : 'text-slate-400')" x-text="fmtBal(k)"></div>
                        <div class="text-[10px] font-semibold" :class="bal(k) > 0.0005 ? 'text-rose-600' : 'text-emerald-600'"
                             x-text="bal(k) > 0.0005 ? 'To collect from party' : (bal(k) < -0.0005 ? 'To give to party' : 'Settled')"></div>
                        <button type="button" x-show="k !== 'cash' && bal(k) < -0.0005" @click="deliverPending(k)"
                                class="mt-1.5 w-full bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-md px-2 py-1 text-[11px]"
                                x-text="'Give ' + Math.abs(bal(k)).toFixed(3) + ' g now'"></button>
                    </div>
                </template>
            </div>
            <div x-show="party && pendingFor(metal) > 0.0005 && ['sale_fixed', 'metal_issue'].includes(type)" x-cloak
                 class="rounded-lg border-2 border-amber-400 bg-amber-50 px-3 py-2 text-[11px] text-amber-900">
                ⚠️ This party already has <strong x-text="pendingFor(metal).toFixed(3) + ' g ' + metal"></strong> booked and waiting to be given.
                To hand that over without charging again, use
                <button type="button" class="underline font-bold" @click="deliverPending(metal.toLowerCase())">Deliver booked / pending metal</button>.
            </div>
            <div x-show="type === 'metal_delivery' && party && fine() - pendingFor(metal) > 0.0005" x-cloak
                 class="rounded-lg border border-rose-300 bg-rose-50 px-3 py-2 text-[11px] text-rose-800">
                Giving <strong x-text="(fine() - pendingFor(metal)).toFixed(3) + ' g'"></strong> more fine than is pending — the extra will show as metal due from the party.
            </div>
            @endif

            <div x-show="isMetal()" class="grid grid-cols-2 md:grid-cols-4 gap-2">
                <div>
                    <label class="block text-slate-500 mb-1">Metal</label>
                    <select name="metal" x-model="metal" @change="rate = rates[metal]; purity = metal === 'Gold' ? 99.5 : 99.9; purePurity = metal === 'Gold' ? 99.5 : 99.9; perKg = metal === 'Silver' ? 13 : 0" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                        <option value="Gold">Gold</option>
                        <option value="Silver">Silver</option>
                    </select>
                </div>
                <template x-if="!isExchange()">
                <div class="contents">
                <div>
                    <label class="block text-slate-500 mb-1" x-text="isExchange() ? 'Impure weight received (g)' : 'Gross weight (g)'"></label>
                    <input type="number" step="0.001" min="0" name="gross_weight" x-model.number="gross" @input="fineEdit = ''" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                </div>
                <div>
                    <label class="block text-slate-500 mb-1" x-text="isExchange() ? 'Touch / purity of impure %' : 'Purity / Touch %'"></label>
                    <input type="number" step="0.01" min="0" max="100" name="purity_pct" x-model.number="purity" @input="fineEdit = ''" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                </div>
                <div>
                    <label class="block text-slate-500 mb-1" x-text="isExchange() ? 'Fine to credit (g) — edit to round' : 'Fine weight'"></label>
                    <template x-if="!isExchange()">
                        <div class="px-2 py-1.5 bg-amber-50 border border-amber-200 rounded-lg font-semibold" x-text="fine().toFixed(3) + ' g'"></div>
                    </template>
                </div>
                </div>
                </template>
            </div>

            <!-- Impure → pure exchange -->
            <div x-show="isExchange()" x-cloak class="space-y-2 border border-amber-200 bg-amber-50/50 rounded-lg p-3">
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
                                <td class="px-1 py-0.5"><input type="number" step="0.001" min="0" :name="isExchange() ? `bars[${i}][gross_weight]` : null" x-model.number="b.gross" @input="b.fineEdit = ''" @keydown.enter.prevent="addBar()" class="w-full border border-slate-300 rounded-lg px-2 py-1.5 bg-white"></td>
                                <td class="px-1 py-0.5"><input type="number" step="0.01" min="0" max="100" :name="isExchange() ? `bars[${i}][purity_pct]` : null" x-model.number="b.purity" @input="b.fineEdit = ''" class="w-full border border-slate-300 rounded-lg px-2 py-1.5 bg-white"></td>
                                <td class="px-1 py-0.5">
                                    <input type="number" step="0.001" min="0" :name="isExchange() ? `bars[${i}][fine_override]` : null" x-model="b.fineEdit" :placeholder="barCalc(b).toFixed(3)"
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
                    <div>
                        <label class="block text-slate-500 mb-1">Pure metal purity %</label>
                        <input type="number" step="0.01" min="0" max="100" name="pure_purity" x-model.number="purePurity" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                    </div>
                    <div>
                        <label class="block text-slate-500 mb-1">Pure weight given (g)</label>
                        <input type="number" step="0.001" min="0" name="pure_weight" x-model="pureWeight" :placeholder="autoPure().toFixed(3)" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                        <div class="text-[10px] text-slate-400 mt-0.5">Blank = full fine value</div>
                    </div>
                    <div>
                        <label class="block text-slate-500 mb-1">Metal charge (g per kg)</label>
                        <input type="number" step="0.001" min="0" max="500" name="metal_charge_per_kg" x-model.number="perKg" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                        <div class="text-[10px] text-slate-500 mt-0.5">Kept: <b x-text="metalCharge().toFixed(3) + ' g'"></b></div>
                    </div>
                    <div>
                        <label class="block text-slate-500 mb-1">Refining / labour ₹</label>
                        <input type="number" step="0.01" min="0" name="exchange_charge" x-model.number="exCharge" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                    </div>
                    <div>
                        <label class="block text-slate-500 mb-1">Metal balance effect</label>
                        <div class="px-2 py-1.5 rounded-lg border font-semibold"
                             :class="Math.abs(exNet()) < 0.0005 ? 'bg-slate-50 border-slate-200' : (exNet() > 0 ? 'bg-rose-50 border-rose-200 text-rose-700' : 'bg-emerald-50 border-emerald-200 text-emerald-700')"
                             x-text="Math.abs(exNet()) < 0.0005 ? 'Even' : Math.abs(exNet()).toFixed(3) + ' g ' + (exNet() > 0 ? 'to collect' : 'to give')"></div>
                    </div>
                </div>
                <div class="text-[11px] text-slate-600">
                    Fine received <strong x-text="fine().toFixed(3) + ' g'"></strong> ·
                    <template x-if="metalCharge() > 0"><span>Metal charge <strong x-text="'− ' + metalCharge().toFixed(3) + ' g'"></strong> ·</span></template>
                    Pure given <strong x-text="pureGross().toFixed(3) + ' g @ ' + (purePurity || 0) + '%'"></strong>
                    = fine <strong x-text="pureFine().toFixed(3) + ' g'"></strong>
                </div>
            </div>

            <div x-show="isPriced()" class="grid grid-cols-2 md:grid-cols-4 gap-2">
                <div>
                    <label class="block text-slate-500 mb-1">Rate fixed (₹/g fine)</label>
                    <input type="number" step="0.01" min="0" name="rate" x-model.number="rate" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                    <div class="text-[10px] text-slate-400 mt-0.5">= ₹<span x-text="(rate * 10).toLocaleString('en-IN')"></span>/10g · ₹<span x-text="(rate * 1000).toLocaleString('en-IN')"></span>/kg</div>
                </div>
                <div class="md:col-span-2">
                    <label class="block text-slate-500 mb-1">Value</label>
                    <div class="px-2 py-1.5 bg-slate-50 border border-slate-200 rounded-lg">
                        <strong>₹<span x-text="total().toLocaleString('en-IN', {minimumFractionDigits: 2})"></span></strong> <span class="text-slate-400">(no GST)</span>
                    </div>
                </div>
            </div>

            <div x-show="!isMetal()">
                <label class="block text-slate-500 mb-1">Amount ₹</label>
                <input type="number" step="0.01" min="0" name="amount" class="w-full md:w-1/2 border border-slate-300 rounded-lg px-2 py-1.5 text-sm font-semibold">
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-2" x-show="isPriced() || !isMetal() || isExchange()">
                <div x-show="isPriced() || isExchange()">
                    <label class="block text-slate-500 mb-1" x-text="isExchange() ? 'Charge received now ₹' : (isSale() ? 'Received now / advance ₹' : 'Paid now ₹')"></label>
                    <input type="number" step="0.01" min="0" name="settled_now" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                </div>
                <div>
                    <label class="block text-slate-500 mb-1">Payment mode</label>
                    <select name="payment_method" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                        <option value="cash">Cash</option>
                        <option value="bank_transfer">Bank / RTGS / NEFT</option>
                        <option value="upi">UPI</option>
                        <option value="cheque">Cheque</option>
                    </select>
                </div>
                <div>
                    <label class="block text-slate-500 mb-1">Reference</label>
                    <input type="text" name="reference_no" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                </div>
            </div>

            <input type="text" name="notes" placeholder="Notes (optional)" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">

            <div class="text-[11px] text-slate-600 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2" x-text="help()"></div>

            <div class="flex flex-wrap items-center gap-4">
                <button class="bg-amber-600 hover:bg-amber-700 text-white font-semibold px-4 py-2 rounded-lg">Save Transaction</button>
                <label class="flex items-center gap-1.5 text-slate-600">
                    <input type="checkbox" name="print_slip" value="1" checked class="accent-amber-600"> Print thermal slip after saving
                </label>
            </div>
        </form>

        <div class="space-y-6">
        <!-- Quick new party -->
        <form action="{{ route($rp . 'party.store') }}" method="POST" class="bg-white border border-amber-200 rounded-xl p-5 space-y-2 text-xs">
            @csrf
            <h2 class="text-sm font-semibold text-slate-800">+ New Party</h2>
            <input id="party_name" type="text" name="party_name" value="{{ old('party_name') }}" required maxlength="120" placeholder="Party / firm name" class="w-full border border-slate-300 rounded-lg px-2 py-2">
            <input type="text" name="party_phone" value="{{ old('party_phone') }}" required maxlength="30" placeholder="Mobile number" class="w-full border border-slate-300 rounded-lg px-2 py-2">
            @error('party_phone')<div class="text-rose-600">{{ $message }}</div>@enderror
            <button class="w-full bg-slate-900 hover:bg-black text-white font-semibold px-4 py-2 rounded-lg">Add party</button>
            <p class="text-slate-400">The new party is selected in the transaction form. Use Opening Balance below to bring forward old dues or metal.</p>
        </form>

        <!-- Opening balance -->
        <form action="{{ route($rp . 'opening') }}" method="POST" class="bg-white border border-slate-200 rounded-xl p-5 space-y-3 text-xs h-fit">
            @csrf
            <h2 class="text-sm font-semibold text-slate-800">Opening Balance</h2>
            <p class="text-slate-500">Carry forward a party's balance from your old books.</p>
            <select name="customer_id" required class="w-full border border-slate-300 rounded-lg px-2 py-2">
                <option value="">Select party…</option>
                @foreach($customers as $c)
                    <option value="{{ $c->id }}" @selected(session('new_party_id') == $c->id)>{{ $c->name }} ({{ $c->phone }})</option>
                @endforeach
            </select>
            <input type="date" name="entry_date" value="{{ now()->startOfYear()->toDateString() }}" required class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
            <div class="grid grid-cols-2 gap-2">
                <input type="number" step="0.01" min="0" name="cash_amount" placeholder="Amount ₹" class="border border-slate-300 rounded-lg px-2 py-1.5">
                <select name="cash_side" class="border border-slate-300 rounded-lg px-2 py-1.5">
                    <option value="receivable">Party owes us</option>
                    <option value="payable">We owe party</option>
                </select>
                <input type="number" step="0.001" min="0" name="gold_fine" placeholder="Gold fine g" class="border border-slate-300 rounded-lg px-2 py-1.5">
                <select name="gold_side" class="border border-slate-300 rounded-lg px-2 py-1.5">
                    <option value="collect">To collect</option>
                    <option value="give">To give</option>
                </select>
                <input type="number" step="0.001" min="0" name="silver_fine" placeholder="Silver fine g" class="border border-slate-300 rounded-lg px-2 py-1.5">
                <select name="silver_side" class="border border-slate-300 rounded-lg px-2 py-1.5">
                    <option value="collect">To collect</option>
                    <option value="give">To give</option>
                </select>
            </div>
            <button class="w-full bg-slate-900 text-white py-1.5 rounded-lg font-semibold">Save Opening</button>
        </form>
        </div>
    </div>

    @if($privateBooks ?? false)
    <!-- Party balances -->
    <div class="bg-white border border-slate-200 rounded-xl p-5">
        <div class="flex flex-wrap items-end justify-between gap-3 mb-3">
            <div>
                <h2 class="text-sm font-semibold text-slate-800">Party Balances — Opening & Closing</h2>
                <p class="text-xs text-slate-500">Collect = party has to give us (money or metal) · Give = we have to give the party.</p>
            </div>
            <form method="GET" class="flex items-end gap-2 text-xs">
                <div><label class="block text-slate-500">From</label><input type="date" name="from" value="{{ $from }}" class="border border-slate-300 rounded-lg px-2 py-1"></div>
                <div><label class="block text-slate-500">To</label><input type="date" name="to" value="{{ $to }}" class="border border-slate-300 rounded-lg px-2 py-1"></div>
                <button class="bg-slate-900 text-white px-3 py-1.5 rounded-lg">Apply</button>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr>
                        <th class="px-2 py-2 text-left">Party</th>
                        <th class="px-2 py-2 text-right">Opening ₹</th>
                        <th class="px-2 py-2 text-right">Billed (Dr)</th>
                        <th class="px-2 py-2 text-right">Paid (Cr)</th>
                        <th class="px-2 py-2 text-right">Closing ₹</th>
                        <th class="px-2 py-2 text-right">Gold Open</th>
                        <th class="px-2 py-2 text-right">Gold Close</th>
                        <th class="px-2 py-2 text-right">Silver Open</th>
                        <th class="px-2 py-2 text-right">Silver Close</th>
                        <th class="px-2 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($balances as $b)
                        <tr>
                            <td class="px-2 py-2 font-medium"><a href="{{ route($rp . 'party', ['customer' => $b->customer_id, 'from' => $from, 'to' => $to]) }}" class="text-amber-700 hover:underline">{{ $b->customer->name ?? '#' . $b->customer_id }}</a></td>
                            @include('bullion.partials.cash', ['v' => $b->open_cash])
                            <td class="px-2 py-2 text-right">₹{{ \App\Support\Inr::format($b->period_debit, 2) }}</td>
                            <td class="px-2 py-2 text-right">₹{{ \App\Support\Inr::format($b->period_credit, 2) }}</td>
                            @include('bullion.partials.cash', ['v' => $b->close_cash, 'bold' => true])
                            @include('bullion.partials.metal', ['v' => $b->open_gold])
                            @include('bullion.partials.metal', ['v' => $b->close_gold, 'bold' => true])
                            @include('bullion.partials.metal', ['v' => $b->open_silver])
                            @include('bullion.partials.metal', ['v' => $b->close_silver, 'bold' => true])
                            <td class="px-2 py-2 text-right whitespace-nowrap">
                                @foreach(['Gold' => $b->close_gold, 'Silver' => $b->close_silver] as $m => $v)
                                    @if($v < -0.0005)
                                        <a href="{{ route($rp . 'index', ['party' => $b->customer_id, 'deliver' => $m]) }}" class="inline-block bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded px-2 py-0.5 ml-1">Give {{ $m }}</a>
                                    @endif
                                @endforeach
                                <a href="{{ route($rp . 'party', ['customer' => $b->customer_id, 'delete' => 1]) }}#delete-party" title="Delete this party's bullion" class="inline-block text-rose-500 hover:text-rose-700 ml-1">🗑</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="px-2 py-6 text-center text-slate-400">No bullion transactions yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Recent entries -->
    <div class="bg-white border border-slate-200 rounded-xl p-5">
        <h2 class="text-sm font-semibold text-slate-800 mb-3">Recent Entries</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr><th class="px-2 py-2 text-left">Date</th><th class="px-2 py-2 text-left">Voucher</th><th class="px-2 py-2 text-left">Party</th><th class="px-2 py-2 text-left">Type</th><th class="px-2 py-2 text-right">Fine</th><th class="px-2 py-2 text-right">Rate</th><th class="px-2 py-2 text-right">₹ Effect</th><th class="px-2 py-2 text-right">Metal Effect</th><th></th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($recent as $e)
                        <tr>
                            <td class="px-2 py-2 whitespace-nowrap">{{ $e->entry_date->format('d M Y') }}</td>
                            <td class="px-2 py-2 font-medium whitespace-nowrap">{{ $e->voucher_no }}
                                @if($e->is_gst)<span class="ml-1 rounded px-1.5 py-0.5 text-[10px] font-bold bg-emerald-100 text-emerald-800" title="Saved before bullion became non-GST only">GST (old)</span>@endif
                            </td>
                            <td class="px-2 py-2">{{ $e->customer->name ?? '-' }}</td>
                            <td class="px-2 py-2 text-slate-600">{{ $e->typeLabel() }}</td>
                            <td class="px-2 py-2 text-right">{{ $e->fine_weight > 0 ? \App\Support\Inr::format($e->fine_weight, 3) . 'g ' . $e->metal : '' }}
                                @if($e->calc_fine_weight !== null && abs($e->calc_fine_weight - $e->fine_weight) >= 0.0001)
                                    <div class="text-[10px] text-slate-400" title="Exact fine; the slip shows the rounded figure">actual {{ number_format($e->calc_fine_weight, 4) }}g</div>
                                @endif
                            </td>
                            <td class="px-2 py-2 text-right">{{ $e->rate > 0 ? '₹' . \App\Support\Inr::format($e->rate, 2) : '' }}</td>
                            @include('bullion.partials.cash', ['v' => $e->cash_delta])
                            @include('bullion.partials.metal', ['v' => $e->metal_delta, 'metal' => $e->metal])
                            <td class="px-2 py-2 text-right">
                                <a href="{{ route($rp . 'print', $e) }}" class="text-amber-700 hover:underline mr-2">Print</a>
                                @if(($privateBooks ?? false) && str_starts_with($e->type, 'exchange'))
                                    <a href="{{ route('nongst.bullion.exchange.edit', $e->voucher_no) }}" class="text-indigo-600 hover:underline mr-2">Edit</a>
                                @endif
                                <form class="inline" action="{{ route($rp . 'destroy', $e) }}" method="POST" onsubmit="return confirm('Delete this entry?')">
                                    @csrf @method('DELETE')
                                    <button class="text-rose-600 hover:underline">Delete</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
function bullionForm() {
    return {
        rates: @json($rates),
        live: @json($live),
        party: '{{ old('customer_id', session('new_party_id') ?? request('party')) }}',
        init() {
            const m = '{{ request('deliver') }}';
            if (m && this.party) this.$nextTick(() => this.deliverPending(m.toLowerCase()));
        },
        pendingFor(metal) { const v = this.bal(String(metal).toLowerCase()); return v < 0 ? -v : 0; },
        deliverPending(k) {
            const pending = this.pendingFor(k);
            if (pending <= 0) return;
            this.type = 'metal_delivery';
            this.metal = k === 'gold' ? 'Gold' : 'Silver';
            this.purity = this.metal === 'Gold' ? 99.5 : 99.9;
            this.gross = +(pending * 100 / this.purity).toFixed(3);
            this.$nextTick(() => document.querySelector('[name=gross_weight]')?.focus());
        },
        bal(k) { return +((this.live[this.party] || {})[k] || 0); },
        fmtBal(k) {
            const v = Math.abs(this.bal(k));
            return k === 'cash' ? '₹' + v.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : v.toFixed(3) + ' g';
        },
        type: '{{ old('type', 'sale_fixed') }}',
        metal: 'Gold',
        gross: 0,
        purity: 99.5,
        rate: {{ $rates['Gold'] }},
        gst: 0,
        isMetal() { return !['cash_receipt', 'cash_payment'].includes(this.type); },
        isPriced() { return ['sale_fixed', 'rate_fix_sale', 'purchase_fixed', 'rate_fix_purchase'].includes(this.type); },
        purePurity: 99.5,
        pureWeight: '',
        fineEdit: '',
        exCharge: 0,
        perKg: 0, // 13 g per kg is filled in when Silver is picked
        metalCharge() { return +((this.fine() / 1000) * (+this.perKg || 0)).toFixed(3); },
        barKey: 1,
        bars: [{ key: 1, gross: null, purity: 99.9, fineEdit: '' }],
        addBar() {
            const last = this.bars[this.bars.length - 1];
            this.bars.push({ key: ++this.barKey, gross: null, purity: last ? last.purity : 99.9, fineEdit: '' });
            this.$nextTick(() => document.querySelector(`[name="bars[${this.bars.length - 1}][gross_weight]"]`)?.focus());
        },
        barCalc(b) { return +((b.gross || 0) * (b.purity || 0) / 100).toFixed(4); },
        barFine(b) { return b.fineEdit !== '' && b.fineEdit !== null ? +(+b.fineEdit || 0).toFixed(3) : +this.barCalc(b).toFixed(3); },
        barsGross() { return +this.bars.reduce((t, b) => t + (+b.gross || 0), 0).toFixed(3); },
        isExchange() { return this.type === 'exchange'; },
        autoPure() { return (this.purePurity || 0) > 0 ? (this.fine() - this.metalCharge()) * 100 / this.purePurity : 0; },
        pureGross() { return this.pureWeight === '' || this.pureWeight === null ? +this.autoPure().toFixed(3) : (+this.pureWeight || 0); },
        pureFine() { return +(this.pureGross() * (this.purePurity || 0) / 100).toFixed(3); },
        exNet() { return +(this.pureFine() + this.metalCharge() - this.fine()).toFixed(3); },
        isSale() { return ['sale_fixed', 'rate_fix_sale'].includes(this.type); },
        calcFine() { return +((this.gross || 0) * (this.purity || 0) / 100).toFixed(4); },
        // Exchange: the counter may round the fine it credits; everything else uses that figure
        fine() {
            if (this.isExchange()) return +this.bars.reduce((t, b) => t + this.barFine(b), 0).toFixed(3);
            return +((this.gross || 0) * (this.purity || 0) / 100).toFixed(3);
        },
        metalValue() { return +(this.fine() * (this.rate || 0)).toFixed(2); },
        gstValue() { return +(this.metalValue() * (this.gst || 0) / 100).toFixed(2); },
        total() { return +(this.metalValue() + this.gstValue()).toFixed(2); },
        help() {
            return {
                sale_fixed: 'Metal handed over and price fixed now. Party owes the amount; enter anything received now.',
                metal_delivery: 'Hand over metal the party already booked / paid for. No new amount is charged — it only reduces the metal we owe them. Weight is filled for the full pending fine; change it for a part delivery.',
                metal_issue: 'Metal handed over without fixing the price → party owes us this fine metal. Use "Rate booking" when they fix the price. Also use this to deliver metal against an earlier booking.',
                rate_fix_sale: 'Party fixes/books the price for this weight. If they already hold our metal on credit, it closes that metal balance. Otherwise we now owe them the metal (delivery pending). Enter the advance received.',
                purchase_fixed: 'Metal received from party and price fixed now → we owe the amount.',
                metal_receipt: 'Metal received without fixing price (or party returns metal) → reduces what they owe / we owe them metal.',
                rate_fix_purchase: 'Fix the price for metal we hold from the party → metal balance converts to money we owe.',
                exchange: 'Party gives old / impure metal; we give pure metal back. Fine metal not given back stays as metal due to the party; pure given extra is metal due from them. Refining / labour charge is added to their money balance.',
                cash_receipt: 'Money received from the party; reduces their ₹ balance.',
                cash_payment: 'Money paid to the party; reduces what we owe them.',
            }[this.type];
        },
    };
}
</script>
@endpush
