@extends($ordersLayout ?? 'layouts.app')

@section('header', 'Karigar Metal Balances')
@section('title', 'Karigars')

@section('content')
<div class="space-y-4">
    <div class="flex items-center gap-3 text-sm">
        <a href="{{ route($rp . 'index') }}" class="text-slate-600 hover:underline">← Custom orders</a>
        <span class="text-xs text-slate-500">Fine metal = weight × purity %. "With karigar" = karigar holds your metal; "to give" = karigar used their own metal and you owe it.</span>
    </div>

    {{-- All karigars together --}}
    <div class="bg-white rounded-xl border-2 border-amber-200 p-4 flex flex-wrap items-center gap-x-8 gap-y-3">
        @foreach($totals as $mt => $t)
            @if($mt === 'Gold' || $t['count'] || $t['with'] > 0 || $t['give'] > 0)
                <div>
                    <div class="text-[11px] uppercase font-semibold text-slate-500">{{ $mt }} orders with karigars ({{ $t['count'] }})</div>
                    <div class="text-xl font-extrabold text-slate-900">{{ number_format($t['weight'], 3) }} g <span class="text-sm font-bold text-slate-600">= {{ number_format($t['fine'], 3) }} g fine</span></div>
                </div>
                <div>
                    <div class="text-[11px] uppercase font-semibold text-rose-700">Fine {{ $mt }} with karigars</div>
                    <div class="text-xl font-extrabold text-rose-700">{{ number_format($t['with'], 3) }} g</div>
                </div>
                @if($t['give'] > 0)
                    <div>
                        <div class="text-[11px] uppercase font-semibold text-amber-700">Fine {{ $mt }} to give</div>
                        <div class="text-xl font-extrabold text-amber-700">{{ number_format($t['give'], 3) }} g</div>
                    </div>
                @endif
            @endif
        @endforeach
        <a href="{{ route($rp . 'karigars.print', ['autoprint' => 1]) }}" class="ml-auto bg-violet-600 hover:bg-violet-700 text-white text-sm font-bold px-4 py-2 rounded-lg">🖨️ Print all (thermal)</a>
        <div class="w-full text-xs text-slate-500">Order weight is the approx. weight on the order, without wastage, for pieces not yet received back from the karigar.</div>
    </div>

    @include('orders._add_karigar', ['karigarRoute' => $rp . 'karigars.store'])

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        @forelse($rows as $r)
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <div class="flex justify-between gap-2">
                    <div>
                        <div class="font-extrabold text-slate-900">{{ $r['karigar']->name }}</div>
                        <div class="text-xs text-slate-500">{{ $r['karigar']->phone }}</div>
                        @if($r['karigar']->specialization)<div class="mt-0.5 inline-block rounded bg-amber-50 border border-amber-200 px-1.5 py-0.5 text-[11px] font-semibold text-amber-800">{{ $r['karigar']->specialization }}</div>@endif
                    </div>
                    <div class="text-right text-sm">
                        @foreach(['Gold' => $r['gold'], 'Silver' => $r['silver']] as $mt => $fine)
                            <div class="{{ $fine > 0.0005 ? 'text-rose-700' : ($fine < -0.0005 ? 'text-amber-700' : 'text-slate-500') }}">
                                <span class="text-[11px] uppercase font-semibold">{{ $fine < -0.0005 ? $mt . ' fine to give' : $mt . ' fine with karigar' }}</span>
                                <b class="text-base">{{ number_format(abs($fine), 3) }} g</b>
                            </div>
                        @endforeach
                        @if($r['labour'] > 0)<div class="text-xs text-slate-500">Labour booked ₹{{ \App\Support\Inr::format($r['labour'], 0) }}</div>@endif
                    </div>
                </div>
                <div class="mt-3 flex items-center justify-between gap-2 rounded-lg border border-amber-200 bg-amber-50 px-2 py-1.5 text-sm">
                    <div>
                        @foreach($r['totals'] as $mt => $t)
                            @if($mt === 'Gold' || $t['count'])
                                <div><span class="text-xs text-slate-600">{{ $mt }} orders ({{ $t['count'] }})</span> <b>{{ number_format($t['weight'], 3) }} g</b> <span class="text-xs font-semibold text-slate-600">= {{ number_format($t['fine'], 3) }} g fine</span></div>
                            @endif
                        @endforeach
                    </div>
                    <a href="{{ route($rp . 'karigars.print', ['karigar' => $r['karigar']->id, 'autoprint' => 1]) }}" class="shrink-0 bg-violet-600 hover:bg-violet-700 text-white text-xs font-bold px-3 py-1.5 rounded-lg">🖨️ Print</a>
                </div>
                <div class="mt-3 space-y-1 text-xs">
                    @php($workWeights = collect($r['work'])->mapWithKeys(fn ($w) => [$w['order']->id => $w['weight']]))
                    @forelse($r['open'] as $o)
                        <a href="{{ route($rp . 'show', $o->id) }}#karigar" class="flex justify-between rounded-lg bg-slate-50 hover:bg-amber-50 px-2 py-1.5">
                            <span><b class="font-mono">{{ $o->order_no }}</b> · {{ implode(', ', array_column($o->karigarItems($r['karigar']->id), 'name')) ?: $o->title }}</span>
                            <span class="font-semibold">{{ $workWeights->has($o->id) ? ($workWeights[$o->id] > 0 ? number_format($workWeights[$o->id], 3) . ' g · ' : 'no weight · ') : '' }}{{ $o->statusLabel() }}{{ $o->expected_delivery ? ' · ' . $o->expected_delivery->format('d-m') : '' }}</span>
                        </a>
                    @empty
                        <div class="text-slate-400">No open orders.</div>
                    @endforelse
                    @foreach($r['settle'] as $o)
                        <a href="{{ route($rp . 'show', $o->id) }}#karigar" class="flex justify-between rounded-lg bg-amber-50 hover:bg-amber-100 border border-amber-200 px-2 py-1.5">
                            <span><b class="font-mono">{{ $o->order_no }}</b> · {{ $o->title }}</span>
                            <span class="font-semibold text-amber-800">Delivered · metal to settle</span>
                        </a>
                    @endforeach
                    @foreach($r['samples'] as $sm)
                        <a href="{{ route($rp . 'show', $sm->custom_order_id) }}#samples" class="flex justify-between rounded-lg bg-violet-50 hover:bg-violet-100 border border-violet-200 px-2 py-1.5">
                            <span>💍 {{ $sm->description }}{{ $sm->weight ? ' · ' . number_format((float) $sm->weight, 3) . ' g' : '' }}</span>
                            <span class="font-semibold text-violet-800">Sample with karigar · {{ $sm->order->order_no ?? '' }}</span>
                        </a>
                    @endforeach
                </div>
                @php($bag = $errors->getBag('karigar' . $r['karigar']->id))
                <details class="mt-2 text-xs" @if($bag->any()) open @endif>
                    <summary class="cursor-pointer text-indigo-600 hover:underline">Edit details</summary>
                    @if($bag->any())<div class="mt-1 font-semibold text-rose-700">{{ $bag->first() }}</div>@endif
                    <form action="{{ route($rp . 'karigars.update', $r['karigar']->id) }}" method="POST" class="mt-2 grid grid-cols-1 gap-1.5">
                        @csrf @method('PUT')
                        <input type="text" name="name" value="{{ $r['karigar']->name }}" required maxlength="120" placeholder="Name" class="border border-slate-300 rounded-lg px-2 py-1.5">
                        <input type="tel" name="phone" value="{{ $r['karigar']->phone }}" required inputmode="numeric" pattern="[6-9][0-9]{9}" maxlength="10" placeholder="Mobile number" class="border border-slate-300 rounded-lg px-2 py-1.5">
                        <input type="text" name="specialization" value="{{ $r['karigar']->specialization }}" list="karigar-works" maxlength="120" placeholder="Work" class="border border-slate-300 rounded-lg px-2 py-1.5">
                        <button class="bg-slate-800 text-white font-semibold py-1.5 rounded-lg">Save</button>
                    </form>
                </details>
            </div>
        @empty
            <div class="text-slate-500 text-sm">No karigars yet. Add one above.</div>
        @endforelse
    </div>
</div>
@endsection
