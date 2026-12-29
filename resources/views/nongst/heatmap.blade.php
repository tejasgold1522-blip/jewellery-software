@extends('nongst.layout')

@section('header', 'Sales Heatmap — ' . $month->format('F Y'))

@php
    use App\Http\Controllers\SalesHeatmapController as Heat;
    $inr = fn ($v) => '₹' . \App\Support\Inr::format($v, 0);
    // Short amount for the small calendar boxes: ₹1.25 L, ₹2.10 Cr
    $short = fn ($v) => $v >= 9999500 ? '₹' . number_format($v / 1e7, 2) . ' Cr' : ($v >= 99999.5 ? '₹' . number_format($v / 1e5, 2) . ' L' : $inr($v));
    $url = fn (array $q = []) => route('nongst.heatmap', array_filter($q + ['month' => $month->format('Y-m'), 'view' => $view]));
    // One hue, light to dark, with a text colour that stays readable on it
    $shade = [0 => 'background:#f1f5f9;color:#64748b', 1 => 'background:#cce3fd;color:#0f172a', 2 => 'background:#9dc8f7;color:#0f172a',
        3 => 'background:#6aabf1;color:#0f172a', 4 => 'background:#2370cd;color:#fff', 5 => 'background:#0e3d7e;color:#fff'];
    $today = now()->toDateString();
    $isNow = $month->isSameMonth(now());
@endphp

@section('content')
<div class="space-y-4">
    <div class="flex flex-wrap items-center gap-2 text-sm">
        <a href="{{ $url(['month' => $month->copy()->subMonth()->format('Y-m')]) }}" class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50" aria-label="Previous month">←</a>
        <form method="GET">
            <input type="hidden" name="view" value="{{ $view }}">
            <input type="month" name="month" value="{{ $month->format('Y-m') }}" onchange="if (this.value) this.form.submit()" aria-label="Month" class="border border-slate-300 rounded-lg px-2 py-1.5 bg-white font-semibold">
        </form>
        <a href="{{ $url(['month' => $month->copy()->addMonth()->format('Y-m')]) }}" class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50" aria-label="Next month">→</a>
        @unless($isNow)<a href="{{ $url(['month' => now()->format('Y-m')]) }}" class="text-indigo-700 hover:underline text-xs">This month</a>@endunless
        <div class="flex flex-wrap gap-1 md:ml-4">
            @foreach(Heat::VIEWS as $key => $label)
                <a href="{{ $url(['view' => $key, 'day' => $day]) }}" @if($view === $key) aria-current="true" @endif
                   class="px-3 py-1.5 rounded-lg border {{ $view === $key ? 'bg-indigo-700 border-indigo-700 text-white font-semibold' : 'bg-white border-slate-300 text-slate-700 hover:bg-slate-50' }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        @foreach([
            ['Total sales', $inr($sum['total']), ($sum['bills_n'] + $sum['orders_n']) . ' bills'],
            ['Shop bills', $inr($sum['bills']), $sum['bills_n'] . ' bills'],
            ['Custom orders delivered', $inr($sum['orders']), $sum['orders_n'] . ' orders'],
            ['New orders booked', $inr($sum['booked']), $sum['booked_n'] . ' orders · estimate, not in total sales'],
            ['Best day · ' . Heat::VIEWS[$view], $best ? $inr($days[$best][$view]) : '—', $best ? \Illuminate\Support\Carbon::parse($best)->format('D, d M') . ' · average ' . $inr($average) . ' over ' . $activeDays . ' ' . \Illuminate\Support\Str::plural('day', $activeDays) : 'No entries this month'],
        ] as [$label, $value, $note])
            <div class="bg-white border border-slate-200 rounded-xl px-4 py-3">
                <div class="text-xs text-slate-500">{{ $label }}</div>
                <div class="text-lg font-bold text-slate-900">{{ $value }}</div>
                <div class="text-[11px] text-slate-500">{{ $note }}</div>
            </div>
        @endforeach
    </div>

    <div class="bg-white border border-slate-200 rounded-xl p-3 md:p-4">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <h2 class="font-bold text-slate-800">{{ Heat::VIEWS[$view] }} by day <span class="font-normal text-xs text-slate-500">· click a day to see its bills</span></h2>
            @if($steps)
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-slate-600">
                    @foreach($steps as $limit)
                        <span class="inline-flex items-center gap-1"><span class="w-3.5 h-3.5 rounded" style="{{ $shade[$level($limit)] }}"></span>up to {{ $short($limit) }}</span>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="grid gap-0.5 md:gap-1" style="grid-template-columns: repeat(8, minmax(0, 1fr))">
            @foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun', 'Week'] as $h)
                <div class="text-center text-[11px] font-semibold text-slate-500 pb-1">{{ $h }}</div>
            @endforeach
            @foreach($weeks as $week)
                @if($loop->first) @for($i = count($week); $i < 7; $i++)<div></div>@endfor @endif
                @foreach($week as $date)
                    @php
                        $d = $days[$date];
                        $c = \Illuminate\Support\Carbon::parse($date);
                        $future = $date > $today && !$d['total'] && !$d['booked'];
                        // Keep the pop-up inside the page at the left and right edges
                        $side = $c->dayOfWeekIso <= 2 ? 'left-0' : ($c->dayOfWeekIso >= 6 ? 'right-0' : 'left-1/2 -translate-x-1/2');
                    @endphp
                    @if($future)
                        <div class="rounded border border-dashed border-slate-200 min-h-16 md:min-h-20 p-1 md:p-2 text-xs text-slate-400">{{ $c->day }}</div>
                    @else
                        <a href="{{ $url(['day' => $date]) }}#day" data-day="{{ $date }}" data-level="{{ $level($d[$view]) }}"
                           class="group relative rounded min-h-16 md:min-h-20 p-1 md:p-2 flex flex-col justify-between hover:z-20 focus:z-20 hover:ring-2 focus:ring-2 ring-slate-900 focus:outline-none {{ $day === $date ? 'ring-2' : '' }}"
                           style="{{ $shade[$level($d[$view])] }}">
                            <span class="flex justify-between text-xs"><span class="font-semibold {{ $date === $today ? 'underline underline-offset-2' : '' }}">{{ $c->day }}</span>@if($date === $today)<span class="hidden md:inline text-[10px]">Today</span>@endif</span>
                            <span class="text-[10px] md:text-sm font-bold text-right leading-tight">{{ $d[$view] > 0 ? $short($d[$view]) : '–' }}</span>
                            <span role="tooltip" class="hidden group-hover:block group-focus:block absolute bottom-full {{ $side }} mb-1.5 w-56 rounded-lg bg-slate-900 text-white text-xs p-3 shadow-xl pointer-events-none">
                                <span class="block text-slate-300 mb-1">{{ $c->format('l, d M Y') }}</span>
                                <span class="block text-base font-bold">{{ $inr($d['total']) }} <span class="text-xs font-normal text-slate-300">total sales</span></span>
                                <span class="flex justify-between mt-1"><span class="text-slate-300">Shop bills ({{ $d['bills_n'] }})</span><b>{{ $inr($d['bills']) }}</b></span>
                                <span class="flex justify-between"><span class="text-slate-300">Orders delivered ({{ $d['orders_n'] }})</span><b>{{ $inr($d['orders']) }}</b></span>
                                <span class="flex justify-between border-t border-slate-700 mt-1 pt-1"><span class="text-slate-300">Orders booked ({{ $d['booked_n'] }})</span><b>{{ $inr($d['booked']) }}</b></span>
                            </span>
                        </a>
                    @endif
                @endforeach
                @if($loop->last) @for($i = count($week); $i < 7 && !$loop->first; $i++)<div></div>@endfor @endif
                <div class="flex items-end justify-end p-1 md:p-2 text-[10px] md:text-sm font-semibold text-slate-700 text-right">{{ $short($week->sum(fn ($x) => $days[$x][$view])) }}</div>
            @endforeach
        </div>
    </div>

    @if($day)
        <div id="day" class="bg-white border border-slate-200 rounded-xl p-4 space-y-4 scroll-mt-4">
            <div class="flex justify-between items-center gap-2">
                <h2 class="font-bold text-slate-800">{{ \Illuminate\Support\Carbon::parse($day)->format('l, d M Y') }} — {{ $inr($days[$day]['total']) }}</h2>
                <a href="{{ $url() }}" class="text-xs text-indigo-700 hover:underline">Close</a>
            </div>
            <div class="text-xs text-slate-500">Full sale value, including advance and old metal already adjusted in the bill.</div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 text-slate-500 uppercase"><tr><th class="px-2 py-2 text-left">Bill</th><th class="px-2 text-left">Customer</th><th class="px-2 text-left">Type</th><th class="px-2 text-left">Book</th><th class="px-2 text-right">Amount</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($dayBills as $inv)
                            <tr>
                                <td class="px-2 py-2"><a href="{{ route('nongst.invoice', $inv->id) }}" class="text-indigo-700 hover:underline font-medium">{{ $inv->invoice_no }}</a></td>
                                <td class="px-2">{{ $inv->billedToName('Walk-in') }}</td>
                                <td class="px-2">@if($o = $orderOf->get($inv->id))<a href="{{ route('nongst.orders.show', $o->id) }}" class="text-indigo-700 hover:underline">Custom order {{ $o->order_no }}</a>@else Shop bill @endif</td>
                                <td class="px-2">{{ $inv->is_gst ? 'GST' : 'Non-GST' }}</td>
                                <td class="px-2 text-right font-semibold">{{ $inr($inv->saleValue()) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-2 py-4 text-slate-500">No bills on this day.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($dayBooked->isNotEmpty())
                <div class="overflow-x-auto">
                    <h3 class="font-semibold text-slate-700 text-sm mb-1">New custom orders booked</h3>
                    <table class="w-full text-xs">
                        <thead class="bg-slate-50 text-slate-500 uppercase"><tr><th class="px-2 py-2 text-left">Order</th><th class="px-2 text-left">Customer</th><th class="px-2 text-left">Item</th><th class="px-2 text-left">Status</th><th class="px-2 text-right">Estimate</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($dayBooked as $o)
                                <tr>
                                    <td class="px-2 py-2"><a href="{{ route('nongst.orders.show', $o->id) }}" class="text-indigo-700 hover:underline font-medium">{{ $o->order_no }}</a></td>
                                    <td class="px-2">{{ $o->customer->name ?? '-' }}</td><td class="px-2">{{ $o->title }}</td>
                                    <td class="px-2">{{ \App\Models\CustomOrder::STATUSES[$o->status] ?? $o->status }}</td><td class="px-2 text-right font-semibold">{{ $inr($o->estimated_amount) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif

    <details class="bg-white border border-slate-200 rounded-xl p-4">
        <summary class="cursor-pointer font-semibold text-sm text-slate-700">Show as a table</summary>
        <div class="overflow-x-auto mt-3">
            <table class="w-full text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase"><tr><th class="px-2 py-2 text-left">Date</th><th class="px-2 text-right">Shop bills</th><th class="px-2 text-right">Orders delivered</th><th class="px-2 text-right">Total sales</th><th class="px-2 text-right">New orders booked</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($days->filter(fn ($d) => $d['total'] > 0 || $d['booked_n'] > 0) as $date => $d)
                        <tr><td class="px-2 py-1.5">{{ \Illuminate\Support\Carbon::parse($date)->format('D, d M') }}</td><td class="px-2 text-right">{{ $inr($d['bills']) }} ({{ $d['bills_n'] }})</td><td class="px-2 text-right">{{ $inr($d['orders']) }} ({{ $d['orders_n'] }})</td>
                            <td class="px-2 text-right font-semibold">{{ $inr($d['total']) }}</td><td class="px-2 text-right">{{ $inr($d['booked']) }} ({{ $d['booked_n'] }})</td></tr>
                    @endforeach
                </tbody>
                <tfoot class="font-bold border-t-2 border-slate-300"><tr><td class="px-2 py-2">Month</td><td class="px-2 text-right">{{ $inr($sum['bills']) }} ({{ $sum['bills_n'] }})</td><td class="px-2 text-right">{{ $inr($sum['orders']) }} ({{ $sum['orders_n'] }})</td><td class="px-2 text-right">{{ $inr($sum['total']) }}</td><td class="px-2 text-right">{{ $inr($sum['booked']) }} ({{ $sum['booked_n'] }})</td></tr></tfoot>
            </table>
        </div>
    </details>
</div>
@endsection
