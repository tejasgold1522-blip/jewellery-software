@extends('layouts.app')

@section('header', 'Bullion Desk — Gold & Silver Trading')

@php
    $metalFmt = fn ($v) => number_format(abs($v), 3) . 'g';
@endphp

@section('content')
<div class="space-y-6">
    <!-- Position summary -->
    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3">
        <div class="bg-white border border-slate-200 rounded-xl p-4">
            <div class="text-[11px] uppercase text-slate-500 font-semibold">Money to collect</div>
            <div class="text-lg font-bold text-rose-600">₹{{ number_format($totals['receivable'], 2) }}</div>
        </div>
        <div class="bg-white border border-slate-200 rounded-xl p-4">
            <div class="text-[11px] uppercase text-slate-500 font-semibold">Money to pay</div>
            <div class="text-lg font-bold text-emerald-700">₹{{ number_format($totals['payable'], 2) }}</div>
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

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <!-- New transaction -->
        <form x-data="bullionForm()" action="{{ route('bullion.store') }}" method="POST" class="xl:col-span-2 bg-white border border-slate-200 rounded-xl p-5 space-y-3 text-xs">
            @csrf
            <h2 class="text-sm font-semibold text-slate-800">New Bullion Transaction</h2>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                <div class="md:col-span-2">
                    <label class="block text-slate-500 mb-1">Transaction type</label>
                    <select name="type" x-model="type" class="w-full border border-slate-300 rounded-lg px-2 py-2">
                        <optgroup label="Selling">
                            <option value="sale_fixed">Sale — deliver metal now, rate fixed now</option>
                            <option value="metal_issue">Give metal on credit (rate fix later) / deliver against booking</option>
                            <option value="rate_fix_sale">Rate booking / advance — fix sale price (deliver later or against credit metal)</option>
                        </optgroup>
                        <optgroup label="Buying">
                            <option value="purchase_fixed">Purchase — receive metal now, rate fixed now</option>
                            <option value="metal_receipt">Receive metal (rate fix later) / party returns metal</option>
                            <option value="rate_fix_purchase">Fix purchase price against metal received</option>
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
                <select name="customer_id" required class="w-full border border-slate-300 rounded-lg px-2 py-2">
                    <option value="">Select party / customer…</option>
                    @foreach($customers as $c)
                        <option value="{{ $c->id }}" @selected(old('customer_id') == $c->id)>{{ $c->name }} ({{ $c->phone }})</option>
                    @endforeach
                </select>
            </div>

            <div x-show="isMetal()" class="grid grid-cols-2 md:grid-cols-4 gap-2">
                <div>
                    <label class="block text-slate-500 mb-1">Metal</label>
                    <select name="metal" x-model="metal" @change="rate = rates[metal]; purity = metal === 'Gold' ? 99.5 : 99.9" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                        <option value="Gold">Gold</option>
                        <option value="Silver">Silver</option>
                    </select>
                </div>
                <div>
                    <label class="block text-slate-500 mb-1">Gross weight (g)</label>
                    <input type="number" step="0.001" min="0" name="gross_weight" x-model.number="gross" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                </div>
                <div>
                    <label class="block text-slate-500 mb-1">Purity / Touch %</label>
                    <input type="number" step="0.01" min="0" max="100" name="purity_pct" x-model.number="purity" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                </div>
                <div>
                    <label class="block text-slate-500 mb-1">Fine weight</label>
                    <div class="px-2 py-1.5 bg-amber-50 border border-amber-200 rounded-lg font-semibold" x-text="fine().toFixed(3) + ' g'"></div>
                </div>
            </div>

            <div x-show="isPriced()" class="grid grid-cols-2 md:grid-cols-4 gap-2">
                <div>
                    <label class="block text-slate-500 mb-1">Rate fixed (₹/g fine)</label>
                    <input type="number" step="0.01" min="0" name="rate" x-model.number="rate" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                    <div class="text-[10px] text-slate-400 mt-0.5">= ₹<span x-text="(rate * 10).toLocaleString('en-IN')"></span>/10g · ₹<span x-text="(rate * 1000).toLocaleString('en-IN')"></span>/kg</div>
                </div>
                <div>
                    <label class="block text-slate-500 mb-1">GST %</label>
                    <input type="number" step="0.01" min="0" name="gst_rate" x-model.number="gst" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-slate-500 mb-1">Value</label>
                    <div class="px-2 py-1.5 bg-slate-50 border border-slate-200 rounded-lg">
                        ₹<span x-text="metalValue().toLocaleString('en-IN', {minimumFractionDigits: 2})"></span>
                        + GST ₹<span x-text="gstValue().toLocaleString('en-IN', {minimumFractionDigits: 2})"></span>
                        = <strong>₹<span x-text="total().toLocaleString('en-IN', {minimumFractionDigits: 2})"></span></strong>
                    </div>
                </div>
            </div>

            <div x-show="!isMetal()">
                <label class="block text-slate-500 mb-1">Amount ₹</label>
                <input type="number" step="0.01" min="0" name="amount" class="w-full md:w-1/2 border border-slate-300 rounded-lg px-2 py-1.5 text-sm font-semibold">
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-2" x-show="isPriced() || !isMetal()">
                <div x-show="isPriced()">
                    <label class="block text-slate-500 mb-1" x-text="isSale() ? 'Received now / advance ₹' : 'Paid now ₹'"></label>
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

            <button class="bg-amber-600 hover:bg-amber-700 text-white font-semibold px-4 py-2 rounded-lg">Save Transaction</button>
        </form>

        <!-- Opening balance -->
        <form action="{{ route('bullion.opening') }}" method="POST" class="bg-white border border-slate-200 rounded-xl p-5 space-y-3 text-xs h-fit">
            @csrf
            <h2 class="text-sm font-semibold text-slate-800">Opening Balance</h2>
            <p class="text-slate-500">Carry forward a party's balance from your old books.</p>
            <select name="customer_id" required class="w-full border border-slate-300 rounded-lg px-2 py-2">
                <option value="">Select party…</option>
                @foreach($customers as $c)
                    <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->phone }})</option>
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

    <!-- Party balances -->
    <div class="bg-white border border-slate-200 rounded-xl p-5">
        <div class="flex flex-wrap items-end justify-between gap-3 mb-3">
            <div>
                <h2 class="text-sm font-semibold text-slate-800">Party Balances — Opening & Closing</h2>
                <p class="text-xs text-slate-500">₹ Dr = party owes us · Cr = we owe party. Metal: Collect = party owes us · Give = we owe party.</p>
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
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($balances as $b)
                        <tr>
                            <td class="px-2 py-2 font-medium"><a href="{{ route('bullion.party', ['customer' => $b->customer_id, 'from' => $from, 'to' => $to]) }}" class="text-amber-700 hover:underline">{{ $b->customer->name ?? '#' . $b->customer_id }}</a></td>
                            @include('bullion.partials.cash', ['v' => $b->open_cash])
                            <td class="px-2 py-2 text-right">₹{{ number_format($b->period_debit, 2) }}</td>
                            <td class="px-2 py-2 text-right">₹{{ number_format($b->period_credit, 2) }}</td>
                            @include('bullion.partials.cash', ['v' => $b->close_cash, 'bold' => true])
                            @include('bullion.partials.metal', ['v' => $b->open_gold])
                            @include('bullion.partials.metal', ['v' => $b->close_gold, 'bold' => true])
                            @include('bullion.partials.metal', ['v' => $b->open_silver])
                            @include('bullion.partials.metal', ['v' => $b->close_silver, 'bold' => true])
                        </tr>
                    @empty
                        <tr><td colspan="9" class="px-2 py-6 text-center text-slate-400">No bullion transactions yet.</td></tr>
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
                            <td class="px-2 py-2 font-medium">{{ $e->voucher_no }}</td>
                            <td class="px-2 py-2">{{ $e->customer->name ?? '-' }}</td>
                            <td class="px-2 py-2 text-slate-600">{{ $e->typeLabel() }}</td>
                            <td class="px-2 py-2 text-right">{{ $e->fine_weight > 0 ? number_format($e->fine_weight, 3) . 'g ' . $e->metal : '' }}</td>
                            <td class="px-2 py-2 text-right">{{ $e->rate > 0 ? '₹' . number_format($e->rate, 2) : '' }}</td>
                            @include('bullion.partials.cash', ['v' => $e->cash_delta])
                            @include('bullion.partials.metal', ['v' => $e->metal_delta, 'metal' => $e->metal])
                            <td class="px-2 py-2 text-right">
                                <form action="{{ route('bullion.destroy', $e) }}" method="POST" onsubmit="return confirm('Delete this entry?')">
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
</div>
@endsection

@push('scripts')
<script>
function bullionForm() {
    return {
        rates: @json($rates),
        type: '{{ old('type', 'sale_fixed') }}',
        metal: 'Gold',
        gross: 0,
        purity: 99.5,
        rate: {{ $rates['Gold'] }},
        gst: 3,
        isMetal() { return !['cash_receipt', 'cash_payment'].includes(this.type); },
        isPriced() { return ['sale_fixed', 'rate_fix_sale', 'purchase_fixed', 'rate_fix_purchase'].includes(this.type); },
        isSale() { return ['sale_fixed', 'rate_fix_sale'].includes(this.type); },
        fine() { return +((this.gross || 0) * (this.purity || 0) / 100).toFixed(3); },
        metalValue() { return +(this.fine() * (this.rate || 0)).toFixed(2); },
        gstValue() { return +(this.metalValue() * (this.gst || 0) / 100).toFixed(2); },
        total() { return +(this.metalValue() + this.gstValue()).toFixed(2); },
        help() {
            return {
                sale_fixed: 'Metal handed over and price fixed now. Party owes the amount; enter anything received now.',
                metal_issue: 'Metal handed over without fixing the price → party owes us this fine metal. Use "Rate booking" when they fix the price. Also use this to deliver metal against an earlier booking.',
                rate_fix_sale: 'Party fixes/books the price for this weight. If they already hold our metal on credit, it closes that metal balance. Otherwise we now owe them the metal (delivery pending). Enter the advance received.',
                purchase_fixed: 'Metal received from party and price fixed now → we owe the amount.',
                metal_receipt: 'Metal received without fixing price (or party returns metal) → reduces what they owe / we owe them metal.',
                rate_fix_purchase: 'Fix the price for metal we hold from the party → metal balance converts to money we owe.',
                cash_receipt: 'Money received from the party; reduces their ₹ balance.',
                cash_payment: 'Money paid to the party; reduces what we owe them.',
            }[this.type];
        },
    };
}
</script>
@endpush
