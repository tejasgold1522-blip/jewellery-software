@extends('layouts.app')

@section('header', 'Customer Profile — ' . $customer->name)

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="space-y-6">
    <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
        <div>
            <div class="text-xs text-slate-400">{{ $customer->customer_code }}</div>
            <h2 class="text-lg font-bold text-slate-900">{{ $customer->name }}</h2>
            <div class="text-xs text-slate-600 mt-1">{{ $customer->phone }} · {{ $customer->email }}</div>
            <div class="text-xs text-slate-500 mt-1">{{ $customer->address }}</div>
            <div class="mt-2 inline-block px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 text-xs font-bold uppercase">{{ $customer->group_tier }} Member</div>
        </div>

        <div class="border-t border-slate-100 pt-3 text-xs space-y-1">
            @if($customer->gstin)<div><span class="text-slate-500">Company:</span> <strong>{{ $customer->company_name }}</strong> · GSTIN {{ $customer->gstin }}</div>@endif
            <div><span class="text-slate-500">PAN:</span> {{ $customer->pan_number ?? '-' }}</div>
            <div><span class="text-slate-500">DOB:</span> {{ $customer->dob?->format('d M Y') ?? '-' }}</div>
            <div><span class="text-slate-500">Anniversary:</span> {{ $customer->anniversary?->format('d M Y') ?? '-' }}</div>
            <div><span class="text-slate-500">Loyalty Points:</span> <strong class="text-emerald-700">{{ $customer->loyalty_points }}</strong></div>
            <div><span class="text-slate-500">Outstanding:</span> <strong class="text-rose-600">₹{{ number_format($due, 2) }}</strong></div>
            @if($advance > 0)
                <div><span class="text-slate-500">Advance with us:</span> <strong class="text-emerald-700">₹{{ number_format($advance, 2) }}</strong></div>
            @endif
            <div><a href="{{ route('bullion.party', $customer) }}" class="text-amber-700 hover:underline">Bullion ledger →</a></div>
        </div>

        <form action="{{ route('crm.loyalty', $customer) }}" method="POST" class="border-t border-slate-100 pt-3 space-y-2 text-xs">
            @csrf
            <div class="font-semibold text-slate-700">Adjust / Redeem Loyalty Points</div>
            <div class="grid grid-cols-2 gap-2">
                <select name="type" class="border border-slate-300 rounded-lg px-2 py-1.5">
                    <option value="earn">Add Points</option>
                    <option value="redeem">Redeem Points</option>
                </select>
                <input type="number" name="points" min="1" required placeholder="Points" class="border border-slate-300 rounded-lg px-2 py-1.5">
            </div>
            <input type="text" name="description" required placeholder="Reason / Reference" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5">
            <button class="w-full bg-slate-900 text-white py-1.5 rounded-lg font-semibold">Update Points</button>
        </form>
    </div>

    <form action="{{ route('crm.receipts.store', $customer) }}" method="POST" class="bg-white rounded-xl border border-slate-200 p-5 space-y-2 text-xs">
        @csrf
        <div class="font-semibold text-slate-800 text-sm">Receive Payment</div>
        <p class="text-slate-500">Saved as one dated receipt. It closes the oldest unpaid bills first; any excess is kept as advance for the next bill.</p>
        <div class="grid grid-cols-2 gap-2">
            <input type="number" step="0.01" min="1" name="amount" required placeholder="Amount ₹" class="border border-slate-300 rounded-lg px-2 py-1.5 text-sm font-semibold">
            <input type="date" name="received_at" value="{{ now()->toDateString() }}" class="border border-slate-300 rounded-lg px-2 py-1.5">
        </div>
        <div class="grid grid-cols-2 gap-2">
            <select name="method" class="border border-slate-300 rounded-lg px-2 py-1.5">
                <option value="cash">Cash</option>
                <option value="upi">UPI</option>
                <option value="card">Card</option>
                <option value="bank_transfer">Bank Transfer</option>
                <option value="cheque">Cheque</option>
            </select>
            <input type="text" name="reference_no" placeholder="Reference / UTR" class="border border-slate-300 rounded-lg px-2 py-1.5">
        </div>
        <input type="text" name="notes" placeholder="Notes (optional)" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5">
        <button class="w-full bg-emerald-600 hover:bg-emerald-700 text-white py-1.5 rounded-lg font-semibold">Save Payment & Adjust Bills</button>
    </form>
    </div>

    <div class="lg:col-span-2 space-y-6">
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h3 class="text-sm font-semibold text-slate-800 mb-3">Bills</h3>
            <table class="w-full text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr><th class="px-2 py-2 text-left">Invoice</th><th class="px-2 py-2 text-left">Date</th><th class="px-2 py-2 text-right">Amount</th><th class="px-2 py-2 text-right">Paid</th><th class="px-2 py-2 text-right">Balance</th><th class="px-2 py-2 text-center">Status</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($customer->invoices->sortBy(fn ($i) => $i->billed_at->format('Y-m-d') . $i->invoice_no) as $inv)
                        <tr>
                            <td class="px-2 py-2 font-medium"><a href="{{ route('pos.invoice', $inv) }}" class="text-amber-700 hover:underline">{{ $inv->invoice_no }}</a></td>
                            <td class="px-2 py-2">{{ $inv->billed_at->format('d M Y') }}</td>
                            <td class="px-2 py-2 text-right font-semibold">₹{{ number_format($inv->grand_total, 2) }}</td>
                            <td class="px-2 py-2 text-right">₹{{ number_format($inv->paid_amount, 2) }}</td>
                            <td class="px-2 py-2 text-right {{ $inv->balance_due > 0 ? 'text-rose-600 font-semibold' : 'text-slate-400' }}">₹{{ number_format($inv->balance_due, 2) }}</td>
                            <td class="px-2 py-2 text-center">{{ ucfirst($inv->status) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h3 class="text-sm font-semibold text-slate-800 mb-1">Account Statement</h3>
            <p class="text-xs text-slate-500 mb-3">Date-wise bills and payments with running balance.</p>
            <table class="w-full text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr><th class="px-2 py-2 text-left">Date</th><th class="px-2 py-2 text-left">Ref</th><th class="px-2 py-2 text-left">Details</th><th class="px-2 py-2 text-right">Bill (Dr)</th><th class="px-2 py-2 text-right">Paid (Cr)</th><th class="px-2 py-2 text-right">Balance</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($statement as $row)
                        <tr>
                            <td class="px-2 py-2 whitespace-nowrap">{{ $row['date']->format('d M Y') }}</td>
                            <td class="px-2 py-2 font-medium whitespace-nowrap">{{ $row['ref'] }}</td>
                            <td class="px-2 py-2 text-slate-500">{{ $row['type'] }} · {{ $row['details'] }}</td>
                            <td class="px-2 py-2 text-right">{{ $row['debit'] ? '₹' . number_format($row['debit'], 2) : '' }}</td>
                            <td class="px-2 py-2 text-right text-emerald-700">{{ $row['credit'] ? '₹' . number_format($row['credit'], 2) : '' }}</td>
                            <td class="px-2 py-2 text-right font-semibold {{ $row['balance'] > 0 ? 'text-rose-600' : 'text-emerald-700' }}">₹{{ number_format(abs($row['balance']), 2) }} {{ $row['balance'] < 0 ? 'Adv' : '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-2 py-6 text-center text-slate-400">No bills or payments yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h3 class="text-sm font-semibold text-slate-800 mb-3">Payment Receipts</h3>
            <table class="w-full text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr><th class="px-2 py-2 text-left">Date</th><th class="px-2 py-2 text-left">Receipt</th><th class="px-2 py-2 text-right">Amount</th><th class="px-2 py-2 text-left">Adjusted to</th><th class="px-2 py-2 text-right">Advance</th><th></th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($receipts as $r)
                        <tr>
                            <td class="px-2 py-2">{{ $r->received_at->format('d M Y') }}</td>
                            <td class="px-2 py-2 font-medium">{{ $r->receipt_no }}<div class="text-[10px] text-slate-400">{{ strtoupper($r->method) }} {{ $r->reference_no }}</div></td>
                            <td class="px-2 py-2 text-right font-semibold">₹{{ number_format($r->amount, 2) }}</td>
                            <td class="px-2 py-2 text-slate-600">
                                @foreach($r->allocations as $a)
                                    <div>{{ $customer->invoices->firstWhere('id', $a->invoice_id)?->invoice_no ?? '#' . $a->invoice_id }} — ₹{{ number_format($a->amount, 2) }}</div>
                                @endforeach
                            </td>
                            <td class="px-2 py-2 text-right text-emerald-700">{{ $r->unallocated_amount > 0 ? '₹' . number_format($r->unallocated_amount, 2) : '' }}</td>
                            <td class="px-2 py-2 text-right">
                                <form action="{{ route('crm.receipts.destroy', $r) }}" method="POST" onsubmit="return confirm('Reverse this payment? Bills it settled will reopen.')">
                                    @csrf @method('DELETE')
                                    <button class="text-rose-600 hover:underline">Reverse</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-2 py-6 text-center text-slate-400">No receipts recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h3 class="text-sm font-semibold text-slate-800 mb-3">Loyalty Ledger</h3>
            <div class="space-y-1.5 text-xs">
                @foreach($customer->loyaltyTransactions as $lt)
                    <div class="flex justify-between border-b border-slate-100 pb-1">
                        <span>{{ $lt->description }} ({{ ucfirst($lt->type) }})</span>
                        <span class="font-semibold {{ $lt->type === 'redeem' ? 'text-rose-600' : 'text-emerald-700' }}">{{ $lt->type === 'redeem' ? '-' : '+' }}{{ $lt->points }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection
