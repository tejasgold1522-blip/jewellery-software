/* Screens of the JewelERP phone app. Every saved entry is kept on the phone first, then sent to the shop PC. */
(function () {
    'use strict';
    const C = window.Core, N = window.Native, WAIT = {};
    const uid = () => crypto.randomUUID ? crypto.randomUUID() : ([1e7] + -1e3 + -4e3 + -8e3 + -1e11).replace(/[018]/g, c => (c ^ crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> c / 4).toString(16));
    const load = (k, d) => { try { const v = N.get(k); return v ? JSON.parse(v) : d; } catch (e) { return d; } };
    const save = (k, v) => { if (!N.put(k, JSON.stringify(v))) { alert('The phone storage is full. Free some space, then save again.'); throw new Error('storage'); } };
    window.onNative = (id, ok, json) => { const w = WAIT[id]; delete WAIT[id]; if (w) ok ? w.ok(JSON.parse(json)) : w.no(JSON.parse(json)); };
    const ask = (fn, ...args) => new Promise((ok, no) => { const id = uid(); WAIT[id] = { ok, no }; N[fn](id, ...args); });

    let snap = load('snapshot', null);       // last data from the PC (kept out of Alpine: it can be large)
    let entries = JSON.parse(N.keys('op_')).map(k => load(k, null)).filter(Boolean);
    const TITLES = { 'order.create': 'New order', 'order.pay': 'Advance', 'order.assign': 'Given to karigar', 'order.metal': 'Karigar metal', 'order.status': 'Order status', 'order.hallmark': 'Sent to hallmark',
        'order.hallmark_back': 'Back from hallmark', 'karigar.create': 'New karigar', 'bill.create': 'Fast bill' };
    const LISTS = ['Ring', 'Chain', 'Necklace', 'Bangle', 'Bracelet', 'Earrings', 'Pendant', 'Mangalsutra', 'Anklet', 'Coin', 'Nose Pin', 'Kada', 'Payal', 'Toe Ring'];
    let keys = 0;

    window.app = () => ({
        C, LISTS, TITLES, METHODS: C.METHODS, STATUS: C.STATUS,
        tab: 'orders', stack: [], v: { orders: [], karigars: [] }, entries: [], paired: N.paired(), hasLock: N.hasLock(), last: snap?.at || 0, rates: {}, purities: { Gold: ['24K', '22K', '20K', '18K', '14K'], Silver: ['999', '925'] }, chips: {}, forms: [], works: [], states: {},
        q: '', filter: 'open', busy: false, syncing: '', syncError: '', msg: '', code: '', address: '', photo: null, pics: {}, form: null, bill: null, act: null, newKar: null,

        init() {
            window.onBack = () => this.back();
            window.onShown = () => { if (this.paired && this.waiting.length) this.sync(true); };
            this.bill = load('draft_bill', null) || this.blankBill();
            this.refresh();
            this.$watch('bill', b => save('draft_bill', b));
            this.$watch('form', f => { if (f) save('draft_order', f); });
            if (!this.paired) this.tab = 'sync';
        },

        // ---- Moving around ----
        get page() { return this.stack[this.stack.length - 1] || { name: this.tab }; },
        go(tab) { this.tab = tab; this.stack = []; this.act = null; window.scrollTo(0, 0); },
        open(name, id) { this.stack.push({ name, id, y: window.scrollY }); this.act = null; this.$nextTick(() => window.scrollTo(0, 0)); if (name === 'order') this.loadPics(); },
        back() {
            if (this.photo) { this.photo = null; return true; }
            if (this.act) { this.act = null; return true; }
            if (this.newKar) { this.newKar = null; return true; }
            if (!this.stack.length) { if (this.tab === 'orders') return false; this.go('orders'); return true; }
            const y = this.stack.pop().y; this.$nextTick(() => window.scrollTo(0, y)); return true;
        },
        toast(t) { this.msg = t; clearTimeout(this.timer); this.timer = setTimeout(() => this.msg = '', 3500); },
        fail(t) { alert(t); return false; },

        // ---- Data ----
        refresh() {
            const s = snap || {};
            this.v = C.view(s, entries);
            this.entries = entries.map(e => ({ key: e.key, type: e.type, status: e.status, error: e.error, title: e.title, at: e.at, tried: e.tried, no: e.result?.no, temp: e.temp, total: e.result?.total ?? e.total, gst: e.payload.is_gst, name: e.payload.customer_name, editable: !!e.form }));
            this.last = s.at || 0;
            if (s.rates) { this.rates = s.rates; this.purities = s.purities; this.chips = s.chips; this.forms = s.forms; this.works = s.works; this.states = s.states; }
        },
        get waiting() { return this.entries.filter(e => e.status !== 'done'); },
        get refused() { return this.entries.filter(e => e.status === 'failed'); },
        get bills() { return this.entries.filter(e => e.type === 'bill.create').reverse(); },
        get shop() { return snap?.shop || { name: 'JewelERP', phone: '', address: '', gstin: '', invite: '' }; },
        add(type, payload, extra = {}) {
            const seq = load('seq', 0) + 1;
            save('seq', seq);
            const e = Object.assign({ key: 'op_' + String(seq).padStart(8, '0'), uuid: uid(), type, at: Date.now(), payload: C.clone(payload), status: 'pending', tried: false, title: TITLES[type] }, extra);
            if (type === 'order.create' || type === 'bill.create') { e.temp = (type === 'bill.create' ? 'Bill-P' : 'Order-P') + seq; }
            save(e.key, e);
            entries.push(e);
            this.refresh();
            return e;
        },
        entry(key) { return entries.find(e => e.key === key); },
        when(at) { return at ? new Date(at).toLocaleString('en-IN', { day: '2-digit', month: 'short', hour: 'numeric', minute: '2-digit' }) : 'never'; },
        customers(q) {
            q = (q || '').trim().toLowerCase();
            return q.length < 3 ? [] : (snap?.customers || []).filter(c => c.p.includes(q) || c.n.toLowerCase().includes(q)).slice(0, 5);
        },
        suggestions(f) { const l = this.customers(f.look); return l.length === 1 && l[0].p === f.phone ? [] : l; },
        pick(f, c) { f.phone = c.p; f.name = c.n; f.look = ''; if ('b2b' in f && c.g) { f.gstin = c.g; f.company = c.c || ''; f.address = c.a || ''; this.supply(f); } },
        rate(metal, purity) { return Math.round(this.rates[metal]?.[purity] || 0) || ''; },

        // ---- Orders ----
        get orders() {
            const q = this.q.trim().toLowerCase(), f = this.filter;
            return this.v.orders.filter(o => (f === 'all' || (f === 'open' ? C.isOpen(o) : o.status === f)) && (!q || [o.no, o.old_no, o.name, o.phone, o.title].some(x => String(x || '').toLowerCase().includes(q))));
        },
        get order() { const id = this.page.id, made = entries.find(e => e.local === id && e.status === 'done')?.result?.id; return this.v.orders.find(o => o.id === id || (made && o.id === made)); },
        karigar(id) { return this.v.karigars.find(k => k.id === id) || { id, name: 'Karigar', phone: '', holds: { Gold: 0, Silver: 0 }, give: { Gold: 0, Silver: 0 }, work_orders: [] }; },
        late(o) { return C.isOpen(o) && o.due && o.due < C.dateOf(Date.now()); },
        blankAdv(metal = 'Gold') { return { method: 'cash', amount: '', reference: '', om: { metal, weight: '', purity: '', rate: '', calc: '' } }; },
        newOrder() {
            const d = load('draft_order', null);
            this.form = d && (d.phone || d.items.some(i => i.name)) && !d.edit ? d : this.blankOrder();
            this.open('orderForm');
            this.formPics();
        },
        blankOrder() { return { edit: null, look: '', phone: '', name: '', metal: 'Gold', purity: '22K', items: [this.item()], weight: '', rate: this.rate('Gold', '22K'), rate_type: 'fixed', wastage_type: 'pct', wastage: '', mc_type: 'per_gram', mc: '', amount: '', typed: false, due: '', design: '', stones: '', photos: [], adv: this.blankAdv() }; },
        item() { return { key: ++keys + Math.random(), name: '', weight: '', notes: '' }; },
        setMetal(f, m) { f.metal = m; f.purity = m === 'Gold' ? '22K' : '925'; f.rate = this.rate(m, f.purity); this.auto(); },
        auto() {
            const f = this.form;
            if (f.items.some(i => +i.weight > 0)) f.weight = C.r3(f.items.reduce((s, i) => s + (+i.weight || 0), 0));
            if (!f.typed) f.amount = C.estimate(f) || '';
        },
        omStart(a, metal, purity, orderRate) {
            const same = a.om.metal === metal;
            a.om.calc = same ? (snap?.touch?.[purity] || 100) : 100;
            a.om.rate = same ? (+orderRate || this.rate(metal, purity)) : this.rate(a.om.metal, a.om.metal === 'Gold' ? '24K' : '999');
        },
        saveOrder() {
            const f = this.form, err = C.orderError(f);
            if (err) return this.fail(err);
            const payload = C.orderPayload(f), extra = { form: C.clone(f), photos: C.clone(f.photos), total: payload.estimated_amount };
            const old = f.edit && this.entry(f.edit);
            let id;
            if (old) { // corrected before it reached the PC
                Object.assign(old, extra, { payload, status: 'pending', error: '' });
                save(old.key, old); id = old.local;
            } else {
                id = uid();
                this.add('order.create', payload, Object.assign({ local: id }, extra));
            }
            this.form = null; N.del('draft_order');
            this.refresh(); this.stack = []; this.open('order', id); this.toast('Order saved on this phone'); this.sync(true);
        },
        clearOrder() { if (!confirm('Clear this order form?')) return; this.form.photos.forEach(k => { if (!this.form.edit) N.del(k); }); this.form = this.blankOrder(); this.pics = {}; },

        async addPhotos(ev) {
            const f = this.form;
            for (const file of [...ev.target.files]) {
                if (f.photos.length >= 8) { alert('Up to 8 photos per order.'); break; }
                try {
                    const url = await shrink(file), key = 'photo_' + uid();
                    save(key, url); this.pics[key] = url; f.photos.push(key);
                } catch (e) { alert('This photo could not be opened.'); }
            }
            ev.target.value = '';
        },
        dropPhoto(i) { const k = this.form.photos.splice(i, 1)[0]; if (!this.form.edit) N.del(k); },
        formPics() { this.pics = {}; this.form.photos.forEach(k => this.pics[k] = load(k, '')); },
        loadPics() { this.pics = {}; (this.order?.photoKeys || []).forEach(k => this.pics[k] = load(k, '')); },
        async pcPhotos() {
            const o = this.order;
            this.busy = true;
            try {
                for (let i = 0; i < o.photos; i++) {
                    const r = await ask('sync', JSON.stringify({ version: N.version(), photo: { order: o.id, index: i } }));
                    if (r.photo) this.pics['pc' + i] = `data:${r.mime};base64,${r.photo}`;
                }
            } catch (e) { alert(e.code === 'offline' ? 'Photos made on the PC open only on the shop Wi-Fi, with the PC on.' : e.message); }
            this.busy = false;
        },

        // One action sheet at a time: pay, assign, metal, hallmark back
        start(kind, type) {
            const o = this.order, ids = C.karigarIds(o), left = C.notReceived(o);
            if (kind === 'pay') this.act = { kind, adv: this.blankAdv(o.metal) };
            if (kind === 'assign') this.act = { kind, item: 'all', karigar: null };
            if (kind === 'metal') {
                const item = type === 'receive' && o.items.length > 1 ? (left[0] ?? '') : '';
                const kid = item !== '' ? o.items[item].karigar ?? ids[0] : ids[0];
                this.act = { kind, type, karigar: kid, item, metal: o.metal, form: this.forms[0] || '', weight: '', stone: '', purity: type === 'issue' ? 99.9 : o.touch, wastage_type: 'pct', wastage: '', labour: '', notes: '' };
            }
            if (kind === 'huid') this.act = { kind, huid: '' };
        },
        actTitle() { const a = this.act; return !a ? '' : { pay: 'Advance received', assign: 'Give to karigar', huid: 'Back from hallmark', metal: { issue: 'Give metal to karigar', return: 'Karigar returns metal', receive: 'Receive finished piece' }[a.type] }[a.kind]; },
        fine() { const a = this.act; return Math.abs(C.signedFine(a)); },
        act1(type, payload, done) { const o = this.order; this.add(type, Object.assign({ order: o.id }, payload), { title: `${TITLES[type]} · ${o.no}` }); this.act = null; this.toast(done); this.sync(true); },
        doAct() {
            const a = this.act, o = this.order;
            if (a.kind === 'pay') {
                const err = C.advanceError(a.adv), amount = C.advanceAmount(a.adv);
                if (err || !(amount > 0)) return this.fail(err || 'Enter the amount.');
                return this.act1('order.pay', Object.assign({ amount }, C.advancePayload(a.adv)), 'Advance saved');
            }
            if (a.kind === 'assign') {
                if (a.karigar === null) return this.fail('Pick a karigar.');
                const err = C.assignError(o, a.item, a.karigar, id => this.karigar(id).name);
                if (err) return this.fail(err);
                return this.act1('order.assign', { karigar: a.karigar, item: String(a.item) }, 'Given to ' + this.karigar(a.karigar).name);
            }
            if (a.kind === 'huid') {
                const h = a.huid.trim().toUpperCase();
                if (h && !/^[A-Z0-9]{6}$/.test(h)) return this.fail('HUID is 6 letters / numbers.');
                return this.act1('order.hallmark_back', { huid: h || null }, 'Back from hallmark, ready');
            }
            const err = C.moveError(o, a);
            if (err) return this.fail(err);
            const rec = a.type === 'receive';
            this.act1('order.metal', {
                type: a.type, move_karigar: a.karigar, move_item: rec && a.item !== '' ? +a.item : null, move_metal: a.metal, move_form: rec ? null : a.form, move_weight: +a.weight, move_stone: rec ? +a.stone || 0 : 0, move_purity: +a.purity,
                move_wastage_type: a.wastage_type, move_wastage: rec && a.wastage_type === 'pct' ? +a.wastage || 0 : 0, move_wastage_g: rec && a.wastage_type === 'fixed' ? +a.wastage || 0 : 0, move_labour: rec ? +a.labour || 0 : 0, move_notes: a.notes.trim() || null,
            }, rec ? 'Piece received' : 'Metal saved');
        },
        setItem() { const a = this.act, k = this.order.items[a.item]?.karigar; if (k !== null && k !== undefined) a.karigar = k; },
        hallmark() {
            const o = this.order, left = C.notReceived(o);
            if (left.length) return this.fail('Receive the piece from the karigar first' + (o.items.length > 1 ? ': ' + left.map(i => o.items[i].name).join(', ') : '') + '.');
            if (confirm('Send this order for hallmarking?')) this.act1('order.hallmark', {}, 'Sent to hallmark');
        },
        setStatus(s) { if (confirm(s === 'cancelled' ? 'Cancel this order? This can\'t be undone from the phone.' : 'Mark this order ready?')) this.act1('order.status', { status: s }, 'Order ' + C.STATUS[s].toLowerCase()); },

        // ---- Messages and prints ----
        wa(phone, text) { let d = String(phone || '').replace(/\D/g, '').replace(/^0+/, ''); if (d.length === 10) d = '91' + d; if (d.length < 11) return this.fail('There is no valid mobile number.'); N.whatsapp(d, text); },
        sendReady() { const o = this.order; if (o.no.startsWith('Order-P')) return this.fail('Sync first, so the message has the real order number.'); this.wa(o.phone, C.readyMessage(o, this.shop)); },
        picList() { return Object.values(this.pics).filter(Boolean); },
        sendKarigar(k) { const t = C.karigarMessage(this.order, k, this.shop), p = this.picList(); p.length && confirm('Send the design photos too? You then pick the karigar in WhatsApp.') ? N.sharePhotos(t, JSON.stringify(p)) : this.wa(k.phone, t); },
        print(name, html, a5) {
            // Height of the slip, so the roll stops after it
            const f = document.createElement('iframe'); f.style.cssText = 'position:absolute;left:-9999px;width:272px;height:10px;border:0'; f.srcdoc = html;
            if (a5 === 'fit') f.style.width = '148mm';
            f.onload = () => { setTimeout(() => {
                if (a5 === 'fit') {
                    // A long order is made smaller so it stays on one A5 page
                    const b = f.contentDocument.body, room = 208 * 96 / 25.4; let k = 1;
                    for (let i = 0; i < 12 && b.offsetHeight * k > room; i++) { k -= 0.04; b.style.width = 148 / k + 'mm'; }
                    f.remove();
                    return N.print(name, k < 1 ? html.replace('</style>', `body{zoom:${k};width:${148 / k}mm}</style>`) : html, false, 210);
                }
                const h = f.contentDocument.documentElement.scrollHeight; f.remove(); N.print(name, html, !a5, Math.ceil(h / 96 * 25.4) + 8); }, 150); };
            document.body.appendChild(f);
        },
        printOrder() { const o = this.order; this.print('Order ' + o.no, C.orderA5(o, Object.assign({}, this.shop, { logo: load('logo', {}).url }), this.picList()), 'fit'); },
        printAdvance(p) { this.print('Advance ' + (p.no || this.order.no), C.advanceSlip(this.order, p)); },
        printJob(k) { const o = this.order; this.print('Job ' + o.no, C.jobSlip(o, k, this.picList())); },
        printHallmark() { const o = this.order; this.print('Hallmark ' + o.no, C.hallmarkSlip(o)); },

        // ---- Fast bill ----
        blankBill() { return { edit: null, look: '', gst: false, gstType: 'intra', b2b: false, gstin: '', company: '', address: '', phone: '', name: '', rows: [this.billRow('Gold')], exchange: [], discount: '', payments: [this.pay('cash')] }; },
        billRow(metal, last) { const purity = last?.purity || (metal === 'Gold' ? '22K' : '925'); return { key: ++keys + Math.random(), metal, name: '', purity, weight: '', stone: '', wastage_type: last?.wastage_type || 'pct', wastage: last && last.wastage_type === 'pct' ? last.wastage : '', rate: last?.rate || this.rate(metal, purity), mc_type: last?.mc_type || 'per_gram', mc: last?.mc ?? '' }; },
        pay(method) { return { key: ++keys + Math.random(), method, amount: '', reference: '', touched: false }; },
        addRow(metal) { const b = this.bill; b.rows = b.rows.filter((r, i) => +r.weight > 0 || i < b.rows.length - 1); b.rows.push(this.billRow(metal, [...b.rows].reverse().find(r => r.metal === metal))); },
        fillRates() { [...(this.bill?.rows || [])].forEach(r => { if (!r.rate) r.rate = this.rate(r.metal, r.purity); }); if (this.form && !this.form.rate) this.form.rate = this.rate(this.form.metal, this.form.purity); },
        addExchange() { this.bill.exchange.push({ key: ++keys + Math.random(), metal: 'Gold', purity: '', weight: '', rate: '', amount: '' }); },
        addPay() { const b = this.bill, used = b.payments.map(p => p.method); b.payments.push(this.pay(['upi', 'card', 'bank_transfer', 'cash', 'cheque'].find(m => !used.includes(m)) || 'upi')); },
        get T() { return C.totals(this.bill); },
        setGst(on) { const b = this.bill; b.gst = on; if (!on) b.b2b = false; if (!on && b.payments.length > 1) b.payments = [b.payments[0]]; this.supply(b); },
        supply(b) { const s = (this.shop.gstin || '').slice(0, 2); b.gstin = b.gstin.toUpperCase().replace(/[^0-9A-Z]/g, ''); b.gstType = b.gst && b.b2b && s && C.gstinOk(b.gstin, this.states) && b.gstin.slice(0, 2) !== s ? 'inter' : 'intra'; },
        gstNote(b) { return !b.gstin ? '' : b.gstin.length < 15 ? b.gstin.length + ' of 15 characters' : C.gstinOk(b.gstin, this.states) ? '✓ ' + this.states[b.gstin.slice(0, 2)] : 'Not a correct GST number. Check each character.'; },
        saveBill() {
            const b = this.bill, err = C.billError(b, this.states);
            if (err) return this.fail(err);
            b.rows = b.rows.filter(r => +r.weight > 0);
            const t = C.totals(b), due = C.r2(t.total - C.paidTotal(b, t.total));
            if (due > 0.5 && !confirm(`${C.inr(due)} is not received. Save it as balance?`)) return;
            if (due > 0.5 && !b.phone) return this.fail('Enter the customer mobile number for a bill with balance.');
            const payload = C.billPayload(b), extra = { form: C.clone(b), total: t.total };
            let e = b.edit && this.entry(b.edit);
            if (e) { Object.assign(e, extra, { payload, status: 'pending', error: '' }); save(e.key, e); this.refresh(); }
            else e = this.add('bill.create', payload, extra);
            this.bill = this.blankBill();
            this.open('billView', e.key); this.toast('Bill saved on this phone'); this.sync(true);
        },
        clearBill() { if (confirm('Clear this bill?')) this.bill = this.blankBill(); },
        get billE() { this.entries; return this.entry(this.page.id); },
        billHtml() { return C.billSlip(C.clone(this.billE), this.shop); },
        printBill() {
            const e = this.billE;
            if (e.payload.is_gst && e.status !== 'done') return this.fail('A tax invoice needs its number from the PC. Sync first, then print.');
            this.print(e.result?.no || e.temp, this.billHtml(), !!e.payload.is_gst);
        },

        // ---- Karigars ----
        saveKarigar() {
            const k = this.newKar, phone = k.phone.trim();
            if (!k.name.trim()) return this.fail('Enter the karigar\'s name.');
            if (!/^[6-9]\d{9}$/.test(phone)) return this.fail('Enter a 10-digit mobile number.');
            if (this.v.karigars.some(x => x.phone === phone)) return this.fail('A karigar with this mobile number is already added.');
            const local = uid();
            this.add('karigar.create', { name: k.name.trim(), phone, specialization: k.work.trim() || null }, { local, title: 'New karigar · ' + k.name.trim() });
            if (this.act?.kind === 'assign') this.act.karigar = local;
            this.newKar = null; this.toast('Karigar saved'); this.sync(true);
        },

        // ---- Sync ----
        async pair() {
            if (this.code.replace(/[^a-z0-9]/gi, '').length !== 10) return this.fail('Type the 10-character code shown on the PC.');
            this.busy = true; this.syncError = '';
            try { await ask('pair', this.code, this.address); this.paired = true; this.code = ''; this.busy = false; await this.sync(); }
            catch (e) { this.syncError = e.code === 'refused' ? 'The code is wrong or has expired. Show a new code on the PC and try again.' : e.code === 'offline' ? 'The shop PC was not found. Connect this phone to the shop Wi-Fi and keep JewelERP open on the PC.' : e.message; }
            this.busy = false;
        },
        async sync(quiet) {
            if (!this.paired || this.syncing) { if (this.syncing) this.again = true; return; }
            this.syncing = 'Connecting to the PC…'; this.syncError = '';
            try {
                const send = async list => {
                    for (const [i, e] of list.entries()) {
                        this.syncing = `Sending ${i + 1} of ${list.length}…`;
                        const payload = Object.assign({}, e.payload);
                        if (e.photos?.length) payload.photos = e.photos.map(k => load(k, null)).filter(Boolean);
                        // Marked before sending: from now on the PC may have it, even if the answer is lost
                        e.tried = true; save(e.key, e);
                        const r = (await ask('sync', JSON.stringify({ version: N.version(), entries: [{ uuid: e.uuid, type: e.type, local: e.local || null, at: e.at, payload }] }))).results[0];
                        Object.assign(e, { status: r.status, result: r.result || null, error: r.error || '' });
                        save(e.key, e);
                    }
                };
                // Entries refused before are sent again only after being corrected or retried
                await send(entries.filter(e => e.status === 'pending' || e.status === 'blocked'));
                const known = entries.filter(e => e.status === 'done');
                this.syncing = 'Getting rates and orders…';
                const r = await ask('sync', JSON.stringify({ version: N.version(), snapshot: true }));
                snap = r.snapshot; save('snapshot', snap);
                known.forEach(e => { if (!e.inSnap) { e.inSnap = true; save(e.key, e); } });
                this.prune(); this.refresh(); this.fillRates();
                await this.getLogo();
                if (!quiet) this.toast('Synced with the PC');
            } catch (e) {
                this.refresh();
                this.syncError = e.code === 'refused' ? 'The PC did not accept this phone. Check the Phone App page on the PC; the phone may have to be paired again.'
                    : e.code === 'offline' ? 'The shop PC was not found. Entries are safe on this phone; sync when you are on the shop Wi-Fi and the PC is on.' : e.message || 'Sync stopped. Try again.';
            }
            this.syncing = '';
            if (this.again) { this.again = false; this.sync(true); }
        },
        /** Shop logo for the A5 print, fetched once and made small; printing works without it. */
        async getLogo() {
            const want = snap.shop.logo || '';
            if (load('logo', {}).v === want) return;
            try {
                let url = '';
                if (want) {
                    const r = await ask('sync', JSON.stringify({ version: N.version(), photo: { logo: true } }));
                    if (r.photo) url = await shrink(new Blob([Uint8Array.from(atob(r.photo), c => c.charCodeAt(0))], { type: r.mime }), 500);
                }
                save('logo', { v: want, url });
            } catch (e) { /* asked for again at the next sync */ }
        },
        /** Entries safely on the PC are kept 60 days, then removed from the phone. */
        prune() {
            const old = Date.now() - 60 * 864e5;
            entries = entries.filter(e => { const go = e.status === 'done' && e.inSnap && e.at < old; if (go) { (e.photos || []).forEach(k => N.del(k)); N.del(e.key); } return !go; });
        },
        canChange(e) { return e.status === 'failed' || e.status === 'blocked' || !e.tried; },
        retry(key) { const e = this.entry(key); e.status = 'pending'; save(e.key, e); this.refresh(); this.sync(); },
        edit(key) {
            const e = this.entry(key);
            if (e.type === 'bill.create') { this.go('bill'); this.bill = Object.assign(C.clone(e.form), { edit: key }); }
            else { this.stack = []; this.tab = 'orders'; this.form = Object.assign(C.clone(e.form), { edit: key }); this.open('orderForm'); this.formPics(); }
        },
        remove(key) {
            const e = this.entry(key), also = e.local ? entries.filter(x => x !== e && x.status !== 'done' && [x.payload.order, x.payload.karigar, x.payload.move_karigar].includes(e.local)) : [];
            if (!confirm(`Delete "${e.title}" from this phone? It is not on the PC.` + (also.length ? ` ${also.length} later entries that depend on it will be deleted too.` : ''))) return;
            [e, ...also].forEach(x => { (x.photos || []).forEach(k => N.del(k)); N.del(x.key); });
            entries = entries.filter(x => x !== e && !also.includes(x));
            this.stack = []; this.refresh();
        },
    });

    /** Photo made smaller for sending: longest side 1280, JPEG. */
    async function shrink(file, max = 1280) {
        const url = URL.createObjectURL(file);
        try {
            const img = await new Promise((ok, no) => { const i = new Image(); i.onload = () => ok(i); i.onerror = no; i.src = url; });
            const k = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight)), c = document.createElement('canvas');
            c.width = Math.max(1, Math.round(img.naturalWidth * k)); c.height = Math.max(1, Math.round(img.naturalHeight * k));
            const x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(img, 0, 0, c.width, c.height);
            return c.toDataURL('image/jpeg', 0.78);
        } finally { URL.revokeObjectURL(url); }
    }
})();
