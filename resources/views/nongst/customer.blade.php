@extends('nongst.layout')

@section('header', 'Customer Account — ' . $customer->name)

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="space-y-4">
        <div class="bg-white border border-slate-200 rounded-xl p-5 text-xs space-y-1.5">
            <div class="text-sm font-bold text-slate-900">{{ $customer->name }}</div>
            <div class="text-slate-500">{{ $customer->phone }} · {{ $customer->customer_code }}</div>
            <div class="border-t border-slate-100 pt-2 mt-2 flex justify-between"><span>GST dues</span><strong class="text-rose-600">₹{{ \App\Support\Inr::format($gstDue, 2) }}</strong></div>
            <div class="flex justify-between"><span>Non-GST dues</span><strong class="text-rose-600">₹{{ \App\Support\Inr::format($nongstDue, 2) }}</strong></div>
            @if($gstAdvance + $nongstAdvance > 0)
                <div class="flex justify-between"><span>Advance (GST / Non-GST)</span><strong class="text-emerald-700">₹{{ \App\Support\Inr::format($gstAdvance, 2) }} / ₹{{ \App\Support\Inr::format($nongstAdvance, 2) }}</strong></div>
            @endif
            <div class="flex justify-between border-t border-slate-100 pt-1.5 text-sm"><span class="font-semibold">Total due</span><strong class="text-rose-600">₹{{ \App\Support\Inr::format($gstDue + $nongstDue, 2) }}</strong></div>
        </div>

        <form action="{{ route('nongst.receipts.store', $customer) }}" method="POST" class="bg-white border border-slate-200 rounded-xl p-5 space-y-2 text-xs">
            @csrf
            <div class="font-semibold text-slate-800 text-sm">Receive Payment</div>
            <p class="text-slate-500">Closes the oldest unpaid bills of the chosen book first; any excess is kept as advance.</p>
            <select name="book" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                <option value="nongst">Non-GST book</option>
                <option value="gst">GST book</option>
            </select>
            <div class="grid grid-cols-2 gap-2">
                <input type="number" step="0.01" min="1" name="amount" required placeholder="Amount ₹" class="border border-slate-300 rounded-lg px-2 py-1.5 text-sm font-semibold">
                <input type="date" name="received_at" value="{{ now()->toDateString() }}" class="border border-slate-300 rounded-lg px-2 py-1.5">
                <select name="method" class="border border-slate-300 rounded-lg px-2 py-1.5">
                    <option value="cash">Cash</option>
                    <option value="upi">UPI</option>
                    <option value="bank_transfer">Bank Transfer</option>
                    <option value="card">Card</option>
                    <option value="cheque">Cheque</option>
                </select>
                <input type="text" name="reference_no" placeholder="Reference" class="border border-slate-300 rounded-lg px-2 py-1.5">
            </div>
            <button class="w-full bg-emerald-600 hover:bg-emerald-700 text-white py-1.5 rounded-lg font-semibold">Save Payment & Adjust Bills</button>
        </form>
    </div>

    <div class="lg:col-span-2 bg-white border border-slate-200 rounded-xl p-5 overflow-x-auto">
        <h3 class="text-sm font-semibold text-slate-800 mb-1">Combined Statement (GST + Non-GST)</h3>
        <p class="text-xs text-slate-500 mb-3">Date-wise bills and payments with running balance across both books.</p>
        <table class="w-full text-xs">
            <thead class="bg-slate-50 text-slate-500 uppercase">
                <tr><th class="px-2 py-2 text-left">Date</th><th class="px-2 py-2 text-left">Ref</th><th class="px-2 py-2 text-left">Book</th><th class="px-2 py-2 text-left">Details</th><th class="px-2 py-2 text-right">Bill (Dr)</th><th class="px-2 py-2 text-right">Paid (Cr)</th><th class="px-2 py-2 text-right">Balance</th><th></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($statement as $row)
                    <tr>
                        <td class="px-2 py-2 whitespace-nowrap">{{ $row['date']->format('d M Y') }}</td>
                        <td class="px-2 py-2 font-medium whitespace-nowrap">
                            @isset($row['invoice'])
                                <a href="{{ route('nongst.invoice', $row['invoice']->id) }}" class="text-indigo-700 hover:underline">{{ $row['ref'] }}</a>
                            @else
                                {{ $row['ref'] }}
                            @endisset
                        </td>
                        <td class="px-2 py-2"><span class="px-1.5 py-0.5 rounded text-[10px] font-bold {{ $row['is_gst'] ? 'bg-amber-100 text-amber-800' : 'bg-indigo-100 text-indigo-800' }}">{{ $row['is_gst'] ? 'GST' : 'NON-GST' }}</span></td>
                        <td class="px-2 py-2 text-slate-500">{{ $row['type'] }} · {{ $row['details'] }}</td>
                        <td class="px-2 py-2 text-right">{{ $row['debit'] ? '₹' . \App\Support\Inr::format($row['debit'], 2) : '' }}</td>
                        <td class="px-2 py-2 text-right text-emerald-700">{{ $row['credit'] ? '₹' . \App\Support\Inr::format($row['credit'], 2) : '' }}</td>
                        <td class="px-2 py-2 text-right font-semibold {{ $row['balance'] > 0 ? 'text-rose-600' : 'text-emerald-700' }}">₹{{ \App\Support\Inr::format(abs($row['balance']), 2) }} {{ $row['balance'] < 0 ? 'Adv' : '' }}</td>
                        <td class="px-2 py-2 text-right">
                            @isset($row['receipt'])
                                <form action="{{ route('nongst.receipts.destroy', $row['receipt']) }}" method="POST" onsubmit="return confirm('Reverse this payment? Bills it settled will reopen.')">
                                    @csrf @method('DELETE')
                                    <button class="text-rose-600 hover:underline">Reverse</button>
                                </form>
                            @endisset
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-2 py-6 text-center text-slate-400">No bills or payments yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
