{{-- Opens the karigar's WhatsApp with the work details. WhatsApp links can't carry pictures,
     so the design photos are copied as one picture for the user to paste in the chat. --}}
@if($order->isOpen())
    <a href="{{ route($rp . 'whatsapp.karigar', [$order->id, 'karigar' => $karigar->id]) }}" target="_blank" rel="noopener" data-karigar-wa
       title="Opens WhatsApp to {{ $karigar->name }} with the order details{{ $order->photos ? ' and copies the design photo to paste' : '' }}"
       class="bg-[#25D366] hover:bg-[#1ebe5b] text-white font-bold {{ $class }}">💬 WhatsApp karigar</a>
    @once
        <div id="karigar-wa-note" hidden role="status" class="no-print fixed bottom-4 left-1/2 -translate-x-1/2 z-50 max-w-md bg-slate-900 text-white text-sm font-semibold rounded-xl shadow-xl px-4 py-3"></div>
        <script>
            (() => {
                const photos = {!! json_encode(array_map(fn ($i) => route($rp . 'photo', [$order->id, $i]), array_keys((array) $order->photos))) !!};
                const orderNo = @json($order->order_no);
                const load = (src) => new Promise((ok, no) => { const i = new Image(); i.onload = () => ok(i); i.onerror = no; i.src = src; });

                // All design photos one below the other, with the order number on top
                async function designPicture() {
                    const imgs = await Promise.all(photos.map(load));
                    const width = 1000, head = 60, gap = 12;
                    const sizes = imgs.map((i) => { const k = Math.min(width / i.naturalWidth, 1200 / i.naturalHeight); return [i.naturalWidth * k, i.naturalHeight * k]; });
                    const canvas = document.createElement('canvas');
                    canvas.width = width;
                    canvas.height = Math.ceil(head + sizes.reduce((t, s) => t + s[1] + gap, 0));
                    const ctx = canvas.getContext('2d');
                    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, canvas.width, canvas.height);
                    ctx.fillStyle = '#000'; ctx.font = 'bold 34px Arial'; ctx.textAlign = 'center';
                    ctx.fillText(orderNo, width / 2, 42);
                    let y = head;
                    imgs.forEach((img, n) => { ctx.drawImage(img, (width - sizes[n][0]) / 2, y, sizes[n][0], sizes[n][1]); y += sizes[n][1] + gap; });
                    return new Promise((ok, no) => canvas.toBlob((b) => b ? ok(b) : no(new Error('picture')), 'image/png'));
                }

                // Made ready beforehand so the click can copy it at once
                const picture = photos.length ? designPicture() : null;
                picture?.catch(() => {});

                const say = (text) => { const n = document.getElementById('karigar-wa-note'); n.textContent = text; n.hidden = false; clearTimeout(say.t); say.t = setTimeout(() => n.hidden = true, 20000); };

                document.addEventListener('click', async (e) => {
                    const link = e.target.closest('[data-karigar-wa]');
                    if (!link || !picture) return; // no photo: the link just opens WhatsApp
                    e.preventDefault();
                    try {
                        await navigator.clipboard.write([new ClipboardItem({ 'image/png': picture })]);
                        say('Design photo copied. In WhatsApp: send the message, then press Ctrl+V and send the photo.');
                    } catch {
                        try {
                            const a = document.createElement('a');
                            a.href = URL.createObjectURL(await picture);
                            a.download = orderNo + '-design.png';
                            a.click();
                            say('Design photo saved in Downloads. In WhatsApp: send the message, then attach that photo.');
                        } catch {
                            say('The design photo could not be read. Send the message, then attach the photo yourself.');
                        }
                    }
                    const w = window.open(link.href, '_blank');
                    if (w) w.opener = null; else location.href = link.href;
                });
            })();
        </script>
    @endonce
@endif
