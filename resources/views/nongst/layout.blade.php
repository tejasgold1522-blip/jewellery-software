<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>Private Books — {{ $businessName }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50 text-slate-800 antialiased nongst-mode">
<div class="nongst-banner no-print">🔒 NON-GST VIEW</div>
<div class="min-h-screen flex flex-col">
    <header class="no-print bg-indigo-950 text-indigo-100 px-6 py-3 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <div class="w-8 h-8 rounded-lg bg-indigo-500 flex items-center justify-center text-white font-bold">🔒</div>
            <div>
                <div class="font-bold text-white">Private Books</div>
                <div class="text-[11px] text-indigo-300 uppercase tracking-wider">{{ $businessName }} · GST + Non-GST</div>
            </div>
        </div>
        <nav class="flex flex-wrap items-center gap-1 text-sm">
            <a href="{{ route('nongst.dashboard', ['tab' => 'nongst']) }}" class="px-3 py-1.5 rounded-lg {{ request()->routeIs('nongst.dashboard') ? 'bg-indigo-800 text-white' : 'hover:bg-indigo-900' }}">Overview</a>
            <a href="{{ route('nongst.heatmap') }}" class="px-3 py-1.5 rounded-lg {{ request()->routeIs('nongst.heatmap') ? 'bg-indigo-800 text-white' : 'hover:bg-indigo-900' }}">Sales Heatmap</a>
            <a href="{{ route('nongst.pos') }}" class="px-3 py-1.5 rounded-lg {{ request()->routeIs('nongst.pos') ? 'bg-indigo-800 text-white' : 'hover:bg-indigo-900' }}">+ Non-GST Bill</a>
            <a href="{{ route('nongst.generator.index') }}" class="px-3 py-1.5 rounded-lg {{ request()->routeIs('nongst.generator.*') ? 'bg-indigo-800 text-white' : 'hover:bg-indigo-900' }}">Bill Generator</a>
            <a href="{{ route('nongst.bullion.index') }}" class="px-3 py-1.5 rounded-lg {{ request()->routeIs('nongst.bullion.*') ? 'bg-indigo-800 text-white' : 'hover:bg-indigo-900' }}">Bullion</a>
            <a href="{{ route('nongst.purchases.index') }}" class="px-3 py-1.5 rounded-lg {{ request()->routeIs('nongst.purchases.*') ? 'bg-indigo-800 text-white' : 'hover:bg-indigo-900' }}">Purchases</a>
            <a href="{{ route('nongst.orders.index') }}" class="px-3 py-1.5 rounded-lg {{ request()->routeIs('nongst.orders.*') ? 'bg-indigo-800 text-white' : 'hover:bg-indigo-900' }}">Custom Orders</a>
            <a href="{{ route('nongst.data') }}" class="px-3 py-1.5 rounded-lg {{ request()->routeIs('nongst.data*') ? 'bg-indigo-800 text-white' : 'hover:bg-indigo-900' }}">Backup &amp; Delete</a>
            <a href="{{ route('nongst.password') }}" class="px-3 py-1.5 rounded-lg {{ request()->routeIs('nongst.password') ? 'bg-indigo-800 text-white' : 'hover:bg-indigo-900' }}">Password</a>
            <form action="{{ route('nongst.logout') }}" method="POST">
                @csrf
                <button class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white font-medium">Lock</button>
            </form>
        </nav>
    </header>

    <div class="px-6 pt-4 no-print">
        <h1 class="text-lg font-semibold text-slate-800 mb-2">@yield('header', 'Private Books')</h1>
        @if(session('success'))
            <div class="mb-3 bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-2.5 rounded-lg text-sm">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div class="mb-3 bg-rose-50 border border-rose-200 text-rose-800 px-4 py-2.5 rounded-lg text-sm">
                <ul class="list-disc list-inside">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>

    <main class="flex-1 px-6 pb-8 pt-2">
        @yield('content')
    </main>
</div>
@stack('scripts')
</body>
</html>
