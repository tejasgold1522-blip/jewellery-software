@extends('layouts.app')

@section('header', 'Attendance Calendar')

@section('content')
@php
    $start = ['days' => [], 'rate' => (float) $worker->daily_rate];
    for ($d = $first->copy(); $d->month === $first->month; $d->addDay()) {
        $k = $d->toDateString();
        $x = $days[$k] ?? null;
        $start['days'][$k] = ['tick' => in_array($x?->mark, ['P', 'H']), 'half' => $x?->mark === 'H', 'absent' => $x?->mark === 'A', 'paid' => (bool) $x?->wage_voucher_id,
            'sunday' => $d->isSunday(), 'rate' => (float) ($x->rate ?? $worker->daily_rate), 'lock' => $k > $today || $x?->wage_voucher_id];
    }
@endphp
<div class="space-y-5 text-sm">
    <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap items-end justify-between gap-3">
        <form method="GET" action="{{ route('wages.calendar') }}" class="flex flex-wrap items-end gap-2">
            <label class="text-xs text-slate-600">Employee<select name="worker" onchange="this.form.submit()" class="block border border-slate-300 rounded-lg px-3 py-2 text-base font-bold">@foreach($workers as $w)<option value="{{ $w->id }}" @selected($w->id === $worker->id)>{{ $w->name }}</option>@endforeach</select></label>
            <label class="text-xs text-slate-600">Month<input type="month" name="month" value="{{ $month }}" max="{{ substr($today, 0, 7) }}" onchange="this.value && this.form.submit()" class="block border border-slate-300 rounded-lg px-3 py-2 text-sm"></label>
            <a href="{{ route('wages.calendar', ['worker' => $worker->id, 'month' => $prev]) }}" class="border border-slate-300 rounded-lg px-3 py-2 font-semibold hover:bg-slate-50">← Earlier month</a>
            @if($next <= substr($today, 0, 7))<a href="{{ route('wages.calendar', ['worker' => $worker->id, 'month' => $next]) }}" class="border border-slate-300 rounded-lg px-3 py-2 font-semibold hover:bg-slate-50">Next month →</a>@endif
        </form>
        <a href="{{ route('wages.index', ['week' => min($today, $first->copy()->endOfMonth()->toDateString())]) }}" class="bg-slate-800 text-white font-semibold px-4 py-2 rounded-lg">Week page &amp; payment</a>
    </div>

    <form method="POST" action="{{ route('wages.calendar.save', $worker->id) }}" x-data="wageCalendar({{ \Illuminate\Support\Js::from($start) }}, {{ \Illuminate\Support\Js::from($today) }})" @submit="dirty = false" @change="dirty = true"
          @beforeunload.window="if (dirty) { $event.preventDefault(); $event.returnValue = '' }" class="bg-white rounded-xl border border-slate-200 p-4">
        @csrf
        <input type="hidden" name="month" value="{{ $month }}">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <h2 class="text-lg font-bold text-slate-900">{{ $worker->name }} · {{ $first->format('F Y') }}</h2>
            <div class="flex flex-wrap gap-4">
                <button type="button" @click="fill(true)" class="text-indigo-700 font-semibold hover:underline">Tick all days except Sundays</button>
                <button type="button" @click="fill(false)" class="text-rose-700 font-semibold hover:underline">Clear ticks</button>
            </div>
        </div>
        <div class="overflow-x-auto"><div class="min-w-[640px] grid grid-cols-7 gap-1.5">
            @foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $n)<div class="text-center text-xs font-semibold text-slate-600 py-1">{{ $n }}</div>@endforeach
            @for($i = 1; $i < $first->dayOfWeekIso; $i++)<div></div>@endfor
            @foreach($start['days'] as $k => $x)
                @php
                    $date = \Illuminate\Support\Carbon::parse($k);
                @endphp
                <div class="border rounded-lg min-h-[84px] {{ $k === $today ? 'ring-2 ring-indigo-400' : '' }} {{ $k > $today ? 'opacity-40' : '' }}" :class="days['{{ $k }}'].tick ? (days['{{ $k }}'].half ? 'bg-amber-50 border-amber-300' : 'bg-emerald-50 border-emerald-300') : 'bg-white border-slate-200'">
                    <label class="flex items-center justify-between p-2 {{ $x['lock'] ? '' : 'cursor-pointer' }}">
                        <span class="text-base font-bold {{ $x['sunday'] ? 'text-rose-700' : 'text-slate-800' }}">{{ $date->day }}</span>
                        <input type="checkbox" name="tick[{{ $k }}]" value="1" x-model="days['{{ $k }}'].tick" @disabled($x['lock']) aria-label="{{ $date->format('D d M') }} worked" class="w-6 h-6 accent-emerald-600">
                    </label>
                    <div class="px-2 pb-2 text-xs">
                        @if($x['paid'])
                            <span class="text-emerald-800 font-semibold">{{ $x['absent'] ? 'Absent' : ($x['half'] ? 'Half day, paid' : 'Paid') }}</span>
                            <a href="{{ route('wages.print', ['ids' => $days[$k]->wage_voucher_id]) }}" class="block text-indigo-700 hover:underline">{{ $vouchers[$days[$k]->wage_voucher_id] ?? '' }}</a>
                        @elseif(!$x['lock'])
                            <label x-show="days['{{ $k }}'].tick" class="inline-flex items-center gap-1 cursor-pointer text-slate-700"><input type="checkbox" name="half[{{ $k }}]" value="1" x-model="days['{{ $k }}'].half" :disabled="!days['{{ $k }}'].tick" class="accent-amber-600"> Half day</label>
                            @if($x['absent'])<span x-show="!days['{{ $k }}'].tick" class="text-rose-700 font-semibold">Absent</span>@endif
                        @endif
                    </div>
                </div>
            @endforeach
        </div></div>
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-4 mt-4">
            <div class="text-base">Days worked: <b x-text="count(false)"></b> <span class="text-slate-500 mx-2">|</span> Still to pay: <b>₹<span x-text="due().toLocaleString('en-IN', { maximumFractionDigits: 2 })"></span></b> <span class="text-slate-500 text-sm">(<span x-text="count(true)"></span> days)</span></div>
            <button class="bg-slate-900 text-white font-bold px-6 py-2.5 rounded-lg">Save attendance</button>
        </div>
    </form>
</div>
<script>
    function wageCalendar(start, today) {
        const worth = d => d.tick ? (d.half ? 0.5 : 1) : 0;
        return {
            days: start.days, dirty: false,
            fill(on) { this.dirty = true; Object.values(this.days).forEach(d => { if (d.lock) return; if (!on) { d.tick = d.half = false; } else if (!d.sunday && !d.absent) d.tick = true; }); },
            count(unpaid) { return Object.values(this.days).reduce((s, d) => s + (unpaid && d.paid ? 0 : worth(d)), 0); },
            due() { return Object.values(this.days).reduce((s, d) => s + (d.paid ? 0 : worth(d) * d.rate), 0); },
        };
    }
</script>
@endsection
