<td class="px-2 py-2 text-right whitespace-nowrap {{ ($bold ?? false) ? 'font-semibold' : '' }} {{ $v > 0 ? 'text-rose-600' : ($v < 0 ? 'text-emerald-700' : 'text-slate-400') }}">
    @if(abs($v) >= 0.001)
        {{ \App\Support\Inr::format(abs($v), 3) }}g {{ $metal ?? '' }} <span class="text-[10px] uppercase">{{ $v > 0 ? 'Collect' : 'Give' }}</span>
    @else
        —
    @endif
</td>
