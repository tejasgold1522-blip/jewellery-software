{{-- Old metal given as advance (any purity), matched to the order's purity.
     Needs Alpine scope: method, om {metal, weight, purity, calc, rate}, omSetMetal(m), omCredited(), omValue(), omUnit() --}}
<div x-show="method === 'old_metal'" x-cloak class="rounded-lg border-2 border-amber-300 bg-amber-50 p-3 space-y-2">
    <div class="text-xs font-bold text-amber-900">♻️ Old metal taken as advance</div>
    <div class="grid grid-cols-2 gap-2">
        <label class="block"><span class="text-[11px] font-semibold text-slate-600">Metal</span>
            <select name="om_metal" x-model="om.metal" @change="omSetMetal(om.metal)" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5">
                <option value="Gold">Gold</option><option value="Silver">Silver</option>
            </select></label>
        <label class="block"><span class="text-[11px] font-semibold text-slate-600">Weight (g)</span>
            <input type="number" step="0.001" min="0" name="om_weight" x-model.number="om.weight" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5"></label>
        <label class="block"><span class="text-[11px] font-semibold text-slate-600">Touch / purity %</span>
            <input type="number" step="0.01" min="0" max="100" name="om_purity" x-model.number="om.purity" placeholder="e.g. 67" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5"></label>
        <label class="block"><span class="text-[11px] font-semibold text-slate-600">Match to % <span class="font-normal text-slate-400" x-text="'(' + omUnit() + ') · not printed'"></span></span>
            <input type="number" step="0.01" min="0" max="100" name="om_calc" x-model.number="om.calc" class="mt-0.5 w-full bg-white border-2 border-amber-400 rounded-lg px-2 py-1.5 font-semibold"></label>
        <label class="block col-span-2"><span class="text-[11px] font-semibold text-slate-600">Rate / g <span x-text="'of ' + omUnit()"></span> ₹</span>
            <input type="number" step="0.01" min="0" name="om_rate" x-model.number="om.rate" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2 py-1.5"></label>
    </div>
    <div class="flex justify-between text-sm">
        <span>Taken as <b x-text="omCredited().toFixed(3) + ' g'"></b> <span x-text="omUnit()"></span></span>
        <span>Value <b class="text-emerald-700" x-text="'₹' + omValue().toLocaleString('en-IN')"></b></span>
    </div>
</div>
