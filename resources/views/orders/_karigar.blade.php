{{-- Karigar & metal: assign the design, issue metal of any purity, take back metal, receive the piece --}}
@php
    $fine3 = fn ($v) => number_format((float) $v, 3);
    $balance = $order->karigarFineBalance();
    $piece = $order->pieceReceived();
    $touch = $order->orderPurityPct();
    $touchLabel = $order->purity . ' (' . rtrim(rtrim(number_format($touch, 2), '0'), '.') . ')';
    // Several items may go to several karigars: one card, slip and balance per karigar
    $orderItems = $order->itemList();
    $multiItem = count($orderItems) > 1;
    $kUsers = $order->karigarUsers();
    $kBalances = $kUsers->mapWithKeys(fn ($k) => [$k->id => (object) $order->karigarBalanceFor($k->id)]);
    $kNames = $kUsers->pluck('name', 'id');
@endphp
<div class="bg-white rounded-xl border-2 border-amber-200 p-5 space-y-4" id="karigar">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="font-bold text-slate-800">🔨 Karigar &amp; metal</h2>
        <div class="flex items-center gap-3">
            @if($kUsers->count() === 1)
                <a href="{{ route($rp . 'jobslip', [$order->id, 'karigar' => $kUsers[0]->id]) }}" class="bg-violet-600 hover:bg-violet-700 text-white text-xs font-bold px-3 py-1.5 rounded-lg">🖨️ Job slip (thermal)</a>
                <a href="{{ route($rp . 'jobslip', [$order->id, 'size' => 'a5', 'karigar' => $kUsers[0]->id]) }}" class="bg-violet-100 hover:bg-violet-200 text-violet-800 text-xs font-bold px-3 py-1.5 rounded-lg">📄 A5 job sheet</a>
                @include('orders._karigar_whatsapp', ['karigar' => $kUsers[0], 'class' => 'text-xs px-3 py-1.5 rounded-lg'])
            @endif
            <a href="{{ route($rp . 'karigars') }}" class="text-xs text-indigo-600 hover:underline">All karigar balances →</a>
        </div>
    </div>

    @error('karigar_id')<div class="text-rose-700 text-xs font-semibold">{{ $message }}</div>@enderror

    @foreach($kUsers as $k)
        @php($balance = (array) $kBalances[$k->id])
        @php($kItems = $order->karigarItems($k->id))
        <div class="flex flex-wrap items-center gap-3 rounded-lg bg-amber-50 border border-amber-200 px-3 py-2">
            <div>
                <div class="text-[11px] uppercase text-amber-700 font-semibold">Karigar</div>
                <div class="font-extrabold text-slate-900">{{ $k->name }} <span class="text-xs font-normal text-slate-500">{{ $k->phone }}</span></div>
                @if($multiItem)
                    <div class="text-xs font-semibold text-slate-700">{{ $kItems ? implode(', ', array_map(fn ($ix, $it) => ($ix + 1) . '. ' . $it['name'], array_keys($kItems), $kItems)) : 'No item now — metal to settle' }}</div>
                @else
                    <div class="text-[11px] text-slate-500">Assigned {{ $order->assigned_at?->format('d-m-Y') }}</div>
                @endif
                @if($kUsers->count() > 1)
                    <div class="mt-1 flex gap-2">
                        <a href="{{ route($rp . 'jobslip', [$order->id, 'karigar' => $k->id]) }}" class="bg-violet-600 hover:bg-violet-700 text-white text-[11px] font-bold px-2 py-1 rounded">🖨️ Job slip</a>
                        <a href="{{ route($rp . 'jobslip', [$order->id, 'size' => 'a5', 'karigar' => $k->id]) }}" class="bg-violet-100 hover:bg-violet-200 text-violet-800 text-[11px] font-bold px-2 py-1 rounded">📄 A5</a>
                        @include('orders._karigar_whatsapp', ['karigar' => $k, 'class' => 'text-[11px] px-2 py-1 rounded'])
                    </div>
                @endif
            </div>
            <div class="flex-1"></div>
            {{-- Everything this karigar holds, over all orders --}}
            @php($held = $holdings[$k->id] ?? ['totals' => [], 'orders' => []])
            @foreach(['Gold', 'Silver'] as $mt)
                @php($total = $held['totals'][$mt] ?? 0)
                @if(abs($total) > 0.0005 || $mt === $order->metal_type)
                    <div class="text-right rounded-lg border-2 bg-white px-3 py-2 {{ $total >= 0 ? 'border-rose-300' : 'border-amber-300' }}">
                        <div class="text-[11px] uppercase font-bold {{ $total >= 0 ? 'text-rose-700' : 'text-amber-700' }}">{{ $total >= 0 ? 'Total ' . $mt . ' with ' . $k->name : 'Total ' . $mt . ' to give ' . $k->name }} · all orders</div>
                        <div class="text-2xl font-extrabold">{{ $fine3(abs($total)) }} g <span class="text-xs font-semibold">fine</span></div>
                        @if($mt === $order->metal_type)
                            <div class="text-sm font-bold text-slate-700">= {{ $fine3($order->inOrderPurity(abs($total))) }} g of {{ $touchLabel }}</div>
                        @endif
                        @foreach(array_filter($held['orders'], fn ($h) => $h['metal'] === $mt && $h['id'] !== $order->id) as $h)
                            <a href="{{ route($rp . 'show', $h['id']) }}#karigar" class="block text-[11px] text-indigo-600 hover:underline">{{ $h['order_no'] }}: {{ $h['fine'] < 0 ? '−' : '' }}{{ $fine3(abs($h['fine'])) }} g fine</a>
                        @endforeach
                    </div>
                @endif
            @endforeach
            @foreach(['Gold', 'Silver'] as $mt)
                @if(abs($balance[$mt] ?? 0) > 0.0005 || ($mt === $order->metal_type))
                    <div class="text-right">
                        <div class="text-[11px] uppercase font-semibold {{ ($balance[$mt] ?? 0) >= 0 ? 'text-rose-700' : 'text-amber-700' }}">{{ ($balance[$mt] ?? 0) >= 0 ? 'Fine ' . $mt . ' with karigar' : 'Fine ' . $mt . ' to give karigar' }} · this order</div>
                        <div class="text-xl font-extrabold">{{ $fine3(abs($balance[$mt] ?? 0)) }} g <span class="text-xs font-semibold">fine</span></div>
                        @if($mt === $order->metal_type)
                            <div class="text-sm font-bold text-slate-700">= {{ $fine3($order->inOrderPurity(abs($balance[$mt] ?? 0))) }} g of {{ $touchLabel }}</div>
                        @endif
                    </div>
                @endif
            @endforeach
        </div>
    @endforeach

    @if($multiItem && $order->isOpen() && $kUsers->isNotEmpty())
        @php($unassigned = array_filter(array_keys($orderItems), fn ($ix) => !$order->itemKarigarId($ix)))
        @if($unassigned)
            <div class="rounded-lg bg-slate-50 border border-slate-200 px-3 py-2 text-xs text-slate-700">Not assigned yet: <b>{{ implode(', ', array_map(fn ($ix) => ($ix + 1) . '. ' . $orderItems[$ix]['name'], $unassigned)) }}</b></div>
        @endif
    @endif

    @php($owedHere = $kUsers->flatMap(fn ($k) => collect((array) $kBalances[$k->id])->filter(fn ($v) => $v < -0.0005)->map(fn ($v, $mt) => $holdings[$k->id]['totals'][$mt] ?? $v)->values()))
    @if($owedHere->isNotEmpty() && $owedHere->every(fn ($total) => $total >= 0))
        <div class="rounded-lg bg-slate-50 border border-slate-200 px-3 py-2 text-sm text-slate-700">Made from metal the karigar already holds from other orders. No metal needs to be given.</div>
    @elseif($owedHere->isNotEmpty())
        <div class="rounded-lg bg-amber-50 border border-amber-300 px-3 py-2 text-sm text-amber-900">
            The karigar used their own metal. Give the metal below (<b>⬆ Give metal</b>) whenever you are ready{{ $order->isOpen() ? '' : ' — this stays open after delivery until settled' }}.
        </div>
    @endif

    @if($order->isOpen())
        <details @if($kUsers->isEmpty() || ($multiItem && count(array_filter(array_keys($orderItems), fn ($ix) => !$order->itemKarigarId($ix))))) open @endif class="rounded-lg border border-slate-200 px-3 py-2">
            <summary class="cursor-pointer text-sm font-semibold text-slate-700">{{ $multiItem ? 'Assign items to karigars' : ($order->karigar ? 'Change karigar' : 'Assign to karigar') }}</summary>
            <form action="{{ route($rp . 'assign', $order->id) }}" method="POST" class="mt-2 grid grid-cols-1 sm:grid-cols-4 gap-2 text-sm" x-data="{ isNew: {{ $karigars->isEmpty() || old('new_karigar_name') ? 'true' : 'false' }} }">
                @csrf
                @if($multiItem)
                    <select name="item" class="sm:col-span-4 bg-white border border-slate-300 rounded-lg px-3 py-2 font-semibold">
                        @php($firstFree = collect(array_keys($orderItems))->first(fn ($ix) => !$order->itemKarigarId($ix)))
                        <option value="all" @selected($firstFree === null && $kUsers->isEmpty())>All items → one karigar</option>
                        @foreach($orderItems as $ix => $it)
                            <option value="{{ $ix }}" @selected($firstFree === $ix)>Item {{ $ix + 1 }}: {{ $it['name'] }} — {{ $order->itemKarigarId($ix) ? ($kNames[$order->itemKarigarId($ix)] ?? 'assigned') : 'not assigned' }}</option>
                        @endforeach
                    </select>
                @endif
                <select name="karigar_id" x-show="!isNew" :disabled="isNew" class="sm:col-span-2 bg-white border border-slate-300 rounded-lg px-3 py-2">
                    @foreach($karigars as $k)<option value="{{ $k->id }}" @selected($order->karigar_id === $k->id)>{{ $k->name }}{{ $k->specialization ? ' (' . $k->specialization . ')' : '' }}{{ $k->phone ? ' · ' . $k->phone : '' }}{{ collect($holdings[$k->id]['totals'] ?? [])->filter()->map(fn ($v, $mt) => ' · ' . ($v > 0 ? 'has ' : 'to give ') . $fine3(abs($v)) . ' g fine ' . $mt)->implode('') }}</option>@endforeach
                </select>
                <input x-show="isNew" :disabled="!isNew" type="text" name="new_karigar_name" value="{{ old('new_karigar_name') }}" placeholder="New karigar name" class="bg-white border border-slate-300 rounded-lg px-3 py-2">
                <input x-show="isNew" :disabled="!isNew" type="tel" name="new_karigar_phone" value="{{ old('new_karigar_phone') }}" inputmode="numeric" maxlength="10" placeholder="Mobile number" class="bg-white border border-slate-300 rounded-lg px-3 py-2">
                <input x-show="isNew" :disabled="!isNew" type="text" name="new_karigar_work" value="{{ old('new_karigar_work') }}" list="karigar-works-assign" placeholder="Work (e.g. Stone setting)" class="bg-white border border-slate-300 rounded-lg px-3 py-2">
                <datalist id="karigar-works-assign">@foreach(\App\Http\Controllers\CustomOrderController::KARIGAR_WORKS as $w)<option value="{{ $w }}">@endforeach</datalist>
                <button type="button" @click="isNew = !isNew" class="text-xs text-indigo-600 hover:underline" x-text="isNew ? 'Pick existing karigar' : '+ New karigar'"></button>
                <button class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-4 py-2 rounded-lg">Assign</button>
                <div class="sm:col-span-4 text-[11px] text-slate-500">Metal is not needed now — give it now, later, or after the piece comes back.</div>
            </form>
        </details>
    @endif

    @if($kUsers->isNotEmpty() && $order->canMoveMetal())
            <form action="{{ route($rp . 'metal', $order->id) }}" method="POST" x-data="metalForm()" class="rounded-lg border border-slate-200 p-3 space-y-3 text-sm">
                @csrf
                @if($kUsers->count() > 1)
                    <label class="flex items-center gap-2"><span class="text-xs font-semibold text-slate-600">Karigar</span>
                        <select name="move_karigar_id" x-model.number="kid" class="flex-1 bg-white border-2 border-amber-300 rounded-lg px-3 py-1.5 font-bold">
                            @foreach($kUsers as $k)<option value="{{ $k->id }}">{{ $k->name }}{{ $order->karigarItems($k->id) ? ' — ' . implode(', ', array_column($order->karigarItems($k->id), 'name')) : '' }}</option>@endforeach
                        </select></label>
                @else
                    <input type="hidden" name="move_karigar_id" value="{{ $kUsers[0]->id }}">
                @endif
                <div class="inline-flex rounded-xl bg-slate-100 p-1 w-full text-xs sm:text-sm">
                    <template x-for="t in {{ $order->isOpen() ? "[['issue','⬆ Give metal'],['return','⬇ Take back metal'],['receive','💍 Receive piece']]" : "[['issue','⬆ Give metal'],['return','⬇ Take back metal']]" }}" :key="t[0]">
                        <label class="flex-1 text-center py-2 rounded-lg cursor-pointer" :class="type === t[0] ? 'bg-white shadow font-extrabold text-slate-900' : 'text-slate-600'">
                            <input type="radio" name="type" :value="t[0]" x-model="type" class="hidden"><span x-text="t[1]"></span>
                        </label>
                    </template>
                </div>

                <div class="flex flex-wrap gap-2 items-center">
                    @foreach(['Gold', 'Silver'] as $mt)
                        <button type="button" @click="setMetal('{{ $mt }}')" :class="metal === '{{ $mt }}' ? '{{ $mt === 'Gold' ? 'bg-amber-400 text-slate-950' : 'bg-slate-500 text-white' }} font-extrabold' : 'bg-slate-100 text-slate-600'" class="px-3 py-1.5 rounded-lg">{{ $mt }}</button>
                    @endforeach
                    <input type="hidden" name="move_metal" :value="metal">
                    <select name="move_form" x-show="type !== 'receive'" class="ml-auto bg-white border border-slate-300 rounded-lg px-2 py-1.5 text-xs">
                        @foreach($forms as $f)<option @selected(old('move_form') === $f)>{{ $f }}</option>@endforeach
                    </select>
                </div>

                <div>
                    <div class="text-[11px] font-semibold text-slate-600 mb-1">Purity % <span class="font-normal text-slate-400">— tap one or type any purity (e.g. 87.5)</span></div>
                    <div class="flex flex-wrap gap-1.5 items-center">
                        <template x-for="(label, pct) in chips[metal]" :key="pct">
                            <button type="button" @click="purity = +pct" :class="+purity === +pct ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white border-slate-300 hover:bg-slate-50'" class="border rounded-lg px-2 py-1 text-xs font-semibold" x-text="label + ' · ' + pct"></button>
                        </template>
                        <input type="number" step="0.01" min="0.01" max="100" name="move_purity" x-model.number="purity" required class="w-24 bg-white border-2 border-indigo-300 rounded-lg px-2 py-1 font-bold">
                        <span class="text-xs">%</span>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                    <label class="block"><span class="text-[11px] font-semibold text-slate-600" x-text="type === 'receive' ? 'Piece gross wt (g)' : 'Weight (g)'"></span>
                        <input type="number" step="0.001" min="0" name="move_weight" x-model.number="weight" required class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5 font-bold"></label>
                    <label class="block" x-show="type === 'receive'"><span class="text-[11px] font-semibold text-slate-600">Stone wt (g)</span>
                        <input type="number" step="0.001" min="0" name="move_stone" x-model.number="stone" :disabled="type !== 'receive'" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5"></label>
                    <div class="block col-span-2" x-show="type === 'receive'"><span class="text-[11px] font-semibold text-slate-600">Karigar wastage <span class="font-normal text-slate-400">— % of net wt, or fixed grams of this purity</span></span>
                        <input type="hidden" name="move_wastage_type" :value="wastageType" :disabled="type !== 'receive'">
                        <div class="mt-0.5 flex">
                            <select x-model="wastageType" :disabled="type !== 'receive'" title="% of net weight, or fixed grams at the piece purity" class="shrink-0 w-24 bg-slate-100 border border-r-0 border-slate-300 rounded-l-lg px-1 py-1.5 text-xs font-bold">
                                <option value="pct">%</option>
                                <option value="fixed">Fixed g</option>
                            </select>
                            <input x-show="wastageType === 'pct'" type="number" step="0.01" min="0" name="move_wastage" x-model.number="wastage" :disabled="type !== 'receive' || wastageType !== 'pct'" placeholder="%" class="w-full min-w-0 bg-white border border-slate-300 rounded-r-lg px-2 py-1.5">
                            <input x-show="wastageType === 'fixed'" type="number" step="0.001" min="0" name="move_wastage_g" x-model.number="wastageG" :disabled="type !== 'receive' || wastageType !== 'fixed'" placeholder="g at this purity" class="w-full min-w-0 bg-white border border-slate-300 rounded-r-lg px-2 py-1.5">
                        </div></div>
                    <label class="block" x-show="type === 'receive'"><span class="text-[11px] font-semibold text-slate-600">Labour ₹</span>
                        <input type="number" step="1" min="0" name="move_labour" :disabled="type !== 'receive'" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5"></label>
                </div>
                @if($multiItem)
                    <label class="flex items-center gap-2" x-show="type === 'receive'"><span class="text-xs font-semibold text-slate-600">Item received</span>
                        <select name="move_item" :disabled="type !== 'receive'" class="flex-1 bg-white border border-slate-300 rounded-lg px-2 py-1.5">
                            <option value="">— whole lot —</option>
                            @foreach($orderItems as $ix => $it)<option value="{{ $ix }}" x-show="!itemKarigar[{{ $ix }}] || itemKarigar[{{ $ix }}] === kid">{{ $ix + 1 }}. {{ $it['name'] }}</option>@endforeach
                        </select></label>
                @endif
                <input type="text" name="move_notes" value="{{ old('move_notes') }}" placeholder="Note (optional)" class="w-full bg-white border border-slate-300 rounded-lg px-3 py-1.5">

                <div class="rounded-lg bg-indigo-50 border border-indigo-200 px-3 py-2 space-y-0.5">
                    <div class="flex justify-between"><span>Fine <span x-text="metal"></span> (<span x-text="net().toFixed(3)"></span> g × <span x-text="purity || 0"></span>%)</span><b x-text="fine().toFixed(3) + ' g'"></b></div>
                    <div class="flex justify-between" x-show="type === 'receive' && wastageFine() > 0"><span x-text="wastageType === 'fixed' ? 'Wastage allowed (' + (+wastageG || 0).toFixed(3) + ' g × ' + purity + '%)' : 'Wastage allowed (' + (wastage || 0) + '%)'">Wastage allowed</span><b x-text="wastageFine().toFixed(3) + ' g'"></b></div>
                    <div class="flex justify-between" x-show="metal === orderMetal"><span>= in order purity {{ $touchLabel }}</span><b class="text-indigo-800" x-text="inOrder(fine()).toFixed(3) + ' g'"></b></div>
                    <div class="flex justify-between border-t border-indigo-200 pt-0.5"><span x-text="after() < -0.0005 ? 'Fine to give karigar after this (this order)' : 'Fine with karigar after this (this order)'"></span><b x-text="Math.abs(after()).toFixed(3) + ' g'" :class="after() < -0.0005 ? 'text-amber-700' : 'text-rose-700'"></b></div>
                    <div class="flex justify-between" x-show="metal === orderMetal"><span x-text="after() < -0.0005 ? '= {{ $order->purity }} to give karigar after this' : '= {{ $order->purity }} with karigar after this'"></span><b x-text="inOrder(Math.abs(after())).toFixed(3) + ' g'" :class="after() < -0.0005 ? 'text-amber-700' : 'text-rose-700'"></b></div>
                    <div class="flex justify-between border-t border-indigo-200 pt-0.5"><span x-text="afterAll() < -0.0005 ? 'Total to give karigar after this (all orders)' : 'Total with karigar after this (all orders)'"></span><b x-text="Math.abs(afterAll()).toFixed(3) + ' g'" :class="afterAll() < -0.0005 ? 'text-amber-700' : 'text-rose-700'"></b></div>
                </div>
                <button class="w-full font-extrabold py-2.5 rounded-lg text-white" :class="type === 'issue' ? 'bg-amber-600 hover:bg-amber-700' : (type === 'return' ? 'bg-sky-600 hover:bg-sky-700' : 'bg-emerald-600 hover:bg-emerald-700')"
                        x-text="type === 'issue' ? 'Give metal & print voucher' : (type === 'return' ? 'Take back & print voucher' : 'Receive piece & print voucher')"></button>
            </form>
    @endif

    @include('orders._samples')

    @if($order->metalMoves->isNotEmpty())
        <table class="w-full text-xs">
            <thead class="uppercase text-slate-500"><tr><th class="text-left py-1">Voucher</th><th class="text-left">Date</th><th class="text-left">Entry</th><th class="text-right">Weight</th><th class="text-right">Purity</th><th class="text-right">Fine</th><th class="text-right">{{ $order->purity }} wt</th><th></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($order->metalMoves as $m)
                    <tr>
                        <td class="py-1.5 font-mono">{{ $m->voucher_no }}</td>
                        <td>{{ $m->moved_at->format('d-m-Y') }}</td>
                        <td>
                            <span class="font-semibold {{ $m->type === 'issue' ? 'text-amber-700' : ($m->type === 'return' ? 'text-sky-700' : 'text-emerald-700') }}">{{ \App\Models\CustomOrderMetalMove::TYPES[$m->type] }}</span>
                            · {{ $m->metal_type }}{{ $m->form ? ' · ' . $m->form : '' }} · {{ $m->karigar->name ?? '' }}
                            @if($m->type === 'receive' && ((float) $m->wastage_fine > 0 || (float) $m->labour_charge > 0))
                                <div class="text-slate-500">{{ (float) $m->wastage_pct > 0 ? 'Wastage ' . (float) $m->wastage_pct . '% = ' . $fine3($m->wastage_fine) . ' g' : ((float) $m->wastage_fine > 0 ? 'Wastage fixed ' . $fine3((float) $m->purity_pct > 0 ? $m->wastage_fine * 100 / $m->purity_pct : $m->wastage_fine) . ' g (' . (float) $m->purity_pct . '%) = ' . $fine3($m->wastage_fine) . ' g fine' : '') }}{{ (float) $m->labour_charge > 0 ? ((float) $m->wastage_fine > 0 ? ' · ' : '') . 'Labour ₹' . number_format($m->labour_charge, 0) : '' }}</div>
                            @endif
                        </td>
                        <td class="text-right">{{ $fine3($m->weight) }}{{ (float) $m->stone_weight > 0 ? ' (−' . $fine3($m->stone_weight) . ' st)' : '' }}</td>
                        <td class="text-right">{{ rtrim(rtrim(number_format($m->purity_pct, 2), '0'), '.') }}%</td>
                        <td class="text-right font-bold {{ $m->type === 'issue' ? 'text-rose-700' : 'text-emerald-700' }}">{{ $m->type === 'issue' ? '+' : '−' }}{{ $fine3(abs($m->signedFine())) }}</td>
                        <td class="text-right font-semibold text-indigo-800">{{ $m->metal_type === $order->metal_type ? ($m->type === 'issue' ? '+' : '−') . $fine3($order->inOrderPurity(abs($m->signedFine()))) : '—' }}</td>
                        <td class="text-right whitespace-nowrap">
                            <a href="{{ route($rp . 'voucher', [$order->id, $m->id]) }}" class="text-indigo-600 hover:underline">🖨️</a>
                            @if($order->isOpen())
                                <form action="{{ route($rp . 'metal.destroy', [$order->id, $m->id]) }}" method="POST" class="inline" onsubmit="return confirm('Remove {{ $m->voucher_no }}?')">@csrf @method('DELETE')<button class="text-rose-600 hover:underline ml-1">✕</button></form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>

<script>
    function metalForm() {
        const balances = @json($kBalances);
        const allOrders = {!! json_encode((object) array_map(fn ($h) => (object) $h['totals'], $holdings)) !!};
        return {
            kid: {{ (int) old('move_karigar_id', $order->karigar_id ?: ($kUsers[0]->id ?? 0)) }},
            itemKarigar: @json(array_map(fn ($ix) => $order->itemKarigarId($ix), array_keys($orderItems))),
            chips: @json($purityChips),
            orderMetal: @json($order->metal_type),
            touch: {{ $touch }},
            inOrder(fine) { return Math.round(fine * 100 / this.touch * 1000) / 1000; },
            type: @json(old('type', 'issue')),
            metal: @json(old('move_metal', $order->metal_type)),
            purity: @json(old('move_purity') !== null ? (float) old('move_purity') : ($order->metal_type === 'Silver' ? 99.9 : 99.5)),
            weight: @json(old('move_weight') !== null ? (float) old('move_weight') : null),
            stone: @json(old('move_stone') !== null ? (float) old('move_stone') : null),
            wastage: @json(old('move_wastage') !== null ? (float) old('move_wastage') : null),
            wastageType: @json(old('move_wastage_type', 'pct')),
            wastageG: @json(old('move_wastage_g') !== null ? (float) old('move_wastage_g') : null),
            init() { this.$watch('type', t => { if (t === 'receive' && this.metal === this.orderMetal) this.purity = this.touch; }); },
            setMetal(m) { this.metal = m; this.purity = m === 'Silver' ? 99.9 : 99.5; },
            net() { return Math.max(0, (+this.weight || 0) - (this.type === 'receive' ? (+this.stone || 0) : 0)); },
            // Kept unrounded (shown to 3 decimals) so the 22K weight comes back exactly as weighed
            fine() { return this.net() * (+this.purity || 0) / 100; },
            wastageFine() {
                if (this.type !== 'receive') return 0;
                return this.wastageType === 'fixed'
                    ? (+this.wastageG || 0) * (+this.purity || 0) / 100
                    : this.net() * (+this.wastage || 0) / 100;
            },
            after() { return this.move(balances); },
            afterAll() { return this.move(allOrders); },
            move(held) {
                const now = +((held[this.kid] || {})[this.metal] || 0);
                const v = this.type === 'issue' ? now + this.fine() : now - this.fine() - this.wastageFine();
                return Math.abs(v) <= 0.0005 ? 0 : v;
            },
        };
    }
</script>
