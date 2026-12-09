@extends('nongst.layout')

@section('header', 'Backup & Delete — Non-GST Data')

@php($inr = fn ($v) => '₹' . \App\Support\Inr::format((float) $v, 2))

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
    @foreach([
        'bills' => ['title' => '🧾 Non-GST Bills', 'label' => 'non-GST bills', 'lines' => [
            'Bills' => number_format($stats['bills']['count']),
            'Bill value' => $inr($stats['bills']['total']),
            'Receipts' => number_format($stats['bills']['receipts']),
            'Period' => $stats['bills']['first'] ? \Carbon\Carbon::parse($stats['bills']['first'])->format('d-m-Y') . ' to ' . \Carbon\Carbon::parse($stats['bills']['last'])->format('d-m-Y') : '—',
        ], 'count' => $stats['bills']['count'] + $stats['bills']['receipts'],
           'note' => 'Deletes every non-GST bill (estimate) with its items, payments and old-metal lines, and all non-GST receipts. GST invoices are not touched.'],
        'bullion' => ['title' => '🪙 Non-GST Bullion', 'label' => 'non-GST bullion', 'lines' => [
            'Entries' => number_format($stats['bullion']['count']),
            'Vouchers' => number_format($stats['bullion']['vouchers']),
            'Period' => $stats['bullion']['first'] ? \Carbon\Carbon::parse($stats['bullion']['first'])->format('d-m-Y') . ' to ' . \Carbon\Carbon::parse($stats['bullion']['last'])->format('d-m-Y') : '—',
        ], 'count' => $stats['bullion']['count'],
           'note' => 'Deletes every bullion entry saved in the Non-GST book. GST bullion entries are not touched.'],
    ] as $what => $box)
        <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4" x-data="{ open: false }">
            <div class="flex items-center justify-between">
                <h2 class="font-bold text-slate-900">{{ $box['title'] }}</h2>
                <form action="{{ route('nongst.data.backup', $what) }}" method="POST">
                    @csrf
                    <button class="bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-sm px-4 py-2 rounded-lg">💾 Save backup</button>
                </form>
            </div>
            <dl class="grid grid-cols-2 gap-y-1 text-sm">
                @foreach($box['lines'] as $label => $value)
                    <dt class="text-slate-500">{{ $label }}</dt><dd class="text-right font-semibold">{{ $value }}</dd>
                @endforeach
            </dl>

            <div class="border-t border-slate-100 pt-3">
                <button type="button" @click="open = !open" @disabled($box['count'] === 0)
                        class="text-sm font-semibold text-rose-700 hover:underline disabled:text-slate-400 disabled:no-underline">🗑 Delete all {{ $box['label'] }}…</button>
                <form x-show="open" x-cloak action="{{ route('nongst.data.delete', $what) }}" method="POST" class="mt-3 space-y-2 rounded-lg border-2 border-rose-300 bg-rose-50 p-3 text-sm">
                    @csrf
                    <p class="text-rose-900">{{ $box['note'] }} A backup file is saved automatically first and listed below.</p>
                    <input type="password" name="password" required placeholder="Panel password" autocomplete="current-password" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                    <input type="text" name="confirm" required placeholder="Type DELETE to confirm" autocomplete="off" class="w-full border border-slate-300 rounded-lg px-3 py-2 font-mono">
                    <button class="w-full bg-rose-600 hover:bg-rose-700 text-white font-bold py-2 rounded-lg">Backup &amp; delete {{ number_format($box['count']) }} records</button>
                </form>
            </div>
        </div>
    @endforeach
</div>

<form action="{{ route('nongst.data.restore') }}" method="POST" enctype="multipart/form-data"
      onsubmit="this.querySelector('button').disabled = true"
      class="bg-white rounded-xl border-2 border-emerald-300 p-5 mt-5 space-y-3 text-sm">
    @csrf
    <div>
        <h2 class="font-bold text-slate-900">♻️ Restore from backup</h2>
        <p class="text-xs text-slate-500">To restore a backup saved on this computer, use its ♻️ Restore button below. Use this box for a file from a pen drive or another computer (bills or bullion). Records already in the books are skipped, so restoring the same file twice is safe. Parties that were removed are re-created by mobile number.</p>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
        <input type="file" name="backup" accept=".json,application/json" required class="md:col-span-2 border border-slate-300 rounded-lg px-3 py-1.5 bg-white">
        <input type="password" name="password" required placeholder="Panel password" autocomplete="current-password" class="border border-slate-300 rounded-lg px-3 py-2">
    </div>
    <button class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold px-5 py-2 rounded-lg">Restore</button>
</form>

<div class="bg-white rounded-xl border border-slate-200 p-5 mt-5">
    <h2 class="font-bold text-slate-900 mb-1">Backups on this computer</h2>
    <p class="text-xs text-slate-500 mb-3">
        Every backup (saved by you, or automatically before a delete) is kept here.
        @if($copyDir)
            A copy of each is also in <b class="font-mono">{{ $copyDir }}</b>. Open that folder in File Explorer to copy it to a pen drive.
        @endif
    </p>
    @forelse($files as $f)
        <div class="border-b border-slate-100 py-2 text-sm" x-data="{ restore: false }">
            <div class="flex flex-wrap justify-between items-center gap-2">
                <span class="font-mono">{{ $f['name'] }}</span>
                <span class="text-slate-500 text-xs">{{ date('d-m-Y h:i A', $f['time']) }} · {{ number_format($f['size'] / 1024, 1) }} KB</span>
                <span class="flex gap-3">
                    <a href="{{ route('nongst.data.file', $f['name']) }}" class="text-indigo-700 font-semibold hover:underline">Download</a>
                    <button type="button" @click="restore = !restore" class="text-emerald-700 font-semibold hover:underline">♻️ Restore</button>
                </span>
            </div>
            <form x-show="restore" x-cloak action="{{ route('nongst.data.restore.saved', $f['name']) }}" method="POST"
                  onsubmit="this.querySelector('button').disabled = true" class="mt-2 flex flex-wrap gap-2 items-center rounded-lg bg-emerald-50 border border-emerald-200 p-2">
                @csrf
                <span class="text-xs text-emerald-900">Put these records back (anything already present is skipped):</span>
                <input type="password" name="password" required placeholder="Panel password" autocomplete="current-password" class="border border-slate-300 rounded-lg px-2 py-1 text-sm">
                <button class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold px-4 py-1 rounded-lg text-sm">Restore now</button>
            </form>
        </div>
    @empty
        <div class="text-sm text-slate-500">None yet.</div>
    @endforelse
</div>

@if(session('auto_download'))
    {{-- Also try the normal browser download; the file is already saved either way --}}
    <iframe src="{{ route('nongst.data.file', session('auto_download')) }}" class="hidden" title="download"></iframe>
@endif
@endsection
