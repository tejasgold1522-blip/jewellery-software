@extends($bullionLayout ?? 'layouts.app')

@section('header', 'Bullion Ledger — ' . $customer->name)

@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3 no-print">
        <a href="{{ route($rp . 'index') }}" class="text-xs text-amber-700 hover:underline">← Bullion Desk</a>
        <div class="flex items-end gap-2 text-xs">
            <form method="GET" class="flex items-end gap-2">
                <div><label class="block text-slate-500">From</label><input type="date" name="from" value="{{ $from }}" class="border border-slate-300 rounded-lg px-2 py-1"></div>
                <div><label class="block text-slate-500">To</label><input type="date" name="to" value="{{ $to }}" class="border border-slate-300 rounded-lg px-2 py-1"></div>
                <button class="bg-slate-900 text-white px-3 py-1.5 rounded-lg">Apply</button>
            </form>
            <a href="{{ route($rp . 'party', ['customer' => $customer->id, 'from' => $from, 'to' => $to, 'thermal' => 1, 'autoprint' => 1]) }}" class="bg-slate-900 text-white px-3 py-1.5 rounded-lg">🧾 Thermal statement</a>
            <button onclick="window.print()" class="bg-amber-600 text-white px-3 py-1.5 rounded-lg">🖨️ Print A4</button>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs">
        @foreach(['Opening (' . \Carbon\Carbon::parse($from)->format('d M Y') . ')' => $openingRow, 'Closing (' . \Carbon\Carbon::parse($to)->format('d M Y') . ')' => $closing] as $label => $bal)
            <div class="bg-white border border-slate-200 rounded-xl p-4 space-y-1">
                <div class="uppercase font-semibold text-slate-500">{{ $label }}</div>
                <div>Money: <strong class="{{ $bal['cash'] > 0 ? 'text-rose-600' : 'text-emerald-700' }}">₹{{ \App\Support\Inr::format(abs($bal['cash']), 2) }} {{ $bal['cash'] > 0 ? '(party owes us)' : ($bal['cash'] < 0 ? '(we owe party)' : '') }}</strong></div>
                <div>Gold: <strong>{{ \App\Support\Inr::format(abs($bal['gold']), 3) }}g {{ $bal['gold'] > 0 ? '(to collect)' : ($bal['gold'] < 0 ? '(to give)' : '') }}</strong></div>
                <div>Silver: <strong>{{ \App\Support\Inr::format(abs($bal['silver']), 3) }}g {{ $bal['silver'] > 0 ? '(to collect)' : ($bal['silver'] < 0 ? '(to give)' : '') }}</strong></div>
            </div>
        @endforeach
        <div class="bg-white border border-slate-200 rounded-xl p-4 space-y-1">
            <div class="uppercase font-semibold text-slate-500">Party</div>
            <div class="font-semibold text-slate-900">{{ $customer->name }}</div>
            <div>{{ $customer->phone }}</div>
            <div class="text-slate-500">{{ $customer->address }}</div>
        </div>
    </div>

    <div class="bg-white border border-slate-200 rounded-xl p-5 overflow-x-auto">
        <table class="w-full text-xs">
            <thead class="bg-slate-50 text-slate-500 uppercase">
                <tr>
                    <th class="px-2 py-2 text-left">Date</th><th class="px-2 py-2 text-left">Voucher</th><th class="px-2 py-2 text-left">Particulars</th>
                    <th class="px-2 py-2 text-right">Fine</th><th class="px-2 py-2 text-right">Rate</th>
                    <th class="px-2 py-2 text-right">₹ Effect</th><th class="px-2 py-2 text-right">₹ Balance</th>
                    <th class="px-2 py-2 text-right">Gold Bal</th><th class="px-2 py-2 text-right">Silver Bal</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <tr class="bg-slate-50/60 font-medium">
                    <td class="px-2 py-2" colspan="6">Opening balance</td>
                    @include('bullion.partials.cash', ['v' => $openingRow['cash'], 'bold' => true])
                    @include('bullion.partials.metal', ['v' => $openingRow['gold']])
                    @include('bullion.partials.metal', ['v' => $openingRow['silver']])
                </tr>
                @foreach($entries as $e)
                    <tr>
                        <td class="px-2 py-2 whitespace-nowrap">{{ $e->entry_date->format('d M Y') }}</td>
                        <td class="px-2 py-2 whitespace-nowrap">{{ $e->voucher_no }}
                            {{-- one Edit link per exchange voucher, on its first impure-bar line --}}
                            @if(($privateBooks ?? false) && $e->type === 'exchange_in' && ($loop->first || $entries->values()[$loop->index - 1]->voucher_no !== $e->voucher_no))
                                <a href="{{ route('nongst.bullion.exchange.edit', $e->voucher_no) }}" class="ml-1 text-indigo-600 hover:underline text-[11px]">✏️ Edit</a>
                            @endif
                        </td>
                        <td class="px-2 py-2 text-slate-600">{{ $e->typeLabel() }}{{ $e->payment_method ? ' · ' . strtoupper($e->payment_method) : '' }}{{ $e->notes ? ' · ' . $e->notes : '' }}</td>
                        <td class="px-2 py-2 text-right whitespace-nowrap">{{ $e->fine_weight > 0 ? \App\Support\Inr::format($e->fine_weight, 3) . 'g ' . $e->metal : '' }}</td>
                        <td class="px-2 py-2 text-right">{{ $e->rate > 0 ? '₹' . \App\Support\Inr::format($e->rate, 2) : '' }}</td>
                        @include('bullion.partials.cash', ['v' => $e->cash_delta])
                        @include('bullion.partials.cash', ['v' => $e->run_cash, 'bold' => true])
                        @include('bullion.partials.metal', ['v' => $e->run_gold])
                        @include('bullion.partials.metal', ['v' => $e->run_silver])
                    </tr>
                @endforeach
                <tr class="bg-amber-50/60 font-semibold">
                    <td class="px-2 py-2" colspan="6">Closing balance</td>
                    @include('bullion.partials.cash', ['v' => $closing['cash'], 'bold' => true])
                    @include('bullion.partials.metal', ['v' => $closing['gold'], 'bold' => true])
                    @include('bullion.partials.metal', ['v' => $closing['silver'], 'bold' => true])
                </tr>
            </tbody>
        </table>
    </div>
</div>

@if($privateBooks ?? false)
    <details id="delete-party" class="mt-6 bg-white border-2 border-rose-200 rounded-xl p-4 text-sm" @if($errors->has('confirm') || $errors->has('password') || request('delete')) open @endif>
        <summary class="cursor-pointer font-bold text-rose-700">🗑 Delete {{ $customer->name }}'s bullion entries &amp; balances</summary>
        <form action="{{ route('nongst.bullion.party.destroy', $customer->id) }}" method="POST" class="mt-3 space-y-3"
              onsubmit="return confirm('Delete ALL bullion entries of {{ addslashes($customer->name) }}? Their money, gold and silver balances become zero.')">
            @csrf
            @method('DELETE')
            <p class="text-xs text-slate-600">Every bullion entry of this party (all dates) is deleted, so their money, gold and silver balances become zero.
                A backup file is saved first (Backup &amp; Delete page) and can be restored from there.</p>
            <label class="flex items-center gap-2 text-xs"><input type="checkbox" name="remove_party" value="1"> Also remove the party from the party list (only if they have no bills, orders or other records)</label>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                <label class="block"><span class="text-xs font-semibold text-slate-600">Type DELETE</span>
                    <input name="confirm" autocomplete="off" class="mt-1 w-full border border-slate-300 rounded-lg px-3 py-2"></label>
                <label class="block"><span class="text-xs font-semibold text-slate-600">Private Books password</span>
                    <input type="password" name="password" autocomplete="current-password" class="mt-1 w-full border border-slate-300 rounded-lg px-3 py-2"></label>
                <div class="flex items-end"><button class="w-full bg-rose-600 hover:bg-rose-700 text-white font-bold rounded-lg px-3 py-2">Delete party bullion</button></div>
            </div>
            @if($errors->has('confirm') || $errors->has('password'))
                <div class="text-xs font-semibold text-rose-700">{{ $errors->first('confirm') ?: $errors->first('password') }}</div>
            @endif
        </form>
    </details>
@endif
@endsection
