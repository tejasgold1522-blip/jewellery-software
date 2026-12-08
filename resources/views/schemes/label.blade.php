<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Barcode {{ $scheme->scheme_no }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: {{ $w }}mm {{ $h }}mm; margin: 0; }
        html, body { margin: 0; }
        /* One sticker: barcode + scheme number, nothing else */
        .label { width: {{ $w }}mm; height: {{ $h }}mm; box-sizing: border-box; padding: 1.5mm 2mm 1mm;
                 display: flex; flex-direction: column; align-items: center; justify-content: center; background: #fff; overflow: hidden; }
        .label svg { width: 100%; flex: 1 1 auto; min-height: 0; }
        .label .no { font: 800 {{ $h >= 40 ? 14 : 10 }}pt Arial, Helvetica, sans-serif; color: #000; letter-spacing: 0.08em; line-height: 1.1; padding-top: 0.6mm; }
        @media screen { .label { margin: 24px auto; box-shadow: 0 2px 10px rgba(0,0,0,.25); outline: 1px dashed #94a3b8; } }
        @media print { .no-print { display: none !important; } body { background: #fff !important; } }
    </style>
</head>
<body class="bg-slate-200">
<div class="no-print sticky top-0 bg-slate-900 text-white px-4 py-2 flex flex-wrap items-center justify-between gap-2 text-sm">
    <span class="font-semibold">Barcode sticker · {{ $w }} × {{ $h }} mm</span>
    <div class="flex flex-wrap items-center gap-1">
        <span class="text-slate-400 text-xs mr-1">Label size:</span>
        @foreach($sizes as $s)
            <a href="{{ route('schemes.label', ['scheme' => $scheme, 'size' => $s]) }}" data-size="{{ $s }}"
               class="px-2 py-1 rounded text-xs font-semibold {{ $s === $size ? 'bg-amber-500 text-slate-950' : 'bg-white/10 hover:bg-white/20' }}">{{ str_replace('x', '×', $s) }}</a>
        @endforeach
        <button onclick="window.print()" class="ml-2 bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold px-4 py-1.5 rounded-lg">🖨️ Print (Ctrl+P)</button>
        <a href="{{ route('schemes.show', $scheme) }}" id="back" class="bg-white/10 hover:bg-white/20 px-3 py-1.5 rounded-lg font-semibold">← Scheme (F2)</a>
    </div>
</div>
<p class="no-print text-center text-xs text-slate-600 mt-3">Choose your barcode printer in the print window, with paper size = label size and margins = none.</p>

<div class="label">
    {!! \App\Support\Barcode128::svg($scheme->scheme_no, 2, 60) !!}
    <div class="no">{{ $scheme->scheme_no }}</div>
</div>

<script>
    // Remember the label size used on this computer
    const KEY = 'schemeLabelSize';
    const chosen = @json($size), explicit = @json($explicit);
    if (!explicit && localStorage.getItem(KEY) && localStorage.getItem(KEY) !== chosen) {
        const url = new URL(location.href); url.searchParams.set('size', localStorage.getItem(KEY)); location.replace(url);
    } else {
        localStorage.setItem(KEY, chosen);
        document.addEventListener('keydown', (e) => { if (e.key === 'F2') { e.preventDefault(); document.getElementById('back').click(); } });
        @if($autoprint)
            window.addEventListener('load', () => setTimeout(() => window.print(), 300));
        @endif
    }
</script>
</body>
</html>
