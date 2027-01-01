@extends($ordersLayout ?? 'layouts.app')

@section('header', 'Order ' . $order->order_no)
@section('title', 'Order ' . $order->order_no)

@php
    $inr = fn ($v, $d = 0) => \App\Support\Inr::format((float) $v, $d);
    $advance = $order->advanceTotal();
    // Delivery rows: one per item. A single-item order starts from the piece received from the karigar.
    $piece = $order->pieceReceived();
    $orderItems = $order->itemList();
    $deliverLines = [];
    // Figures already printed with "Print only" come back in the delivery form
    $draft = $order->isOpen() ? $order->final_draft : null;
    $fin = $draft['input'] ?? [];
    $draftLines = count($fin['lines'] ?? []) === count($orderItems) ? $fin['lines'] : [];
    $num = fn ($key, $default) => old($key) !== null ? (float) old($key) : ($draft ? ((float) ($fin[$key] ?? 0) ?: null) : $default);
    foreach ($orderItems as $i => $it) {
        // Several items: the piece received against this item (from its karigar)
        $p = count($orderItems) === 1 ? $piece : $order->metalMoves->where('type', 'receive')->where('item_index', $i)->last();
        $deliverLines[] = [
            'name' => $it['name'],
            'weight' => old("lines.$i.weight") !== null ? (float) old("lines.$i.weight") : (isset($draftLines[$i]) ? ((float) $draftLines[$i]['weight'] ?: null) : ($p ? (float) $p->weight : null)),
            'stone' => old("lines.$i.stone") !== null ? (float) old("lines.$i.stone") : (isset($draftLines[$i]) ? ((float) $draftLines[$i]['stone'] ?: null) : ($p && (float) $p->stone_weight > 0 ? (float) $p->stone_weight : null)),
        ];
    }
@endphp

@section('content')
<div class="mb-4 flex flex-wrap items-center gap-2 text-sm">
    <a href="{{ route($rp . 'index') }}" class="text-slate-600 hover:underline">← All orders</a>
    <span class="flex-1"></span>
    @if($order->isOpen())
        <a href="{{ route($rp . 'edit', $order->id) }}" class="bg-white border border-slate-300 hover:bg-slate-50 font-semibold px-4 py-2 rounded-lg">✏️ Edit order</a>
    @endif
    <a href="{{ route($rp . 'receipt', $order->id) }}" class="bg-slate-800 hover:bg-slate-900 text-white font-semibold px-4 py-2 rounded-lg">🧾 Print order confirmation (A5)</a>
</div>

@if($errors->any())
    <div class="mb-4 bg-rose-50 border border-rose-200 text-rose-800 rounded-lg px-4 py-2 text-sm">
        @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
    </div>
@endif

<div class="grid grid-cols-1 lg:grid-cols-3 gap-5 text-sm">
    <div class="lg:col-span-2 space-y-4">
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <div class="flex flex-wrap justify-between gap-3">
                <div>
                    <span class="text-[11px] font-bold px-2 py-0.5 rounded {{ $order->metal_type === 'Silver' ? 'bg-slate-200 text-slate-700' : 'bg-amber-100 text-amber-800' }}">{{ $order->metal_type }} {{ $order->purity }}</span>
                    <div class="text-xl font-extrabold text-slate-900 mt-1">{{ $order->title }}</div>
                    <div class="text-slate-600">{{ $order->customer->name ?? '' }} · {{ $order->customer->phone ?? '' }}</div>
                </div>
                <div class="text-right">
                    <div class="text-xs text-slate-500">Booked {{ $order->orderDate()->format('d-m-Y') }}</div>
                    @if($order->old_bill_no)<div class="text-xs font-bold text-sky-700">Old bill {{ $order->old_bill_no }}</div>@endif
                    <div class="font-bold">Delivery {{ $order->expected_delivery?->format('d-m-Y') ?? '—' }}</div>
                    <div class="mt-1 inline-block text-xs font-bold px-2 py-0.5 rounded-full {{ $order->status === 'delivered' ? 'bg-emerald-100 text-emerald-800' : ($order->status === 'cancelled' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-800') }}">{{ $order->statusLabel() }}</div>
                </div>
            </div>

            @if(count($order->itemList()) > 1 || $order->itemList()[0]['notes'])
                <table class="mt-4 w-full text-sm border border-slate-200 rounded-lg overflow-hidden">
                    <thead class="bg-slate-50 text-[11px] uppercase text-slate-500"><tr><th class="text-left px-3 py-1.5">#</th><th class="text-left px-3 py-1.5">Item</th><th class="text-left px-3 py-1.5">Size / note</th><th class="text-right px-3 py-1.5">Approx. wt</th></tr></thead>
                    <tbody>
                        @foreach($order->itemList() as $i => $it)
                            <tr class="border-t border-slate-100"><td class="px-3 py-1.5 text-slate-400">{{ $i + 1 }}</td><td class="px-3 py-1.5 font-semibold">{{ $it['name'] }}</td><td class="px-3 py-1.5 text-slate-600">{{ $it['notes'] ?? '' }}</td><td class="px-3 py-1.5 text-right">{{ (float) ($it['weight'] ?? 0) > 0 ? number_format($it['weight'], 3) . ' g' : '—' }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
            @if($order->design_notes)
                <div class="mt-4 whitespace-pre-line bg-slate-50 border border-slate-200 rounded-lg p-3 text-slate-800">{{ $order->design_notes }}</div>
            @endif
            @if($order->stone_details)
                <div class="mt-2 text-sm"><span class="text-slate-500">Stones:</span> <b>{{ $order->stone_details }}</b></div>
            @endif

            <div class="mt-4 grid grid-cols-2 md:grid-cols-4 gap-3">
                <div class="rounded-lg bg-slate-50 border border-slate-200 p-3"><div class="text-[11px] uppercase text-slate-500 font-semibold">Approx. weight</div><div class="text-lg font-extrabold">{{ (float) $order->estimated_weight > 0 ? number_format($order->estimated_weight, 3) . ' g' : '—' }}</div>
                    <div class="text-[11px] text-slate-500 mt-0.5">
                        @if($order->rateOnDelivery())
                            <span class="font-semibold text-amber-700">📅 Rate on delivery day</span>{{ (float) $order->locked_rate > 0 ? ' (est. at ₹' . $inr($order->locked_rate) . '/g)' : '' }}
                        @elseif((float) $order->locked_rate > 0)<span class="font-semibold text-emerald-700">🔒 Rate fixed</span> ₹{{ $inr($order->locked_rate) }}/g @endif
                        @if($order->wastageLabel())· {{ $order->wastageLabel() }} @endif
                        @if((float) $order->making_charge > 0)· MC {{ $order->making_charge_type === 'fixed' ? '₹' . $inr($order->making_charge) . ' fixed' : '₹' . $inr($order->making_charge) . '/g' }}@endif
                    </div>
                </div>
                <div class="rounded-lg bg-amber-50 border border-amber-200 p-3"><div class="text-[11px] uppercase text-amber-700 font-semibold">Estimate</div><div class="text-lg font-extrabold">₹{{ $inr($order->estimated_amount) }}</div></div>
                <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-3"><div class="text-[11px] uppercase text-emerald-700 font-semibold">Advance paid</div><div class="text-lg font-extrabold">₹{{ $inr($advance) }}</div></div>
                <div class="rounded-lg bg-rose-50 border border-rose-200 p-3"><div class="text-[11px] uppercase text-rose-700 font-semibold">Pending</div><div class="text-lg font-extrabold">{{ $order->isOpen() ? '₹' . $inr($order->pendingAmount()) : '—' }}</div></div>
            </div>
        </div>

        @error('whatsapp')<div class="bg-rose-50 border border-rose-200 text-rose-800 rounded-lg px-4 py-2 text-sm">{{ $message }}</div>@enderror
        @if($order->status === 'ready')
            {{-- Tell the customer: opens WhatsApp with the message ready to send --}}
            <div class="bg-emerald-50 rounded-xl border-2 border-emerald-300 p-4 flex flex-wrap items-center gap-3 text-sm" id="whatsapp">
                <div class="flex-1 min-w-[14rem]">
                    <div class="font-bold text-emerald-900">✅ Order is ready — tell the customer</div>
                    <div class="text-xs text-emerald-800">
                        @if($order->ready_notified_at)
                            WhatsApp message sent {{ $order->ready_notified_at->format('d-m-Y h:i A') }}.
                        @else
                            Opens WhatsApp with the message to {{ $order->customer->name ?? 'the customer' }} ({{ $order->customer->phone ?? 'no number' }}). Check it and tap send.
                        @endif
                    </div>
                </div>
                <a href="{{ route($rp . 'whatsapp.ready', $order->id) }}" target="_blank" rel="noopener" onclick="setTimeout(() => location.reload(), 1500)"
                   class="bg-[#25D366] hover:bg-[#1ebe5b] text-white font-extrabold px-4 py-2 rounded-lg">💬 {{ $order->ready_notified_at ? 'Send again' : 'Send on WhatsApp' }}</a>
            </div>
        @endif

        @if($order->status === 'delivered')
            {{-- Thank the customer: opens WhatsApp with the note ready to send --}}
            <div class="bg-emerald-50 rounded-xl border-2 border-emerald-300 p-4 flex flex-wrap items-center gap-3 text-sm" id="thanks">
                <div class="flex-1 min-w-[14rem]">
                    <div class="font-bold text-emerald-900">🙏 Order delivered — thank the customer</div>
                    <div class="text-xs text-emerald-800">
                        @if($order->thanked_at)
                            Thank you note opened in WhatsApp {{ $order->thanked_at->format('d-m-Y h:i A') }}.
                        @else
                            Opens WhatsApp with the note to {{ $order->customer->name ?? 'the customer' }} ({{ $order->customer->phone ?? 'no number' }}). Check it and tap send.
                        @endif
                    </div>
                </div>
                <a href="{{ route($rp . 'whatsapp.thanks', $order->id) }}" target="_blank" rel="noopener" onclick="setTimeout(() => location.reload(), 1500)"
                   class="bg-[#25D366] hover:bg-[#1ebe5b] text-white font-extrabold px-4 py-2 rounded-lg">💬 {{ $order->thanked_at ? 'Send again' : 'Send thank you' }}</a>
            </div>
        @endif

        @if($order->rateOnDelivery() && $order->isOpen())
            <form action="{{ route($rp . 'fixrate', $order->id) }}" method="POST" class="bg-amber-50 rounded-xl border border-amber-300 p-4 flex flex-wrap items-center gap-3 text-sm">
                @csrf
                <div class="flex-1 min-w-[14rem]">
                    <div class="font-bold text-amber-900">📅 Customer pays the rate on delivery day</div>
                    <div class="text-xs text-amber-800">Today's {{ $order->metal_type }} {{ $order->purity }} rate is ₹{{ $inr($todayRate) }}/g. If the customer wants to fix the rate now:</div>
                </div>
                <input type="number" step="0.01" min="0.01" name="fix_rate" value="{{ old('fix_rate', $todayRate ?: '') }}" required class="w-32 bg-white border border-amber-300 rounded-lg px-3 py-2 font-bold">
                <button onclick="return confirm('Fix the rate for {{ $order->order_no }}? It will not change after this.')" class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold px-4 py-2 rounded-lg">🔒 Fix rate now</button>
                @error('fix_rate')<div class="w-full text-rose-700 text-xs font-semibold">{{ $message }}</div>@enderror
            </form>
        @endif

        @include('orders._karigar')
        @include('orders._hallmark')

        <!-- Photos -->
        <div class="bg-white rounded-xl border border-slate-200 p-5" x-data="{ big: null }">
            <h2 class="font-bold text-slate-800 mb-3">Photos</h2>
            <div class="flex flex-wrap gap-3">
                @foreach((array) $order->photos as $i => $p)
                    <img src="{{ route($rp . 'photo', [$order->id, $i]) }}" @click="big = $el.src" class="w-32 h-32 object-cover rounded-lg border border-slate-200 cursor-zoom-in" alt="Design photo {{ $i + 1 }}">
                @endforeach
                <form action="{{ route($rp . 'photos', $order->id) }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <label class="w-32 h-32 rounded-lg border-2 border-dashed border-slate-300 hover:border-amber-400 flex flex-col items-center justify-center cursor-pointer text-slate-500 text-xs">
                        <span class="text-2xl">📷</span>Add photo
                        <input type="file" name="photos[]" accept="image/*" multiple class="hidden" onchange="this.form.submit()">
                    </label>
                </form>
            </div>
            <div x-show="big" x-cloak @click="big = null" @keydown.escape.window="big = null" class="fixed inset-0 z-50 bg-black/80 flex items-center justify-center p-6 cursor-zoom-out">
                <img :src="big" class="max-w-full max-h-full rounded-lg shadow-2xl" alt="">
            </div>
        </div>

        <!-- Payments -->
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="font-bold text-slate-800 mb-3">Advance receipts</h2>
            <table class="w-full text-sm">
                <thead class="text-xs uppercase text-slate-500"><tr><th class="text-left py-1">Receipt</th><th class="text-left">Date</th><th class="text-left">Mode</th><th class="text-right">Amount</th><th></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($order->payments as $p)
                        <tr>
                            <td class="py-1.5 font-mono">{{ $p->receipt_no }}</td>
                            <td>{{ $p->paid_at->format($order->booked_on?->eq($p->paid_at) ? 'd-m-Y' : 'd-m-Y h:i A') }}</td>
                            <td>{{ $methods[$p->method] ?? $p->method }}{{ $p->reference ? ' · ' . $p->reference : '' }}
                                @if($p->isOldMetal())<div class="text-[11px] text-amber-800">{{ $p->oldMetalLine() }}</div>@endif</td>
                            <td class="text-right font-semibold">₹{{ $inr($p->amount, 2) }}</td>
                            <td class="text-right whitespace-nowrap">@if($order->isOpen())<a href="{{ route($rp . 'payments.edit', [$order->id, $p->id]) }}" class="text-amber-700 hover:underline text-xs mr-2">✏️ Edit</a>@endif @if($order->bookingAdvance()?->id === $p->id)<a href="{{ route($rp . 'receipt', $order->id) }}" class="text-indigo-600 hover:underline text-xs">🖨️ A5 confirmation</a>@else<a href="{{ route($rp . 'receipt', [$order->id, 'payment' => $p->id]) }}" class="text-indigo-600 hover:underline text-xs">🖨️ Thermal</a>@endif
                                @if($order->isOpen())
                                    <form action="{{ route($rp . 'payments.destroy', [$order->id, $p->id]) }}" method="POST" class="inline ml-2" onsubmit="return confirm('Delete advance receipt {{ $p->receipt_no }} of ₹{{ $inr($p->amount, 2) }}? This cannot be undone.')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="text-rose-700 hover:underline text-xs">🗑️ Delete</button>
                                    </form>
                                @endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-3 text-slate-500">No advance received yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="space-y-4">
        @if($order->isOpen())
            <!-- More advance -->
            <form action="{{ route($rp . 'pay', $order->id) }}" method="POST" x-data="advanceForm()" class="bg-white rounded-xl border border-slate-200 p-5 space-y-3">
                @csrf
                <h2 class="font-bold text-slate-800">Receive more advance</h2>
                <div class="grid grid-cols-2 gap-2">
                    <input type="number" step="1" min="1" name="amount" placeholder="₹" :required="method !== 'old_metal'" :readonly="method === 'old_metal'"
                           :value="method === 'old_metal' ? omValue() : null" :class="method === 'old_metal' ? 'bg-slate-100' : 'bg-white'"
                           class="border-2 border-emerald-300 rounded-lg px-3 py-2 text-lg font-extrabold">
                    <select name="method" x-model="method" class="bg-white border border-slate-300 rounded-lg px-3 py-2">@foreach($methods as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select>
                </div>
                @include('orders._old_metal')
                @if($errors->has('om_weight') || $errors->has('om_purity') || $errors->has('om_rate'))
                    <div class="text-xs font-semibold text-rose-700">{{ $errors->first('om_weight') ?: ($errors->first('om_purity') ?: $errors->first('om_rate')) }}</div>
                @endif
                <input type="text" name="reference" placeholder="Reference (optional)" class="w-full bg-white border border-slate-300 rounded-lg px-3 py-2">
                <button class="w-full bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-2.5 rounded-lg">Receive &amp; print receipt</button>
            </form>

            <!-- Status -->
            <form action="{{ route($rp . 'status', $order->id) }}" method="POST" class="bg-white rounded-xl border border-slate-200 p-5">
                @csrf
                <h2 class="font-bold text-slate-800 mb-2">Work status</h2>
                <div class="flex flex-wrap gap-2">
                    @foreach(['pending_approval' => 'Booked', 'in_production' => 'With karigar', 'at_hallmark' => 'At hallmark', 'ready' => 'Ready'] as $k => $label)
                        <button name="status" value="{{ $k }}" class="px-3 py-1.5 rounded-lg border text-xs font-semibold {{ $order->status === $k ? 'bg-amber-500 border-amber-500 text-slate-950' : 'border-slate-300 hover:bg-slate-50' }}">{{ $label }}</button>
                    @endforeach
                    <button name="status" value="cancelled" onclick="return confirm('Cancel order {{ $order->order_no }}? Refund any advance by hand.')" class="px-3 py-1.5 rounded-lg border border-rose-300 text-rose-700 text-xs font-semibold hover:bg-rose-50">Cancel order</button>
                </div>
            </form>

            <!-- Deliver & bill -->
            <form action="{{ route($rp . 'deliver', $order->id) }}" method="POST" x-data="deliverForm()" class="bg-white rounded-xl border-2 border-indigo-200 p-5 space-y-3">
                @csrf
                <h2 class="font-bold text-slate-800">Deliver &amp; make final bill</h2>
                <div class="inline-flex rounded-xl bg-slate-100 p-1 w-full">
                    <label class="flex-1 text-center py-2 rounded-lg cursor-pointer" :class="bill === 'gst' ? 'bg-emerald-600 text-white font-extrabold shadow' : 'text-slate-600'">
                        <input type="radio" name="bill_type" value="gst" x-model="bill" class="hidden"> With GST (3%)
                    </label>
                    <label class="flex-1 text-center py-2 rounded-lg cursor-pointer" :class="bill === 'nongst' ? 'bg-rose-600 text-white font-extrabold shadow' : 'text-slate-600'">
                        <input type="radio" name="bill_type" value="nongst" x-model="bill" class="hidden"> Without GST
                    </label>
                </div>
                <p x-show="bill === 'nongst'" class="text-[11px] text-rose-700 font-semibold">Estimate (no GST).</p>

                <div class="space-y-2">
                    <template x-for="(ln, i) in lines" :key="i">
                        <div>
                            <div class="text-xs font-bold text-slate-800" x-text="(lines.length > 1 ? (i + 1) + '. ' : '') + ln.name"></div>
                            <div class="mt-0.5 grid grid-cols-2 gap-2">
                                <label class="block"><span class="text-[11px] font-semibold text-slate-600">Gross wt (g) *</span>
                                    <input type="number" step="0.001" min="0" :name="'lines[' + i + '][weight]'" x-model.number="ln.weight" required class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5"></label>
                                <label class="block"><span class="text-[11px] font-semibold text-slate-600">Less stone (g)</span>
                                    <input type="number" step="0.001" min="0" :name="'lines[' + i + '][stone]'" x-model.number="ln.stone" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5"></label>
                            </div>
                        </div>
                    </template>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div class="block col-span-2"><span class="text-[11px] font-semibold text-slate-600">Wastage <span class="font-normal text-slate-400">— whole order</span></span>
                        <div class="mt-0.5 flex">
                            <select name="wastage_type" x-model="wType" class="shrink-0 bg-slate-50 border border-r-0 border-slate-300 rounded-l-lg px-1 py-1.5 text-xs font-semibold"><option value="pct">%</option><option value="fixed">Fixed g</option></select>
                            <input x-show="wType === 'pct'" type="number" step="0.01" min="0" name="wastage_pct" x-model.number="wastage" :disabled="wType !== 'pct'" placeholder="%" class="w-full min-w-0 bg-white border border-slate-300 rounded-r-lg px-2 py-1.5">
                            <input x-show="wType === 'fixed'" type="number" step="0.001" min="0" name="wastage_g" x-model.number="wastageG" :disabled="wType !== 'fixed'" placeholder="grams" class="w-full min-w-0 bg-white border border-slate-300 rounded-r-lg px-2 py-1.5">
                        </div></div>
                    <label class="block"><span class="text-[11px] font-semibold text-slate-600">Rate / g *</span>
                        <input type="number" step="0.01" min="0" name="rate" x-model.number="rate" required class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5"></label>
                    <label class="block"><span class="text-[11px] font-semibold text-slate-600">Making</span>
                        <select name="mc_type" x-model="mcType" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5"><option value="per_gram">per gram</option><option value="fixed">fixed ₹</option></select></label>
                    <label class="block"><span class="text-[11px] font-semibold text-slate-600">Making value</span>
                        <input type="number" step="0.01" min="0" name="mc_value" x-model.number="mc" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5"></label>
                    <label class="block"><span class="text-[11px] font-semibold text-slate-600">Discount ₹</span>
                        <input type="number" step="0.01" min="0" name="discount_amount" x-model.number="discount" placeholder="0" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5"></label>
                </div>

                <div class="rounded-lg bg-slate-50 border border-slate-200 p-3 space-y-0.5">
                    <div class="flex justify-between"><span>Net wt</span><span x-text="net().toFixed(3) + ' g'"></span></div>
                    <div class="flex justify-between" x-show="wastageWt() > 0"><span x-text="wType === 'fixed' ? 'Wastage (fixed)' : 'Wastage ' + (wastage || 0) + '%'"></span><span x-text="wastageWt().toFixed(3) + ' g'"></span></div>
                    <div class="flex justify-between"><span>Metal + wastage + making</span><span x-text="'₹' + fmt(beforeDiscount())"></span></div>
                    <div class="flex justify-between text-emerald-700" x-show="disc() > 0"><span>Less discount</span><span x-text="'− ₹' + fmt(disc())"></span></div>
                    <div class="flex justify-between" x-show="bill === 'gst'"><span>GST 3%</span><span x-text="'₹' + fmt(gst())"></span></div>
                    <div class="flex justify-between font-bold"><span>Bill total</span><span x-text="'₹' + fmt(total())"></span></div>
                    <div class="flex justify-between text-emerald-700"><span>Less advance</span><span>− ₹{{ $inr($advance, 2) }}</span></div>
                    <div class="flex justify-between text-lg font-extrabold text-rose-700 border-t border-slate-200 pt-1"><span>Balance to pay</span><span x-text="'₹' + fmt(balance())"></span></div>
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <label class="block"><span class="text-[11px] font-semibold text-slate-600">Paid now ₹</span>
                        <input type="number" step="0.01" min="0" name="paid_amount" x-model.number="paid" @input="paidTyped = true" class="mt-0.5 w-full bg-white border-2 border-emerald-300 rounded-lg px-2 py-1.5 font-bold"></label>
                    <label class="block"><span class="text-[11px] font-semibold text-slate-600">Mode</span>
                        <select name="method" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5">@foreach(collect($methods)->except('old_metal') as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></label>
                </div>
                <input type="text" name="reference" placeholder="Reference (optional)" class="w-full bg-white border border-slate-300 rounded-lg px-3 py-2">
                <button name="print_only" value="1" class="w-full bg-white hover:bg-slate-50 border-2 border-slate-800 text-slate-900 font-extrabold py-2.5 rounded-xl">🖨️ Print only — deliver later</button>
                <p class="text-[11px] text-slate-500">Prints the amount to pay. The order stays open and no bill or payment is saved.
                    @if($draft)
                        Last printed {{ \Illuminate\Support\Carbon::parse($draft['date'])->format('d-m-Y') }} · <a href="{{ route($rp . 'finalprint', $order->id) }}" class="text-indigo-700 font-semibold hover:underline">open again</a>
                    @endif
                </p>
                <button class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-extrabold py-3 rounded-xl" onclick="return confirm('Make the final bill and mark the order delivered?')">Deliver &amp; print bill</button>
            </form>
        @else
            <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-2">
                <h2 class="font-bold text-slate-800">{{ $order->status === 'delivered' ? 'Delivered' : 'Cancelled' }}</h2>
                @if($order->delivered_at)<div class="text-slate-600">on {{ $order->delivered_at->format('d-m-Y h:i A') }}</div>@endif
                @if($order->invoice)
                    @php($printRoute = $privateBooks ? 'nongst.invoice.print' : 'quick.print')
                    <div>Bill <b class="font-mono">{{ $order->invoice->invoice_no }}</b> · ₹{{ $inr($order->invoice->grand_total, 2) }} {{ $order->invoice->is_gst ? '(GST)' : '(non-GST)' }}</div>
                    <a href="{{ route($printRoute, $order->invoice->id) }}" class="inline-block bg-slate-800 text-white px-4 py-2 rounded-lg font-semibold">🖨️ Print bill</a>
                @endif
            </div>
        @endif

        @if($order->status !== 'delivered')
            <form action="{{ route($rp . 'destroy', $order->id) }}" method="POST" onsubmit="return confirm('Delete order {{ $order->order_no }} with its photos and advance receipts?')" class="text-right">
                @csrf @method('DELETE')
                <button class="text-rose-600 hover:underline text-xs">Delete order</button>
            </form>
        @endif
    </div>
</div>

<script>
    function deliverForm() {
        const advance = {{ $advance }};
        return {
            bill: @json(old('bill_type', $fin['bill_type'] ?? 'gst')),
            lines: @json($deliverLines),
            wType: @json(old('wastage_type', $fin['wastage_type'] ?? ($order->wastage_type ?: 'pct'))),
            wastage: @json($num('wastage_pct', (float) $order->wastage_pct ?: null)),
            wastageG: @json($num('wastage_g', (float) $order->wastage_g ?: null)),
            // Delivery-day-rate orders are billed at today's rate
            rate: @json(old('rate') !== null ? (float) old('rate') : (!empty($fin['rate']) && (!$order->rateOnDelivery() || $draft['date'] === today()->toDateString()) ? (float) $fin['rate'] : ($order->rateOnDelivery() ? ($todayRate ?: null) : ((float) $order->locked_rate ?: ($todayRate ?: null))))),
            mcType: @json(old('mc_type', $fin['mc_type'] ?? ($order->making_charge_type ?: 'per_gram'))),
            mc: @json($num('mc_value', (float) $order->making_charge ?: null)),
            discount: @json($num('discount_amount', null)),
            paid: @json(old('paid_amount') !== null ? (float) old('paid_amount') : null),
            paidTyped: @json(old('paid_amount') !== null),
            init() { this.$watch(() => this.balance(), v => { if (!this.paidTyped) this.paid = v; }); if (!this.paidTyped) this.paid = this.balance(); },
            net() { return this.lines.reduce((t, l) => t + Math.max(0, (+l.weight || 0) - (+l.stone || 0)), 0); },
            wastageWt() {
                return this.wType === 'fixed'
                    ? Math.round((+this.wastageG || 0) * 1000) / 1000
                    : this.lines.reduce((t, l) => t + Math.round(Math.max(0, (+l.weight || 0) - (+l.stone || 0)) * (+this.wastage || 0) / 100 * 1000) / 1000, 0);
            },
            disc() { return Math.max(0, +this.discount || 0); },
            taxable() { return Math.max(0, Math.round((this.beforeDiscount() - this.disc()) * 100) / 100); },
            beforeDiscount() {
                const net = this.net(), rate = +this.rate || 0;
                const wastageWt = this.wastageWt();
                const making = this.mcType === 'fixed' ? (+this.mc || 0) : net * (+this.mc || 0);
                return Math.round((net * rate + wastageWt * rate + making) * 100) / 100;
            },
            gst() { return this.bill === 'gst' ? Math.round(this.taxable() * 0.03 * 100) / 100 : 0; },
            total() { return Math.round(this.taxable() + this.gst()); },
            balance() { return Math.max(0, this.total() - advance); },
            fmt(v) { return (+v).toLocaleString('en-IN', { maximumFractionDigits: 2 }); },
        };
    }

    function advanceForm() {
        const pure = @json($pureRates);
        return {
            method: 'cash',
            om: { metal: @json($order->metal_type), weight: null, purity: null,
                  calc: @json($order->orderPurityPct()), rate: @json($orderRate ?: null) },
            pureRate(m) { return pure[m] || 0; },
            orderMetal() { return @json($order->metal_type); },
            orderTouch() { return @json($order->orderPurityPct()); },
            orderRate() { return @json($orderRate); },
            orderPurityName() { return @json($order->purity); },
            omFine() { return +((+this.om.weight || 0) * (+this.om.purity || 0) / 100).toFixed(3); },
            // Old metal matched to the order's purity (e.g. 67% → grams of 22K at 91.6); the match % is editable
            omCredited() { const m = +this.om.calc || 100; return +((+this.om.weight || 0) * (+this.om.purity || 0) / m).toFixed(3); },
            omValue() { return Math.round(this.omCredited() * (+this.om.rate || 0)); },
            omUnit() { return this.om.metal === this.orderMetal() ? this.orderPurityName() : (this.om.metal === 'Gold' ? '24K fine' : '999 fine'); },
            omSetMetal(m) {
                if (m === this.orderMetal()) { this.om.calc = this.orderTouch(); this.om.rate = this.orderRate() || null; }
                else { this.om.calc = 100; this.om.rate = this.pureRate(m) || null; }
            },
        };
    }
</script>
@endsection
