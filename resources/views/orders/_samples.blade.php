{{-- Sample / model pieces lent to the karigar (e.g. a ring to copy). Not part of the metal balance. --}}
@php($samples = $order->samples)
@php($sKarigars = $order->karigarUsers())
@if($sKarigars->isNotEmpty() || $samples->isNotEmpty())
    <div class="rounded-lg border border-violet-200 bg-violet-50/40 p-3 space-y-2 text-sm" id="samples">
        <div class="font-semibold text-slate-800">💍 Sample given to karigar <span class="text-xs font-normal text-slate-500">— e.g. a ring to copy; not counted in the metal</span></div>

        @error('sample_description')<div class="text-rose-700 text-xs font-semibold">{{ $message }}</div>@enderror

        @foreach($samples as $sm)
            <div class="flex flex-wrap items-center gap-2 rounded-lg bg-white border {{ $sm->isOut() ? 'border-violet-300' : 'border-slate-200' }} px-3 py-1.5">
                <div class="flex-1 min-w-[10rem]">
                    <b>{{ $sm->description }}</b>{{ $sm->weight ? ' · ' . number_format((float) $sm->weight, 3) . ' g' : '' }}
                    <span class="text-xs text-slate-500">· {{ $sm->karigar->name ?? '' }} · given {{ $sm->given_at?->format('d-m-Y') }}</span>
                    @if($sm->notes)<div class="text-xs text-slate-500">{{ $sm->notes }}</div>@endif
                </div>
                @if($sm->isOut())
                    <span class="text-xs font-bold text-violet-700 uppercase">With karigar</span>
                    <form action="{{ route($rp . 'samples.return', [$order->id, $sm->id]) }}" method="POST">@csrf<button class="bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold px-3 py-1.5 rounded-lg">Received back</button></form>
                @else
                    <span class="text-xs font-semibold text-emerald-700">✓ Back {{ $sm->returned_at->format('d-m-Y') }}</span>
                    <form action="{{ route($rp . 'samples.return', [$order->id, $sm->id]) }}" method="POST">@csrf<input type="hidden" name="undo" value="1"><button class="text-xs text-slate-500 hover:underline">Undo</button></form>
                @endif
                <form action="{{ route($rp . 'samples.destroy', [$order->id, $sm->id]) }}" method="POST" onsubmit="return confirm('Remove this sample entry?')">@csrf @method('DELETE')<button class="text-rose-600 hover:underline text-xs">✕</button></form>
            </div>
        @endforeach

        @if($sKarigars->isNotEmpty() && $order->isOpen())
            <form action="{{ route($rp . 'samples.store', $order->id) }}" method="POST" class="grid grid-cols-2 gap-2">
                @csrf
                <input type="text" name="sample_description" value="{{ old('sample_description', 'Sample ring') }}" required maxlength="150" placeholder="What (e.g. Sample ring)" class="col-span-2 bg-white border border-slate-300 rounded-lg px-3 py-1.5">
                <input type="number" step="0.001" min="0" name="sample_weight" value="{{ old('sample_weight') }}" placeholder="Weight g (optional)" class="bg-white border border-slate-300 rounded-lg px-3 py-1.5">
                <input type="text" name="sample_notes" value="{{ old('sample_notes') }}" maxlength="200" placeholder="Note (optional)" class="bg-white border border-slate-300 rounded-lg px-3 py-1.5">
                @if($sKarigars->count() > 1)
                    <select name="sample_karigar_id" class="col-span-2 bg-white border border-slate-300 rounded-lg px-3 py-1.5">
                        @foreach($sKarigars as $k)<option value="{{ $k->id }}">Give to {{ $k->name }}</option>@endforeach
                    </select>
                    <button class="col-span-2 bg-violet-600 hover:bg-violet-700 text-white font-bold px-3 py-2 rounded-lg">💍 Give sample</button>
                @else
                    <input type="hidden" name="sample_karigar_id" value="{{ $sKarigars[0]->id }}">
                    <button class="col-span-2 bg-violet-600 hover:bg-violet-700 text-white font-bold px-3 py-2 rounded-lg">💍 Give sample to {{ $sKarigars[0]->name }}</button>
                @endif
            </form>
        @endif
    </div>
@endif
