<div class="bar"><b>{{ $title }}</b><span><button onclick="window.print()">🖨️ Print (Ctrl+P)</button> <a href="{{ $backUrl }}" id="back">← Back (F2)</a></span></div>
<script>
    document.addEventListener('keydown', (e) => { if (e.key === 'F2') { e.preventDefault(); document.getElementById('back').click(); } });
    @if($autoprint ?? false)
        window.addEventListener('load', () => setTimeout(() => window.print(), 400));
    @endif
</script>
