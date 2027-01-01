@extends('layouts.app')

@section('header', 'Phone App')

@section('content')
@unless($online)
    <div class="mb-4 bg-rose-50 border border-rose-200 text-rose-800 rounded-xl px-4 py-3 text-sm">Phones can't connect right now: the phone sync did not start on this PC. Refresh this page; if it stays, close JewelERP and open it again from the desktop shortcut.</div>
@endunless
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5 text-sm">
    <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-3">
        <h2 class="font-bold text-slate-800">1. Install the app on the phone</h2>
        @if(!$hasApp)
            <p class="text-slate-500">The app file is not on this PC yet.</p>
        @else
            <p>Connect the phone to the shop Wi-Fi, open Chrome on it and type this address:</p>
            @forelse($addresses as $ip)
                <div class="font-mono text-xl font-bold bg-slate-50 border border-slate-200 rounded-lg px-4 py-3">http://{{ $ip }}:{{ $port }}</div>
            @empty
                <p class="text-slate-500">This PC is not connected to a Wi-Fi or network now.</p>
            @endforelse
        @endif

        <h2 class="font-bold text-slate-800 pt-3 border-t border-slate-100">2. Pair it with this PC</h2>
        @if($pairing)
            <p>In the app open <b>Sync</b>, and type this code. It works once, until {{ \Illuminate\Support\Carbon::createFromTimestamp($pairing['until'], 'Asia/Kolkata')->format('h:i A') }}.</p>
            <div class="font-mono text-3xl font-extrabold tracking-widest text-center bg-amber-50 border border-amber-200 rounded-lg px-4 py-4">{{ substr($pairing['code'], 0, 5) }}-{{ substr($pairing['code'], 5) }}</div>
            <a href="{{ route('phone.index') }}" class="text-indigo-700 hover:underline text-xs">Typed it? Refresh this page</a>
        @endif
        <form method="POST" action="{{ route('phone.pairing') }}">@csrf
            <button class="bg-slate-900 text-white font-semibold px-4 py-2 rounded-lg">{{ $pairing ? 'New code' : 'Show pairing code' }}</button>
        </form>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 p-5">
        <h2 class="font-bold text-slate-800 mb-2">Paired phones</h2>
        <div class="divide-y divide-slate-100">
            @forelse($phones as $phone)
                <div class="py-3 flex items-center justify-between gap-3">
                    <div>
                        <div class="font-semibold">{{ $phone->name }}</div>
                        <div class="text-xs text-slate-500">Last sync {{ $phone->last_seen_at?->setTimezone('Asia/Kolkata')->format('d M Y, h:i A') ?? 'never' }} · {{ $phone->done_count }} entries received</div>
                    </div>
                    <form method="POST" action="{{ route('phone.revoke', $phone) }}" onsubmit="return confirm('Remove this phone? Entries not synced yet will stay on the phone and can\'t be sent until it is paired again.')">@csrf @method('DELETE')
                        <button class="text-rose-600 text-xs font-semibold hover:underline">Remove</button>
                    </form>
                </div>
            @empty
                <p class="text-slate-500 py-3">No phone is paired yet.</p>
            @endforelse
        </div>
        @if($failed->isNotEmpty())
            <h2 class="font-bold text-slate-800 mt-4 mb-1">Entries the PC could not accept</h2>
            <p class="text-xs text-slate-500 mb-2">They are still on the phone. Correct or remove them in the app, under Sync.</p>
            <ul class="text-xs divide-y divide-slate-100">
                @foreach($failed as $e)
                    <li class="py-2"><b>{{ \App\Models\PhoneEntry::TYPES[$e->type] ?? $e->type }}</b> · {{ $e->phone?->name }} · {{ $e->made_at?->setTimezone('Asia/Kolkata')->format('d M, h:i A') }}<div class="text-rose-700">{{ $e->error }}</div></li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
@endsection
