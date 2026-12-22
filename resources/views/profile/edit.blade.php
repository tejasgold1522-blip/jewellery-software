@extends('layouts.app')

@section('header', 'My Profile')
@section('title', 'My Profile')

@section('content')
@php($input = 'mt-1 w-full bg-white border border-slate-300 rounded-lg px-3 py-2')
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5 text-sm max-w-5xl items-start">
    <form action="{{ route('profile.update') }}" method="POST" class="bg-white rounded-xl border border-slate-200 p-5 space-y-3"
          x-data="{ email: @js(old('email', $user->email)), saved: @js($user->email) }">
        @csrf @method('PUT')
        <h2 class="font-bold text-slate-800">My details</h2>
        <label class="block"><span class="text-xs font-semibold text-slate-600">Name *</span>
            <input type="text" name="name" value="{{ old('name', $user->name) }}" required maxlength="120" autocomplete="name" class="{{ $input }}"></label>
        <label class="block"><span class="text-xs font-semibold text-slate-600">Mobile</span>
            <input type="tel" name="phone" value="{{ old('phone', $user->phone) }}" maxlength="30" autocomplete="tel" class="{{ $input }}"></label>
        <label class="block"><span class="text-xs font-semibold text-slate-600">Email * <span class="font-normal text-slate-400">— you sign in with this</span></span>
            <input type="email" name="email" x-model="email" required maxlength="190" autocomplete="username" class="{{ $input }}"></label>
        <label class="block" x-show="email.trim().toLowerCase() !== saved.toLowerCase()" x-cloak>
            <span class="text-xs font-semibold text-slate-600">Current password <span class="font-normal text-slate-400">— needed to change the email</span></span>
            <input type="password" name="email_password" autocomplete="current-password" class="{{ $input }}"></label>
        <dl class="grid grid-cols-3 gap-2 rounded-lg bg-slate-50 border border-slate-200 p-3 text-xs">
            <div><dt class="text-slate-500">Role</dt><dd class="font-semibold">{{ ucwords(str_replace('_', ' ', $user->role)) }}</dd></div>
            <div><dt class="text-slate-500">Branch</dt><dd class="font-semibold">{{ $user->branch->name ?? '—' }}</dd></div>
            <div><dt class="text-slate-500">Employee code</dt><dd class="font-semibold">{{ $user->employee_code ?: '—' }}</dd></div>
        </dl>
        <button class="w-full bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-2.5 rounded-lg">Save details</button>
    </form>

    <div class="space-y-5">
        <form action="{{ route('profile.password') }}" method="POST" class="bg-white rounded-xl border border-slate-200 p-5 space-y-3">
            @csrf @method('PUT')
            <h2 class="font-bold text-slate-800">Change password</h2>
            <label class="block"><span class="text-xs font-semibold text-slate-600">Current password *</span>
                <input type="password" name="current_password" required autocomplete="current-password" class="{{ $input }}"></label>
            <label class="block"><span class="text-xs font-semibold text-slate-600">New password * <span class="font-normal text-slate-400">— at least 8 characters</span></span>
                <input type="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password" class="{{ $input }}"></label>
            <label class="block"><span class="text-xs font-semibold text-slate-600">Type the new password again *</span>
                <input type="password" name="password_confirmation" required minlength="8" maxlength="72" autocomplete="new-password" class="{{ $input }}"></label>
            <p class="text-[11px] text-slate-500">You stay signed in here; other devices are signed out.</p>
            <button class="w-full bg-slate-800 hover:bg-slate-900 text-white font-bold py-2.5 rounded-lg">Change password</button>
        </form>

        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="font-bold text-slate-800 mb-2">Recent sign-ins</h2>
            @forelse($logins as $l)
                <div class="flex justify-between border-t border-slate-100 py-1.5 text-xs"><span>{{ $l->logged_in_at->format('d-m-Y h:i A') }}</span><span class="text-slate-500">{{ $l->ip_address }}</span></div>
            @empty
                <div class="text-xs text-slate-500">None recorded yet.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
