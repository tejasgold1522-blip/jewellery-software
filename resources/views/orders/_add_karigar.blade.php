{{-- Quick "add karigar": name, mobile and type of work only. Needs $karigarRoute (POST route name). --}}
@php($works = $works ?? \App\Http\Controllers\CustomOrderController::KARIGAR_WORKS)
<div class="bg-white rounded-xl border-2 border-amber-200 p-4">
    <h2 class="text-sm font-bold text-slate-800 mb-2">🔨 Add karigar</h2>
    @if($errors->karigar->any())
        <div class="mb-2 text-xs font-semibold text-rose-700">{{ $errors->karigar->first() }}</div>
    @endif
    <form action="{{ route($karigarRoute) }}" method="POST" class="grid grid-cols-1 sm:grid-cols-4 gap-2 text-sm">
        @csrf
        <input type="text" name="name" value="{{ old('name') }}" required maxlength="120" placeholder="Karigar name" class="bg-white border border-slate-300 rounded-lg px-3 py-2">
        <input type="tel" name="phone" value="{{ old('phone') }}" required inputmode="numeric" pattern="[6-9][0-9]{9}" maxlength="10" placeholder="Mobile number" title="10-digit mobile number" class="bg-white border border-slate-300 rounded-lg px-3 py-2">
        <input type="text" name="specialization" value="{{ old('specialization') }}" list="karigar-works" maxlength="120" placeholder="Work (e.g. Stone setting)" class="bg-white border border-slate-300 rounded-lg px-3 py-2">
        <button class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-4 py-2 rounded-lg">Add karigar</button>
    </form>
    <datalist id="karigar-works">@foreach($works as $w)<option value="{{ $w }}">@endforeach</datalist>
</div>
