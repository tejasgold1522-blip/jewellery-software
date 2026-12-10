@extends('layouts.app')

@section('header', 'Multi-Branch Showroom Management')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="bg-white rounded-xl border border-slate-200 p-5 h-fit">
        <h2 class="text-base font-semibold text-slate-800 mb-3">Register New Showroom</h2>
        <form action="{{ route('admin.branches.store') }}" method="POST" class="space-y-2.5 text-xs">
            @csrf
            <input type="text" name="name" required placeholder="Showroom Name" class="w-full border border-slate-300 rounded-lg px-3 py-2">
            <div class="grid grid-cols-2 gap-2">
                <input type="text" name="code" required placeholder="Code (e.g. DEL-CP)" class="border border-slate-300 rounded-lg px-2.5 py-2">
                <input type="text" name="phone" placeholder="Phone" class="border border-slate-300 rounded-lg px-2.5 py-2">
            </div>
            <div class="grid grid-cols-2 gap-2">
                <input type="text" name="city" placeholder="City" class="border border-slate-300 rounded-lg px-2.5 py-2">
                <input type="text" name="state" value="Maharashtra" placeholder="State" class="border border-slate-300 rounded-lg px-2.5 py-2">
            </div>
            <input type="text" name="gstin" placeholder="Branch GSTIN" class="w-full border border-slate-300 rounded-lg px-3 py-2">
            <textarea name="address" rows="2" placeholder="Address..." class="w-full border border-slate-300 rounded-lg px-3 py-2"></textarea>
            <button class="w-full bg-amber-600 text-white font-semibold py-2 rounded-lg">Add Branch</button>
        </form>
    </div>

    <div class="lg:col-span-2 space-y-4">
        @error('branch')<div class="bg-rose-50 border border-rose-200 text-rose-800 rounded-lg px-4 py-2 text-sm">{{ $message }}</div>@enderror
        <p class="text-xs text-slate-500">The head office is used for staff without a branch of their own. Each branch's name, address, phone and GSTIN print on its invoices.</p>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach($branches as $b)
                @php($editOpen = (int) session('editing') === $b->id || (int) old('_branch') === $b->id)
                <div class="bg-white rounded-xl border p-5 {{ $b->is_head_office ? 'border-amber-300 ring-1 ring-amber-200' : 'border-slate-200' }} {{ $b->is_active ? '' : 'opacity-70' }}" x-data="{ edit: {{ $editOpen ? 'true' : 'false' }} }">
                    <div class="flex justify-between items-start gap-2">
                        <div>
                            <div class="font-bold text-slate-900">{{ $b->name }}</div>
                            <div class="text-xs text-slate-500">{{ $b->code }} · {{ $b->city }}{{ $b->city && $b->state ? ', ' : '' }}{{ $b->state }}</div>
                            @if($b->gstin)<div class="text-[11px] text-slate-500">GSTIN {{ $b->gstin }}</div>@endif
                        </div>
                        <div class="flex flex-wrap items-center justify-end gap-2">
                            @if($b->is_head_office)
                                <span class="px-2 py-0.5 text-[10px] rounded-full bg-amber-100 text-amber-800 font-bold">HEAD OFFICE</span>
                            @endif
                            @unless($b->is_active)
                                <span class="px-2 py-0.5 text-[10px] rounded-full bg-slate-200 text-slate-600 font-bold">INACTIVE</span>
                            @endunless
                            <button type="button" @click="edit = !edit" class="text-[11px] font-semibold text-indigo-600 hover:underline" x-text="edit ? 'Close' : '✏️ Edit'"></button>
                            @unless($b->is_head_office)
                                <form action="{{ route('admin.branches.destroy', $b) }}" method="POST" class="inline" onsubmit="return confirm('Delete branch {{ $b->name }}?');">
                                    @csrf
                                    @method('DELETE')
                                    <button class="text-[11px] text-rose-600 hover:underline">Delete</button>
                                </form>
                            @endunless
                        </div>
                    </div>

                    @unless($b->is_head_office)
                        <form action="{{ route('admin.branches.headoffice', $b) }}" method="POST" class="mt-2" onsubmit="return confirm('Make {{ $b->name }} the head office?');">
                            @csrf
                            <button class="text-[11px] font-semibold px-2.5 py-1 rounded-lg border border-amber-300 text-amber-800 hover:bg-amber-50">★ Make head office</button>
                        </form>
                    @endunless

                    <form x-show="edit" x-cloak action="{{ route('admin.branches.update', $b) }}" method="POST" class="mt-3 pt-3 border-t border-slate-100 space-y-2 text-xs">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="_branch" value="{{ $b->id }}">
                        @php($v = fn ($f) => (int) old('_branch') === $b->id ? old($f) : $b->{$f})
                        <label class="block"><span class="text-slate-500">Showroom name</span>
                            <input type="text" name="name" required value="{{ $v('name') }}" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2.5 py-1.5"></label>
                        <div class="grid grid-cols-2 gap-2">
                            <label class="block"><span class="text-slate-500">Code</span>
                                <input type="text" name="code" required value="{{ $v('code') }}" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2.5 py-1.5"></label>
                            <label class="block"><span class="text-slate-500">Phone</span>
                                <input type="text" name="phone" value="{{ $v('phone') }}" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2.5 py-1.5"></label>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <label class="block"><span class="text-slate-500">City</span>
                                <input type="text" name="city" value="{{ $v('city') }}" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2.5 py-1.5"></label>
                            <label class="block"><span class="text-slate-500">State</span>
                                <input type="text" name="state" value="{{ $v('state') }}" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2.5 py-1.5"></label>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <label class="block"><span class="text-slate-500">GSTIN</span>
                                <input type="text" name="gstin" value="{{ $v('gstin') }}" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2.5 py-1.5 uppercase"></label>
                            <label class="block"><span class="text-slate-500">Email</span>
                                <input type="email" name="email" value="{{ $v('email') }}" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2.5 py-1.5"></label>
                        </div>
                        <label class="block"><span class="text-slate-500">Address (printed on invoices)</span>
                            <textarea name="address" rows="2" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg px-2.5 py-1.5">{{ $v('address') }}</textarea></label>
                        <div class="flex flex-wrap gap-4">
                            <label class="inline-flex items-center gap-1.5"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($b->is_active)> Active</label>
                            @unless($b->is_head_office)
                                <label class="inline-flex items-center gap-1.5"><input type="hidden" name="make_head_office" value="0"><input type="checkbox" name="make_head_office" value="1"> Make this the head office</label>
                            @endunless
                        </div>
                        <button class="w-full bg-slate-900 hover:bg-black text-white font-semibold py-2 rounded-lg">Save changes</button>
                    </form>

                    <div class="grid grid-cols-3 gap-2 mt-4 pt-3 border-t border-slate-100 text-xs">
                        <div><div class="text-slate-400">Sales</div><div class="font-bold">₹{{ number_format($b->total_sales ?? 0, 0) }}</div></div>
                        <div><div class="text-slate-400">Stock Wt</div><div class="font-bold">{{ number_format($b->total_net_weight ?? 0, 2) }}g</div></div>
                        <div><div class="text-slate-400">Staff</div><div class="font-bold">{{ $b->users_count }}</div></div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection

