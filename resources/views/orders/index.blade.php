@extends($ordersLayout ?? 'layouts.app')

@section('header', 'Custom Design Orders')
@section('title', 'Custom Orders')

@php($inr = fn ($v, $d = 0) => \App\Support\Inr::format((float) $v, $d))

@section('content')
<div class="space-y-4">
    @if($privateBooks)
        <div class="text-xs text-slate-500">Showing GST and non-GST orders together.</div>
    @endif

    <div class="flex flex-wrap items-center gap-3">
        <a href="{{ route($rp . 'create') }}" class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-extrabold px-5 py-2.5 rounded-xl shadow">+ New order</a>
        <a href="{{ route($rp . 'create', ['existing' => 1]) }}" class="bg-sky-50 border border-sky-300 hover:bg-sky-100 text-sky-900 font-bold px-4 py-2.5 rounded-xl">📒 Add existing order</a>
        <a href="{{ route($rp . 'karigars') }}" class="bg-white border border-slate-300 hover:bg-slate-50 font-semibold px-4 py-2.5 rounded-xl">🔨 Karigar balances</a>
        <form method="GET" class="flex flex-1 flex-wrap gap-2">
            <input type="text" name="q" value="{{ $q }}" autofocus autocomplete="off" placeholder="Order no. / old bill no. / mobile / name / item"
                   class="flex-1 min-w-[220px] bg-white border border-slate-300 rounded-lg px-3 py-2 text-sm">
            <select name="status" onchange="this.form.submit()" class="bg-white border border-slate-300 rounded-lg px-3 py-2 text-sm">
                <option value="open" @selected($status === 'open')>Open orders</option>
                @foreach(\App\Models\CustomOrder::STATUSES as $key => $label)
                    <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                @endforeach
                <option value="all" @selected($status === 'all')>All</option>
            </select>
            <button class="bg-slate-800 text-white px-4 py-2 rounded-lg text-sm font-semibold">Search</button>
        </form>
    </div>

    @if($totals['count'])
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3" id="order-totals">
            @foreach([
                ['Pending orders', (string) $totals['count'], 'bg-white border-slate-200 text-slate-900'],
                ['Total order value', '₹' . $inr($totals['estimate']), 'bg-amber-50 border-amber-200 text-amber-900'],
                ['Total advance paid', '₹' . $inr($totals['advance']), 'bg-emerald-50 border-emerald-200 text-emerald-800'],
                ['Pending to be paid', '₹' . $inr($totals['pending']), 'bg-rose-50 border-rose-200 text-rose-800'],
            ] as [$label, $value, $colour])
                <div class="rounded-xl border p-4 {{ $colour }}">
                    <div class="text-[11px] uppercase font-semibold opacity-80">{{ $label }}</div>
                    <div class="text-2xl font-extrabold">{{ $value }}</div>
                </div>
            @endforeach
        </div>
    @endif

    <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="text-left px-3 py-2">Order</th>
                    <th class="text-left px-3 py-2">Customer</th>
                    <th class="text-left px-3 py-2">Item</th>
                    <th class="text-right px-3 py-2">Estimate</th>
                    <th class="text-right px-3 py-2">Advance</th>
                    <th class="text-right px-3 py-2">Pending</th>
                    <th class="text-left px-3 py-2">Delivery</th>
                    <th class="text-left px-3 py-2">Status</th>
                    <th class="text-left px-3 py-2">Karigar</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($orders as $o)
                    <tr class="hover:bg-amber-50/50 cursor-pointer" onclick="location.href='{{ route($rp . 'show', $o->id) }}'">
                        <td class="px-3 py-2 font-mono font-bold text-slate-800">
                            {{ $o->order_no }}
                            @if($o->old_bill_no)<div class="text-[11px] font-sans font-semibold text-sky-700">Old bill {{ $o->old_bill_no }}</div>@endif
                            @if($o->is_gst === false)<span class="ml-1 text-[10px] bg-rose-100 text-rose-700 px-1.5 py-0.5 rounded font-sans">NON-GST</span>@endif
                            @if($o->is_gst === true)<span class="ml-1 text-[10px] bg-emerald-100 text-emerald-700 px-1.5 py-0.5 rounded font-sans">GST</span>@endif
                        </td>
                        <td class="px-3 py-2">{{ $o->customer->name ?? '' }}<div class="text-xs text-slate-500">{{ $o->customer->phone ?? '' }}</div></td>
                        <td class="px-3 py-2">
                            <span class="text-[10px] font-bold px-1.5 py-0.5 rounded {{ $o->metal_type === 'Silver' ? 'bg-slate-200 text-slate-700' : 'bg-amber-100 text-amber-800' }}">{{ $o->metal_type }} {{ $o->purity }}</span>
                            {{ $o->title }}
                        </td>
                        <td class="px-3 py-2 text-right">₹{{ $inr($o->estimated_amount) }}</td>
                        <td class="px-3 py-2 text-right text-emerald-700 font-semibold">₹{{ $inr($o->advanceTotal()) }}</td>
                        <td class="px-3 py-2 text-right text-rose-700 font-semibold">{{ $o->isOpen() ? '₹' . $inr($o->pendingAmount()) : '—' }}</td>
                        <td class="px-3 py-2 text-xs {{ $o->isOpen() && $o->expected_delivery?->isPast() ? 'text-rose-600 font-bold' : '' }}">{{ $o->expected_delivery?->format('d-m-Y') ?? '—' }}</td>
                        <td class="px-3 py-2 text-xs font-semibold">{{ $o->statusLabel() }}</td>
                        <td class="px-3 py-2 text-xs">{{ $o->karigar->name ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="px-3 py-8 text-center text-slate-500">No orders found. Click “+ New order” to book one.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $orders->links() }}
</div>
@endsection
