@extends('layouts.app')

@section('header', 'Daily Wages & Attendance')

@section('content')
@php
    $inr = fn ($v) => \App\Support\Inr::format((float) $v, fmod((float) $v, 1) ? 2 : 0);
    $rows = [];
    foreach ($workers as $w) {
        $days = $w->days->keyBy(fn ($d) => $d->date->toDateString());
        $old = old("rows.{$w->id}");
        $marks = $paid = [];
        foreach ($week as $d) {
            $paid[$d] = (bool) ($days[$d]->wage_voucher_id ?? false);
            $marks[$d] = $paid[$d] ? $days[$d]->mark : ($old['marks'][$d] ?? ($days[$d]->mark ?? ''));
        }
        $open = $days->first(fn ($d) => !$d->wage_voucher_id) ?? $days->first();
        $rows[$w->id] = ['marks' => $marks, 'paid' => $paid, 'rate' => $old['rate'] ?? (float) ($open->rate ?? $w->daily_rate),
            'extra' => $old['extra'] ?? '', 'deduction' => $old['deduction'] ?? '', 'note' => $old['note'] ?? '', 'more' => !empty($old['extra']) || !empty($old['deduction']) || !empty($old['note'])];
    }
    $fmt = fn ($d, $f) => \Illuminate\Support\Carbon::parse($d)->format($f);
@endphp
<div class="space-y-5 text-sm">
    <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('wages.index', ['week' => $prev]) }}" class="border border-slate-300 rounded-lg px-3 py-2 font-semibold hover:bg-slate-50">← Earlier week</a>
            <span class="font-bold text-slate-900 px-2">{{ $fmt($week[0], 'd M') }} to {{ $fmt($week[6], 'd M Y') }}</span>
            @if($next <= $today)<a href="{{ route('wages.index', ['week' => $next]) }}" class="border border-slate-300 rounded-lg px-3 py-2 font-semibold hover:bg-slate-50">Next week →</a>@endif
            <form method="GET" action="{{ route('wages.index') }}"><input type="date" name="week" max="{{ $today }}" value="{{ $week[0] }}" onchange="this.value && this.form.submit()" aria-label="Go to the week of a date" class="border border-slate-300 rounded-lg px-2 py-1.5"></form>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('wages.calendar', ['month' => substr($week[0], 0, 7)]) }}" class="bg-slate-800 text-white font-semibold px-4 py-2 rounded-lg">☑️ Calendar</a>
            <a href="{{ route('wages.register', ['week' => $week[0]]) }}" class="bg-slate-800 text-white font-semibold px-4 py-2 rounded-lg">🖨️ Print week sheet (A5)</a>
            <a href="{{ route('wages.vouchers') }}" class="bg-slate-800 text-white font-semibold px-4 py-2 rounded-lg">🧾 All vouchers</a>
        </div>
    </div>

    @if($workers->isNotEmpty())
    <form method="POST" action="{{ route('wages.save') }}" class="bg-white rounded-xl border border-slate-200 p-4"
          x-data="wageSheet({{ \Illuminate\Support\Js::from($rows) }}, {{ \Illuminate\Support\Js::from($today) }})" onkeydown="if (event.key === 'Enter' && event.target.tagName === 'INPUT') event.preventDefault()">
        @csrf
        <input type="hidden" name="week" value="{{ $week[0] }}">
        <p class="text-slate-600 mb-3">Click a day to change it: <b class="text-emerald-700">P</b> present, <b class="text-amber-700">H</b> half day, <b class="text-rose-700">A</b> absent, or blank.
            <button type="button" @click="allPresent({{ \Illuminate\Support\Js::from($today) }})" x-show="canMarkToday" class="ml-2 text-indigo-700 font-semibold hover:underline">Mark everyone present today</button></p>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[900px]">
                <thead class="text-xs text-slate-600 border-b border-slate-300">
                    <tr>
                        <th class="text-left py-2 pr-2">Employee</th>
                        @foreach($week as $d)
                            <th class="px-1 py-2 text-center w-12 {{ $d === $today ? 'text-indigo-700' : '' }}">{{ $fmt($d, 'D') }}<div class="font-normal">{{ $fmt($d, 'd') }}</div></th>
                        @endforeach
                        <th class="px-2 py-2 text-right">Days</th><th class="px-2 py-2 text-right">Rate / day ₹</th><th class="px-2 py-2 text-right">To pay</th><th class="px-2 py-2 text-left">Payment</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($workers as $w)
                        @php
                            $ids = $w->days->pluck('wage_voucher_id')->filter()->unique();
                        @endphp
                        <tr x-data="{ id: {{ $w->id }} }" class="align-top">
                            <td class="py-2.5 pr-2"><a href="{{ route('wages.calendar', ['worker' => $w->id, 'month' => substr($week[0], 0, 7)]) }}" title="Open calendar" class="font-semibold text-slate-900 hover:underline">{{ $w->name }}</a><div class="text-xs text-slate-500">{{ $w->work }}</div>
                                @isset($older[$w->id])<a href="{{ route('wages.index', ['week' => $older[$w->id]['week']]) }}" class="text-xs text-rose-700 font-semibold hover:underline">₹{{ $inr($older[$w->id]['amount']) }} unpaid from earlier</a>@endisset</td>
                            @foreach($week as $d)
                                <td class="px-1 py-2.5 text-center">
                                    <button type="button" @click="turn(id, '{{ $d }}')" :disabled="locked(id, '{{ $d }}')" :class="look(id, '{{ $d }}')" class="w-10 h-10 rounded-lg border font-bold" x-text="rows[id].marks['{{ $d }}'] || '–'" aria-label="{{ $w->name }}, {{ $fmt($d, 'D d M') }}"></button>
                                    <input type="hidden" name="rows[{{ $w->id }}][marks][{{ $d }}]" :value="rows[id].marks['{{ $d }}']" :disabled="locked(id, '{{ $d }}')">
                                </td>
                            @endforeach
                            <td class="px-2 py-2.5 text-right font-semibold" x-text="total(id)"></td>
                            <td class="px-2 py-2.5 text-right"><input type="number" step="any" min="1" required name="rows[{{ $w->id }}][rate]" x-model="rows[id].rate" aria-label="Rate per day for {{ $w->name }}" class="w-24 border border-slate-300 rounded-lg px-2 py-2 text-right"></td>
                            <td class="px-2 py-2.5 text-right font-bold text-slate-900 whitespace-nowrap">₹<span x-text="money(due(id))"></span>
                                <div><button type="button" x-show="unpaid(id) > 0 && !rows[id].more" @click="rows[id].more = true" class="text-xs font-normal text-indigo-700 hover:underline">Add / less</button></div></td>
                            <td class="px-2 py-2.5">
                                @foreach($ids as $vid)
                                    @if($v = $vouchers[$vid] ?? null)
                                        <div class="text-xs whitespace-nowrap"><span class="text-emerald-700 font-semibold">✓ Paid ₹{{ $inr($v->amount) }}</span> {{ $v->paid_on->format('d-m-Y') }}<br><a href="{{ route('wages.print', ['ids' => $v->id]) }}" class="text-indigo-700 hover:underline">{{ $v->voucher_no }}</a></div>
                                    @endif
                                @endforeach
                                <button name="pay" value="{{ $w->id }}" x-show="unpaid(id) > 0" class="bg-emerald-600 hover:bg-emerald-700 text-white font-semibold px-3 py-2 rounded-lg whitespace-nowrap">Pay &amp; voucher</button>
                            </td>
                        </tr>
                        <tr x-data="{ id: {{ $w->id }} }" x-show="rows[id].more" x-cloak>
                            <td colspan="12" class="pb-3">
                                <div class="flex flex-wrap justify-end items-end gap-3 bg-slate-50 rounded-lg p-3">
                                    <label class="text-xs text-slate-600">Extra (overtime, bonus) ₹<input type="number" step="any" min="0" name="rows[{{ $w->id }}][extra]" x-model="rows[id].extra" class="block w-36 border border-slate-300 rounded-lg px-2 py-2 text-sm"></label>
                                    <label class="text-xs text-slate-600">Less (advance taken) ₹<input type="number" step="any" min="0" name="rows[{{ $w->id }}][deduction]" x-model="rows[id].deduction" class="block w-36 border border-slate-300 rounded-lg px-2 py-2 text-sm"></label>
                                    <label class="text-xs text-slate-600 flex-1 min-w-[200px]">Note on voucher<input maxlength="255" name="rows[{{ $w->id }}][note]" x-model="rows[id].note" class="block w-full border border-slate-300 rounded-lg px-2 py-2 text-sm"></label>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="flex flex-wrap items-end justify-between gap-3 border-t border-slate-200 pt-4 mt-2">
            <button class="bg-slate-900 text-white font-bold px-5 py-2.5 rounded-lg">Save attendance</button>
            <div class="flex flex-wrap items-end gap-3">
                <label class="text-xs text-slate-600">Payment date<input type="date" name="paid_on" max="{{ $today }}" value="{{ old('paid_on', $today) }}" class="block border border-slate-300 rounded-lg px-2 py-2 text-sm"></label>
                <label class="text-xs text-slate-600">Paid by<select name="method" class="block border border-slate-300 rounded-lg px-2 py-2 text-sm">@foreach(\App\Models\WageVoucher::METHODS as $k => $t)<option value="{{ $k }}" @selected(old('method') === $k)>{{ $t }}</option>@endforeach</select></label>
                <button name="pay" value="all" x-show="all() > 0" class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold px-5 py-2.5 rounded-lg">Pay everyone ₹<span x-text="money(all())"></span></button>
            </div>
        </div>
    </form>
    @else
        <div class="bg-white rounded-xl border border-slate-200 p-8 text-center text-slate-600">Add your first employee below to start marking attendance.</div>
    @endif

    <div class="bg-white rounded-xl border border-slate-200 p-5">
        <h2 class="font-bold text-slate-800 mb-3">Employees</h2>
        <form method="POST" action="{{ route('wages.workers.store') }}" class="grid sm:grid-cols-5 gap-2 items-end">
            @csrf
            <label class="text-xs text-slate-600">Name<input name="name" required maxlength="100" class="block w-full border border-slate-300 rounded-lg px-3 py-2 text-sm"></label>
            <label class="text-xs text-slate-600">Mobile (optional)<input name="phone" inputmode="numeric" maxlength="10" class="block w-full border border-slate-300 rounded-lg px-3 py-2 text-sm"></label>
            <label class="text-xs text-slate-600">Work (optional)<input name="work" maxlength="100" class="block w-full border border-slate-300 rounded-lg px-3 py-2 text-sm"></label>
            <label class="text-xs text-slate-600">Wage per day ₹<input type="number" name="daily_rate" step="any" min="1" required class="block w-full border border-slate-300 rounded-lg px-3 py-2 text-sm"></label>
            <button class="bg-amber-600 hover:bg-amber-700 text-white font-bold py-2 rounded-lg">Add employee</button>
        </form>
        <div class="divide-y divide-slate-100 mt-4">
            @foreach($workers->where('is_active', true)->concat($left) as $w)
                <details class="py-2">
                    <summary class="cursor-pointer"><b>{{ $w->name }}</b> · ₹{{ $inr($w->daily_rate) }} / day{{ $w->phone ? ' · ' . $w->phone : '' }}{{ $w->work ? ' · ' . $w->work : '' }}{!! $w->is_active ? '' : ' · <span class="text-rose-700">left</span>' !!} <span class="text-indigo-700 text-xs">Edit</span></summary>
                    <form method="POST" action="{{ route('wages.workers.update', $w->id) }}" class="grid sm:grid-cols-6 gap-2 items-end mt-2">
                        @csrf
                        @method('PUT')
                        <label class="text-xs text-slate-600">Name<input name="name" required maxlength="100" value="{{ $w->name }}" class="block w-full border border-slate-300 rounded-lg px-3 py-2 text-sm"></label>
                        <label class="text-xs text-slate-600">Mobile<input name="phone" maxlength="10" value="{{ $w->phone }}" class="block w-full border border-slate-300 rounded-lg px-3 py-2 text-sm"></label>
                        <label class="text-xs text-slate-600">Work<input name="work" maxlength="100" value="{{ $w->work }}" class="block w-full border border-slate-300 rounded-lg px-3 py-2 text-sm"></label>
                        <label class="text-xs text-slate-600">Wage per day ₹<input type="number" name="daily_rate" step="any" min="1" required value="{{ (float) $w->daily_rate }}" class="block w-full border border-slate-300 rounded-lg px-3 py-2 text-sm"></label>
                        <label class="flex items-center gap-2 py-2"><input type="checkbox" name="is_active" value="1" @checked($w->is_active)> Working now</label>
                        <button class="bg-slate-900 text-white font-semibold py-2 rounded-lg">Save</button>
                    </form>
                </details>
            @endforeach
        </div>
    </div>
</div>
<script>
    function wageSheet(rows, today) {
        const value = { P: 1, H: 0.5, A: 0 }, next = { '': 'P', P: 'H', H: 'A', A: '' };
        const look = { P: 'bg-emerald-50 border-emerald-300 text-emerald-800', H: 'bg-amber-50 border-amber-300 text-amber-800', A: 'bg-rose-50 border-rose-300 text-rose-800', '': 'bg-white border-slate-300 text-slate-400' };
        return {
            rows,
            canMarkToday: Object.values(rows).some(r => today in r.marks && !r.paid[today]),
            locked(id, d) { return d > today || this.rows[id].paid[d]; },
            turn(id, d) { const m = this.rows[id].marks; m[d] = next[m[d] || '']; },
            look(id, d) { return look[this.rows[id].marks[d] || ''] + (d > today ? ' opacity-30' : this.rows[id].paid[d] ? ' opacity-70 cursor-not-allowed' : ''); },
            allPresent(d) { Object.values(this.rows).forEach(r => { if (!r.paid[d]) r.marks[d] = 'P'; }); },
            total(id) { return Object.values(this.rows[id].marks).reduce((s, m) => s + (value[m] || 0), 0); },
            unpaid(id) { const r = this.rows[id]; return Object.entries(r.marks).reduce((s, [d, m]) => s + (r.paid[d] ? 0 : value[m] || 0), 0); },
            due(id) { const r = this.rows[id], n = this.unpaid(id); return n > 0 ? n * (+r.rate || 0) + (+r.extra || 0) - (+r.deduction || 0) : 0; },
            all() { return Object.keys(this.rows).reduce((s, id) => s + this.due(id), 0); },
            money(v) { return v.toLocaleString('en-IN', { maximumFractionDigits: 2 }); },
        };
    }
</script>
@endsection
