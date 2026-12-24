{{-- Hallmarking: once the karigar hands over the piece, send it to the hallmark centre with a thermal slip. --}}
@php($piece = $order->pieceReceived())
@if($piece || $order->hallmark_sent_at || $order->status === 'at_hallmark')
    <div class="bg-white rounded-xl border-2 border-sky-200 p-5 space-y-3" id="hallmark">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-bold text-slate-800">🏷️ Hallmarking</h2>
            @if($order->hallmark_sent_at || $order->status === 'at_hallmark')
                <a href="{{ route($rp . 'hallmarkslip', $order->id) }}" class="text-xs bg-sky-100 hover:bg-sky-200 text-sky-800 font-bold px-3 py-1.5 rounded-lg">🖨️ Reprint hallmark slip</a>
            @endif
        </div>
        @error('hallmark')<div class="text-rose-700 text-xs font-semibold">{{ $message }}</div>@enderror
        @error('huid')<div class="text-rose-700 text-xs font-semibold">{{ $message }}</div>@enderror

        @if(!$order->hallmark_sent_at && $order->status === 'at_hallmark')
            <div class="rounded-lg bg-sky-50 border border-sky-200 px-3 py-2 text-sm">At the hallmark centre.</div>
        @elseif(!$order->hallmark_sent_at && $order->itemsNotReceived())
            <div class="rounded-lg bg-amber-50 border border-amber-200 px-3 py-2 text-sm">Still to receive from the karigar: <b>{{ implode(', ', array_column($order->itemsNotReceived(), 'name')) }}</b>. The order can go for hallmarking once all items are in.</div>
        @elseif(!$order->hallmark_sent_at)
            <div class="text-sm text-slate-600">Piece received from the karigar ({{ number_format((float) $piece->weight, 3) }} g). Send it for hallmarking — prints a thermal slip with the order number, customer name, mobile and item.</div>
            @if($order->isOpen())
                <form action="{{ route($rp . 'hallmark', $order->id) }}" method="POST">@csrf
                    <button class="bg-sky-600 hover:bg-sky-700 text-white font-bold px-4 py-2 rounded-lg">🏷️ Send to hallmark &amp; print slip</button>
                </form>
            @endif
        @elseif(!$order->hallmark_back_at)
            <div class="rounded-lg bg-sky-50 border border-sky-200 px-3 py-2 text-sm">At the hallmark centre since <b>{{ $order->hallmark_sent_at->format('d-m-Y') }}</b>.</div>
            @if($order->isOpen())
                <form action="{{ route($rp . 'hallmark.back', $order->id) }}" method="POST" class="flex flex-wrap items-center gap-2 text-sm">@csrf
                    <input type="text" name="huid" value="{{ old('huid') }}" maxlength="6" placeholder="HUID (optional)" class="w-36 uppercase bg-white border border-slate-300 rounded-lg px-3 py-2">
                    <button class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold px-4 py-2 rounded-lg">✓ Received back from hallmark</button>
                </form>
            @endif
        @else
            <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-3 py-2 text-sm">
                ✓ Hallmarked — sent {{ $order->hallmark_sent_at->format('d-m-Y') }}, back {{ $order->hallmark_back_at->format('d-m-Y') }}{{ $order->huid ? ' · HUID ' . $order->huid : '' }}
            </div>
        @endif
    </div>
@endif
