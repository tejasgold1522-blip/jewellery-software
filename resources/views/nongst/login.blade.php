<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Private Books — Sign In</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-indigo-950 flex items-center justify-center p-4">
<div class="w-full max-w-sm bg-white rounded-2xl shadow-2xl overflow-hidden">
    <div class="bg-indigo-900 p-6 text-center">
        <div class="inline-flex w-12 h-12 rounded-xl bg-indigo-500 items-center justify-center text-2xl mb-2">🔒</div>
        <h1 class="text-xl font-bold text-white">Private Books</h1>
        <p class="text-xs text-indigo-300 mt-1">Separate login · not your staff password</p>
    </div>

    <div class="p-6">
        @if(session('status'))
            <div class="mb-4 bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm px-3 py-2 rounded-lg">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div class="mb-4 bg-rose-50 border border-rose-200 text-rose-700 text-sm px-3 py-2 rounded-lg">{{ $errors->first() }}</div>
        @endif

        <form action="{{ route('nongst.login.post') }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Username</label>
                <input type="text" name="username" value="{{ old('username') }}" required autofocus autocomplete="off" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Password</label>
                <input type="password" name="password" required autocomplete="off" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none">
            </div>
            <button class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-semibold py-2.5 rounded-lg text-sm">Unlock</button>
        </form>
    </div>
</div>
</body>
</html>
