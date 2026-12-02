@extends('nongst.layout')

@section('header', 'Change Panel Password')

@section('content')
<form action="{{ route('nongst.password.update') }}" method="POST" class="max-w-sm bg-white border border-slate-200 rounded-xl p-5 space-y-3 text-sm">
    @csrf
    <p class="text-xs text-slate-500">Signed in as <strong>{{ auth('nongst')->user()->username }}</strong>. Keep this different from every staff password.</p>
    <input type="password" name="current_password" required placeholder="Current password" class="w-full border border-slate-300 rounded-lg px-3 py-2">
    <input type="password" name="password" required minlength="8" placeholder="New password (min 8)" class="w-full border border-slate-300 rounded-lg px-3 py-2">
    <input type="password" name="password_confirmation" required minlength="8" placeholder="Confirm new password" class="w-full border border-slate-300 rounded-lg px-3 py-2">
    <button class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-semibold py-2 rounded-lg">Update Password</button>
</form>
@endsection
