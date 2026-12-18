@extends($ordersLayout ?? 'layouts.app')

@section('header', 'Karigar Metal Balances')
@section('title', 'Karigars')

@section('content')
<div class="space-y-4">
    <div class="flex items-center gap-3 text-sm">
        <a href="{{ route($rp . 'index') }}" class="text-slate-600 hover:underline">← Custom orders</a>
        <span class="text-xs text-slate-500">Fine metal = weight × purity %. Positive = karigar holds your metal.</span>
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
                        <div class="{{ $r['gold'] > 0.0005 ? 'text-rose-700' : 'text-slate-500' }}"><span class="text-[11px] uppercase font-semibold">Gold fine</span> <b class="text-base">{{ number_format($r['gold'], 3) }} g</b></div>
                        <div class="{{ $r['silver'] > 0.0005 ? 'text-rose-700' : 'text-slate-500' }}"><span class="text-[11px] uppercase font-semibold">Silver fine</span> <b class="text-base">{{ number_format($r['silver'], 3) }} g</b></div>
                        @if($r['labour'] > 0)<div class="text-xs text-slate-500">Labour booked ₹{{ \App\Support\Inr::format($r['labour'], 0) }}</div>@endif
                    </div>
                </div>
                <div class="mt-3 space-y-1 text-xs">
                    @forelse($r['open'] as $o)
                        <a href="{{ route($rp . 'show', $o->id) }}#karigar" class="flex justify-between rounded-lg bg-slate-50 hover:bg-amber-50 px-2 py-1.5">
                            <span><b class="font-mono">{{ $o->order_no }}</b> · {{ $o->title }}</span>
                            <span class="font-semibold">{{ $o->statusLabel() }}{{ $o->expected_delivery ? ' · ' . $o->expected_delivery->format('d-m') : '' }}</span>
                        </a>
                    @empty
                        <div class="text-slate-400">No open orders.</div>
                    @endforelse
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
