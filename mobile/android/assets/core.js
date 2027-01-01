/* Calculations and rules of the JewelERP phone app. Same maths as the PC; no screen code here. */
(function (root) {
    'use strict';
    const r2 = v => Math.round((+v || 0) * 100 + 1e-7) / 100;
    const r3 = v => Math.round((+v || 0) * 1000 + 1e-7) / 1000;
    const inr = (v, d = 0) => '₹' + (+v || 0).toLocaleString('en-IN', { minimumFractionDigits: d, maximumFractionDigits: d });
    const g = v => (+v || 0).toFixed(3) + ' g';
    const pct = v => String(+(+v || 0).toFixed(2)) + '%';
    const day = d => { const [y, m, x] = String(d || '').slice(0, 10).split('-'); return x ? `${x}-${m}-${y}` : ''; };
    const dateOf = at => { const d = new Date(at); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
    const clone = o => JSON.parse(JSON.stringify(o));
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const STATUS = { pending_approval: 'Booked', in_production: 'With karigar', at_hallmark: 'At hallmark', ready: 'Ready', delivered: 'Delivered', cancelled: 'Cancelled' };
    const METHODS = { cash: 'Cash', upi: 'UPI', card: 'Card', bank_transfer: 'Bank', cheque: 'Cheque', old_metal: 'Old metal' };

    // ---- Fast bill (same as quickBill on the PC) ----
    function line(row, gst) {
        const gross = +row.weight || 0, stone = Math.max(0, +row.stone || 0), w = Math.max(0, r3(gross - stone)), rate = +row.rate || 0;
        const metal = r2(w * rate), wasted = Math.max(0, +row.wastage || 0);
        const wastageWt = row.wastage_type === 'fixed' ? r3(wasted) : r3(w * wasted / 100);
        const wastage = r2(wastageWt * rate);
        const making = row.mc_type === 'fixed' ? r2(row.mc) : r2(w * (+row.mc || 0));
        const taxable = r2(metal + wastage + making), tax = gst ? r2(taxable * 0.03) : 0;
        return { net: w, metal, wastageWt, wastage, making, taxable, tax, total: r2(taxable + tax),
            stoneTooHigh: gross > 0 && stone >= gross, wastageTooHigh: w > 0 && (row.wastage_type === 'fixed' ? wastageWt > w : wasted > 100) };
    }
    const exAmount = e => +e.amount > 0 ? +e.amount : r2((+e.weight || 0) * (+e.rate || 0));
    function totals(b) {
        let taxable = 0, tax = 0, gold = 0, silver = 0;
        b.rows.forEach(r => { const l = line(r, b.gst); taxable += l.taxable; tax += l.tax; if (r.metal === 'Gold') gold += l.net; else silver += l.net; });
        const disc = Math.max(0, +b.discount || 0), net = Math.max(0, taxable - disc);
        if (taxable > 0 && disc > 0) tax = r2(tax * net / taxable);
        const rounded = Math.round(net + tax), exchange = b.gst ? 0 : r2(b.exchange.reduce((s, e) => s + exAmount(e), 0));
        return { gold, silver, items: r2(taxable), taxable: r2(net), tax: r2(tax), round: r2(rounded - net - tax), exchange, exchangeTooHigh: exchange > rounded + 0.5, total: Math.max(0, r2(rounded - exchange)) };
    }
    /** First payment row takes what the others leave until an amount is typed in it. */
    function payAmount(b, j, total) {
        const p = b.payments[j];
        if (j === 0 && !p.touched) return r2(Math.max(0, total - b.payments.slice(1).reduce((s, q) => s + (+q.amount || 0), 0)));
        return +p.amount || 0;
    }
    const paidTotal = (b, total) => r2(b.payments.reduce((s, _, j) => s + payAmount(b, j, total), 0));

    function gstinOk(v, states) {
        const s = String(v || ''), chars = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        if (!/^\d{2}[A-Z0-9]{13}$/.test(s) || !states[s.slice(0, 2)]) return false;
        let sum = 0;
        for (let i = 0; i < 14; i++) { const x = chars.indexOf(s[i]) * (i % 2 ? 2 : 1); sum += Math.floor(x / 36) + x % 36; }
        return chars[(36 - sum % 36) % 36] === s[14];
    }
    function billError(b, states) {
        const rows = b.rows.filter(r => +r.weight > 0);
        if (!rows.length) return 'Enter the weight of at least one item.';
        for (const r of rows) {
            const l = line(r, b.gst);
            if (!(+r.rate > 0)) return 'Enter the rate per gram on every item.';
            if (l.stoneTooHigh) return 'Stone weight must be less than the gross weight.';
            if (l.wastageTooHigh) return 'Wastage is more than the item weight.';
        }
        if (b.phone && !/^\d{10}$/.test(b.phone.trim())) return 'Customer mobile must be 10 digits.';
        if (b.gst && b.b2b && !gstinOk(b.gstin, states)) return 'The GST number is not correct. Check all 15 characters.';
        if (b.gst && b.b2b && !b.company.trim()) return 'Enter the company name.';
        if (!b.gst && b.exchange.some(e => +e.weight > 0 && !(exAmount(e) > 0))) return 'Enter the price or amount of the old metal.';
        const t = totals(b);
        if (t.exchangeTooHigh) return 'Old metal value is more than the bill.';
        if (paidTotal(b, t.total) > t.total + 0.5) return 'Amount received is more than the bill.';
        return '';
    }
    function billPayload(b) {
        const t = totals(b), pays = b.payments.map((p, j) => ({ method: p.method, amount: payAmount(b, j, t.total), reference: p.reference || null })).filter(p => p.amount > 0);
        const out = {
            is_gst: b.gst ? 1 : 0, gst_type: b.gstType, customer_phone: b.phone.trim(), customer_name: b.name.trim(), discount_amount: +b.discount || 0,
            payment_method: pays.length > 1 ? 'split' : (pays[0]?.method || b.payments[0].method), paid_amount: r2(pays.reduce((s, p) => s + p.amount, 0)),
            items: b.rows.filter(r => +r.weight > 0).map(r => ({
                product_name: r.name.trim(), metal_type: r.metal, purity: r.purity, weight: +r.weight, stone_weight: +r.stone || 0, wastage_type: r.wastage_type,
                wastage_pct: r.wastage_type === 'pct' ? +r.wastage || 0 : 0, wastage_g: r.wastage_type === 'fixed' ? +r.wastage || 0 : 0, rate: +r.rate, mc_type: r.mc_type, mc_value: +r.mc || 0,
            })),
        };
        if (b.gst) {
            out.payments = pays;
            if (b.b2b) Object.assign(out, { is_b2b: 1, buyer_gstin: b.gstin, buyer_name: b.company.trim(), buyer_address: b.address.trim() });
        } else {
            out.exchange = b.exchange.filter(e => +e.weight > 0).map(e => ({ metal_type: e.metal, purity: e.purity || null, weight: +e.weight, rate: +e.rate || null, amount: +e.amount || null }));
        }
        return out;
    }

    // ---- Custom orders ----
    function estimate(f) {
        const w = +f.weight || 0, rate = +f.rate || 0;
        const wastage = f.wastage_type === 'fixed' ? (+f.wastage || 0) : w * (+f.wastage || 0) / 100;
        return w > 0 ? Math.round(w * rate + wastage * rate + (f.mc_type === 'fixed' ? (+f.mc || 0) : w * (+f.mc || 0))) : 0;
    }
    /** Old metal value: weight × touch ÷ match %, × rate per gram, in whole rupees. */
    function oldMetal(o) {
        const match = +o.calc > 0 ? +o.calc : 100;
        const credited = r3((+o.weight || 0) * (+o.purity || 0) / match);
        return { credited, amount: Math.round(credited * (+o.rate || 0)) };
    }
    function advanceError(a) {
        if (a.method !== 'old_metal') return '';
        if (!(+a.om.weight > 0)) return 'Enter the weight of the old metal.';
        if (!(+a.om.purity > 0) || +a.om.purity > 100) return 'Enter the touch / purity of the old metal.';
        if (!(+a.om.rate > 0)) return 'Enter the rate per gram of fine metal.';
        return oldMetal(a.om).amount < 1 ? 'The old metal value is too small.' : '';
    }
    /** e.g. "Old Gold 12.500 g @ 67% = 9.143 g of 22K × ₹12,000/g", as the PC writes it */
    function oldLine(p, metal, purity) {
        if (p.method !== 'old_metal') return '';
        const unit = p.om_metal === metal && p.om_calc && Math.abs(p.om_calc - 100) >= 0.005 ? purity : p.om_metal === 'Silver' ? '999 fine' : '24K fine';
        return `Old ${p.om_metal} ${g(p.om_weight)} @ ${pct(p.om_purity)} = ${g(oldMetal({ weight: p.om_weight, purity: p.om_purity, rate: p.om_rate, calc: p.om_calc }).credited)} of ${unit} × ${inr(p.om_rate, 2)}/g`;
    }
    const advancePayload = a => a.method === 'old_metal'
        ? { method: 'old_metal', reference: a.reference || null, om_metal: a.om.metal, om_weight: +a.om.weight, om_purity: +a.om.purity, om_rate: +a.om.rate, om_calc: +a.om.calc || null }
        : { method: a.method, reference: a.reference || null };
    const advanceAmount = a => a.method === 'old_metal' ? oldMetal(a.om).amount : r2(a.amount);
    function orderError(f) {
        if (!/^\d{10}$/.test(f.phone.trim())) return 'Enter the 10-digit customer mobile number.';
        if (!f.items.some(i => i.name.trim())) return 'Add at least one item.';
        if (f.items.some(i => !i.name.trim() && +i.weight > 0)) return 'Type the name of every item.';
        if (!(+f.amount > 0)) return 'Enter the estimated amount of the order.';
        if (f.wastage_type === 'pct' && +f.wastage > 100) return 'Wastage can\'t be over 100%.';
        return advanceError(f.adv);
    }
    function orderPayload(f) {
        const adv = advanceAmount(f.adv);
        return Object.assign({
            customer_phone: f.phone.trim(), customer_name: f.name.trim(), metal_type: f.metal, purity: f.purity,
            items: f.items.filter(i => i.name.trim()).map(i => ({ name: i.name.trim(), weight: +i.weight || 0, notes: i.notes.trim() || null })),
            design_notes: f.design.trim() || null, stone_details: f.stones.trim() || null, estimated_weight: +f.weight || 0, locked_rate: +f.rate || 0, rate_type: f.rate_type,
            wastage_type: f.wastage_type, wastage_pct: f.wastage_type === 'pct' ? +f.wastage || 0 : 0, wastage_g: f.wastage_type === 'fixed' ? +f.wastage || 0 : 0,
            making_charge_type: f.mc_type, making_charge: +f.mc || 0, estimated_amount: +f.amount, expected_delivery: f.due || null,
        }, adv > 0 ? Object.assign({ advance: adv }, advancePayload(f.adv)) : {});
    }

    // ---- Karigar metal ----
    const isOpen = o => !['delivered', 'cancelled'].includes(o.status);
    function signedFine(m) {
        const net = (+m.weight || 0) - (+m.stone || 0), fine = net * (+m.purity || 0) / 100;
        if (m.type === 'issue') return fine;
        if (m.type === 'return') return -fine;
        return -(fine + (m.wastage_type === 'fixed' ? (+m.wastage || 0) * (+m.purity || 0) / 100 : net * (+m.wastage || 0) / 100));
    }
    const settle = v => Math.abs(v) <= 0.0005 ? 0 : v;
    function balance(o, kid) {
        const out = { Gold: 0, Silver: 0 };
        o.moves.filter(m => m.karigar === kid).forEach(m => { out[m.metal] += m.signed; });
        return { Gold: settle(out.Gold), Silver: settle(out.Silver) };
    }
    const karigarIds = o => [...new Set([...o.items.map(i => i.karigar), ...o.moves.map(m => m.karigar)].filter(k => k !== null && k !== undefined))];
    function notReceived(o) {
        const rec = o.moves.filter(m => m.type === 'receive');
        if (o.items.length <= 1) return rec.length ? [] : [0];
        return o.items.map((_, i) => i).filter(i => !rec.some(m => m.item === null || m.item === undefined ? m.karigar === o.items[i].karigar : m.item === i));
    }
    function making(o, kid) {
        const rec = o.moves.filter(m => m.type === 'receive');
        if (!isOpen(o) || (!rec.length && ['at_hallmark', 'ready'].includes(o.status))) return [];
        const mine = rec.filter(m => m.karigar === kid);
        if (mine.some(m => m.item === null || m.item === undefined)) return [];
        return o.items.map((_, i) => i).filter(i => o.items[i].karigar === kid && !mine.some(m => m.item === i));
    }
    /** Why an order can't move to another karigar yet, or ''. */
    function assignError(o, target, kid, nameOf) {
        const before = o.items.map(i => i.karigar), after = before.map((k, i) => target === 'all' || +target === i ? kid : k);
        for (const old of new Set(before.filter(k => k !== null && k !== undefined && !after.includes(k)))) {
            const b = balance(o, old), held = b.Gold + b.Silver;
            if (held > 0.0005) return `${nameOf(old)} still holds ${g(held)} fine metal for this order. Take it back first.`;
            if (held < -0.0005) return `You still owe ${nameOf(old)} ${g(-held)} fine metal for this order. Give it first.`;
        }
        return '';
    }
    function moveError(o, m) {
        if (!(+m.weight > 0)) return 'Enter the weight.';
        if (!(+m.purity > 0) || +m.purity > 100) return 'Enter the purity % (e.g. 91.6, 75, 99.5).';
        if (m.type === 'receive' && (+m.stone || 0) >= +m.weight) return 'Stone weight must be less than the gross weight.';
        if (m.type === 'receive' && m.wastage_type === 'pct' && +m.wastage > 50) return 'Wastage can\'t be over 50%.';
        if (m.type === 'return' && -signedFine(m) > balance(o, m.karigar)[m.metal] + 0.0005) return `Karigar holds only ${g(balance(o, m.karigar)[m.metal])} fine ${m.metal} for this order.`;
        return '';
    }

    // ---- PC data + entries not yet on the PC ----
    function apply(o, e, ref) {
        const p = e.payload, on = dateOf(e.at);
        switch (e.type) {
            case 'order.pay': o.payments.push({ no: e.result?.receipt || '', amount: p.amount || oldMetal({ weight: p.om_weight, purity: p.om_purity, rate: p.om_rate, calc: p.om_calc }).amount, method: p.method, date: on, ref: p.reference, old: oldLine(p, o.metal, o.purity) }); break;
            case 'order.assign':
                o.items.forEach((it, i) => { if (p.item === 'all' || +p.item === i) it.karigar = ref(p.karigar); });
                o.assigned = o.assigned || on;
                if (o.status === 'pending_approval') o.status = 'in_production';
                break;
            case 'order.metal': {
                const m = { no: e.result?.voucher || '', type: p.type, karigar: ref(p.move_karigar), item: p.type === 'receive' && p.move_item !== undefined && p.move_item !== null ? +p.move_item : null, metal: p.move_metal, form: p.move_form,
                    weight: +p.move_weight, stone: +p.move_stone || 0, purity: +p.move_purity, labour: +p.move_labour || 0, date: on };
                m.signed = signedFine(Object.assign({ wastage_type: p.move_wastage_type, wastage: p.move_wastage_type === 'fixed' ? p.move_wastage_g : p.move_wastage }, m));
                o.moves.push(m);
                if (isOpen(o)) {
                    if (p.type === 'issue' && o.status === 'pending_approval') o.status = 'in_production';
                    if (p.type === 'receive') o.status = notReceived(o).length ? 'in_production' : 'ready';
                }
                break;
            }
            case 'order.status': o.status = p.status; break;
            case 'order.hallmark': o.status = 'at_hallmark'; o.hallmark = on; o.hallmark_back = null; break;
            case 'order.hallmark_back': o.status = 'ready'; o.hallmark_back = on; if (p.huid) o.huid = p.huid; break;
        }
    }
    function fromForm(e, touch) {
        const p = e.payload;
        return {
            id: e.result?.id || e.local, local: e.local, no: e.result?.no || e.temp, unsynced: e.status !== 'done', name: p.customer_name || p.customer_phone, phone: p.customer_phone, date: dateOf(e.at), due: p.expected_delivery,
            status: 'pending_approval', metal: p.metal_type, purity: p.purity, touch: touch[p.purity] || 100, weight: p.items.some(i => i.weight > 0) ? r3(p.items.reduce((s, i) => s + i.weight, 0)) : p.estimated_weight,
            items: p.items.map(i => ({ name: i.name, weight: i.weight, notes: i.notes, karigar: null })), design: p.design_notes, stones: p.stone_details, rate: p.locked_rate, rate_type: p.rate_type,
            wastage: p.wastage_type === 'fixed' ? (p.wastage_g > 0 ? 'Wastage ' + g(p.wastage_g) : '') : (p.wastage_pct > 0 ? 'Wastage ' + pct(p.wastage_pct) : ''), making: p.making_charge, making_type: p.making_charge_type,
            estimate: p.estimated_amount, assigned: null, hallmark: null, hallmark_back: null, huid: null, photos: (e.photos || []).length, photoKeys: e.photos || [],
            payments: p.advance > 0 ? [{ no: '', amount: p.advance, method: p.method, date: dateOf(e.at), ref: p.reference, old: oldLine(p, p.metal_type, p.purity), booking: true }] : [], moves: [], samples: [], failed: e.status === 'failed' ? e.error : '',
        };
    }
    function view(snap, entries) {
        const live = entries.filter(e => !e.inSnap), ids = {}, photoKeys = {};
        entries.forEach(e => { if (e.status === 'done' && e.local) ids[e.local] = e.result.id; if (e.type === 'order.create' && e.status === 'done') photoKeys[e.result.id] = e.photos; });
        const ref = r => ids[r] ?? r;
        const orders = clone(snap.orders || []);
        orders.forEach(o => { if (photoKeys[o.id]?.length === o.photos) o.photoKeys = photoKeys[o.id]; });
        const karigars = clone(snap.karigars || []), holdings = {};
        Object.entries(snap.holdings || {}).forEach(([k, h]) => { holdings[k] = { Gold: h.Gold || 0, Silver: h.Silver || 0 }; });
        live.forEach(e => {
            if (e.type === 'karigar.create' && !karigars.some(k => k.id === ref(e.local) || (k.phone && k.phone === e.payload.phone)))
                karigars.push({ id: ref(e.local), name: e.payload.name, phone: e.payload.phone, work: e.payload.specialization || '', unsynced: e.status !== 'done', failed: e.status === 'failed' });
            if (e.type === 'order.create' && !orders.some(o => o.id === ref(e.local))) orders.unshift(fromForm(e, snap.touch || {}));
            if (!e.type.startsWith('order.') || e.type === 'order.create' || e.status === 'failed') return;
            const o = orders.find(x => x.id === ref(e.payload.order));
            if (!o) return;
            apply(o, e, ref);
            if (e.status !== 'done') o.unsynced = true;
            if (e.type === 'order.metal') {
                const m = o.moves[o.moves.length - 1];
                (holdings[m.karigar] = holdings[m.karigar] || { Gold: 0, Silver: 0 })[m.metal] += m.signed;
            }
        });
        orders.forEach(o => {
            o.advance = r2(o.payments.reduce((s, p) => s + p.amount, 0));
            o.pending = Math.max(0, r2(o.estimate - o.advance));
            o.title = o.items.map(i => i.name).join(', ');
        });
        karigars.forEach(k => {
            const h = holdings[k.id] || { Gold: 0, Silver: 0 };
            k.holds = { Gold: settle(h.Gold), Silver: settle(h.Silver) };
            k.work_orders = [];
            const need = { Gold: 0, Silver: 0 };
            orders.forEach(o => {
                const mine = making(o, k.id);
                if (!mine.length) return;
                let w = mine.reduce((s, i) => s + (+o.items[i].weight || 0), 0);
                if (w <= 0 && mine.length === o.items.length) w = +o.weight || 0;
                need[o.metal] += w * o.touch / 100;
                k.work_orders.push({ id: o.id, no: o.no, names: mine.map(i => o.items[i].name).join(', '), weight: w, metal: o.metal, purity: o.purity, due: o.due });
            });
            k.give = { Gold: settle(need.Gold - k.holds.Gold), Silver: settle(need.Silver - k.holds.Silver) };
        });
        return { orders, karigars };
    }

    // ---- Messages and slips (same wording as the PC) ----
    const sign = shop => shop.name + (shop.phone ? `\nPh: ${shop.phone}` : '');
    const readyMessage = (o, shop) => [`Dear ${o.name || 'Customer'},`, '', `Your order *${o.no}* is ready for delivery.`, (o.items.length > 1 ? 'Items: ' : 'Item: ') + o.title, '',
        'Please collect it within 5 days. The final bill is made on the actual weight' + (o.rate_type === 'delivery' ? ' at the gold rate of the day of delivery.' : '.'), '', 'Thank you,', sign(shop)].join('\n') + (shop.invite || '');
    function work(o, k) {
        let mine = o.items.map((_, i) => i).filter(i => o.items[i].karigar === k.id);
        if (!mine.length) mine = o.items.map((_, i) => i);
        return { mine, weight: mine.length < o.items.length ? mine.reduce((s, i) => s + (+o.items[i].weight || 0), 0) : +o.weight || 0 };
    }
    function karigarMessage(o, k, shop) {
        const { mine, weight } = work(o, k), many = o.items.length > 1, out = [`*Work order ${o.no}*`, 'Karigar: ' + k.name];
        if (o.due) out.push(`Needed by: *${day(o.due)}*`);
        out.push('');
        mine.forEach(i => { const it = o.items[i]; out.push(`*${many ? i + 1 + '. ' : ''}${it.name}*` + (many && it.weight > 0 ? ' - ' + g(it.weight) : '')); if (it.notes) out.push(it.notes); });
        if (o.design) out.push('Design: ' + o.design);
        out.push('', `Metal: ${o.metal} ${o.purity} (${pct(o.touch)})`);
        if (weight > 0) out.push('Approx. weight: ' + g(weight));
        if (o.stones) out.push('Stones: ' + o.stones);
        o.samples.filter(s => s.karigar === k.id).forEach(s => out.push('Sample given (return with piece): ' + s.text));
        o.moves.filter(m => m.karigar === k.id && m.type === 'issue').forEach(m => out.push(`Metal given ${day(m.date)}: ${m.metal} ${g(m.weight)} @ ${pct(m.purity)}`));
        out.push('', sign(shop));
        return out.join('\n');
    }
    const thermal = (title, body) => `<!DOCTYPE html><meta charset="utf-8"><title>${esc(title)}</title><style>@page{margin:2mm}*{box-sizing:border-box;color:#000}body{margin:0;width:72mm;font:600 12px/1.35 Arial,sans-serif}b,.big{font-weight:800}.big{font-size:15px}.c{text-align:center}.r{display:flex;justify-content:space-between;gap:6px}.r>:last-child{text-align:right}.d{border-top:1.5px dashed #000;margin:4px 0}.pre{white-space:pre-line}.box{border:2px solid #000;padding:4px 5px;margin-top:4px}img{width:100%;max-height:70mm;object-fit:contain;margin-top:4px;filter:grayscale(1) contrast(1.3)}</style>${body}`;
    const row = (a, b, big) => `<div class="r${big ? ' big' : ''}"><span>${esc(a)}</span><b>${esc(b)}</b></div>`;
    function jobSlip(o, k, photos) {
        const { mine, weight } = work(o, k), many = o.items.length > 1, bal = balance(o, k.id);
        return thermal('Job slip ' + o.no, `<div class="c big">KARIGAR JOB SLIP<br>${esc(o.no)}</div><div class="d"></div>${row('Karigar', k.name)}${k.phone ? row('Mobile', k.phone) : ''}${row('Given on', day(o.assigned))}${o.due ? row('Needed by', day(o.due)) : ''}<div class="d"></div>`
            + mine.map(i => row((many ? i + 1 + '. ' : '') + o.items[i].name, many && o.items[i].weight > 0 ? g(o.items[i].weight) : '', true) + (o.items[i].notes ? `<div>${esc(o.items[i].notes)}</div>` : '')).join('')
            + (o.design ? `<div class="pre">${esc(o.design)}</div>` : '') + photos.map(p => `<img src="${esc(p)}">`).join('')
            + `<div class="box">${row('Metal', `${o.metal} ${o.purity} (${pct(o.touch)})`)}${weight > 0 ? row('Approx. weight', g(weight)) : ''}${o.stones ? row('Stones', o.stones) : ''}</div>`
            + o.samples.filter(s => s.karigar === k.id).map(s => `<div class="box">Sample given (return with piece): ${esc(s.text)}</div>`).join('')
            + o.moves.filter(m => m.karigar === k.id && m.type === 'issue').map(m => row(`Given ${day(m.date)} · ${pct(m.purity)}`, g(m.weight))).join('')
            + ['Gold', 'Silver'].filter(m => bal[m]).map(m => row(`${m} ${bal[m] > 0 ? 'with karigar' : 'to give'} (fine)`, g(Math.abs(bal[m])))).join(''));
    }
    const orderNo = o => [typeof o.id === 'string' ? 'Temporary No' : 'Order No', o.no];
    const terms = o => ['The order will be given for work only after <b>70% of the estimated amount</b> is paid as advance.',
        o.rate_type === 'delivery' ? "The gold / silver rate <b>on the day of delivery</b> will be charged. The rate and amount shown here are today's estimate only."
            : `The gold / silver rate is <b>fixed at the time of ordering</b>${o.rate > 0 ? ` (${inr(o.rate, 2)}/g)` : ''} and will not change later, even if the market price goes up or down.`,
        'Final amount is on the actual weight at delivery. The advance is adjusted in the final bill.'];
    /** A5 order confirmation with the advance paid, one page, like the PC. Margins are in the page itself: Android may ignore @page ones. */
    function orderA5(o, shop, photos) {
        const r = (a, b, c = '') => `<div class="r ${c}"><span>${esc(a)}</span><span>${esc(b)}</span></div>`, many = o.items.length > 1, cut = s => { s = String(s || ''); return s.length > 300 ? s.slice(0, 300) + '...' : s; };
        const older = o.payments.length > 4 ? o.payments.slice(0, -3) : [], last = o.payments.slice(older.length);
        return `<!DOCTYPE html><meta charset="utf-8"><title>Order ${esc(o.no)}</title><style>@page{size:A5;margin:0}*{box-sizing:border-box;color:#000}body{margin:0;padding:8mm;width:148mm;font:11px/1.35 Arial,sans-serif}.c{text-align:center}.r{display:flex;justify-content:space-between;gap:8px}.r>:last-child{text-align:right;white-space:nowrap}h1{font-size:18px;margin:0;text-transform:uppercase}.b{font-weight:800}.m{font-size:13px;font-weight:800}.l{font-size:14px;font-weight:800}.s{border-bottom:1px solid #bbb;padding:6px 0}.tb .r{border-bottom:1px solid #ddd;padding:3px 0}.sum{width:72mm;flex:none;border:2px solid #000;padding:6px}.sum hr{border:0;border-top:1px solid #888;margin:4px 0}.t{margin-top:10px;border:1px solid #888;padding:6px;font-size:10px}.p{display:flex;gap:5px}.p img{width:20mm;height:20mm;object-fit:cover;border:1px solid #888}.pre{white-space:pre-line}.logo{display:block;margin:0 auto 4px;height:60px;max-width:220px;object-fit:contain}.g{border-top:1px solid #000;padding:3px 14px 0}</style>
<div class="c" style="border-bottom:2px solid #000;padding-bottom:6px">${shop.logo ? `<img class="logo" src="${esc(shop.logo)}">` : ''}<h1>${esc(shop.name)}</h1>${esc(shop.place || shop.address)}${shop.phone ? '<br>Ph: ' + esc(shop.phone) : ''}<br><span class="b" style="display:inline-block;border:1px solid #000;padding:2px 10px;margin-top:5px;letter-spacing:1px">CUSTOM ORDER CONFIRMATION</span></div>
<div class="r s"><div>Customer<br><span class="m">${esc(o.name)}</span><br>Ph: ${esc(o.phone)}</div><div>${orderNo(o)[0]}: <span class="m">${esc(o.no)}</span>${o.old_no ? `<br>Old bill No: <b>${esc(o.old_no)}</b>` : ''}<br>Order date: ${day(o.date)}${o.due ? `<br>Delivery by: <b>${day(o.due)}</b>` : ''}</div></div>
<div class="s" style="display:flex;gap:10px"><div style="flex:1">${many ? `<div class="m">${o.items.length} items</div>` : ''}${o.items.map((i, n) => `<div class="r"><span><span class="${many ? 'b' : 'm'}">${many ? n + 1 + '. ' : ''}${esc(i.name)}</span>${i.notes ? ' - ' + esc(i.notes) : ''}</span><span>${many && i.weight > 0 ? g(i.weight) : ''}</span></div>`).join('')}<div class="b">${esc(o.metal + ' ' + o.purity)}</div>${o.design ? `<div class="pre">${esc(cut(o.design))}</div>` : ''}</div>${photos.length ? `<div class="p">${photos.slice(0, 3).map(p => `<img src="${esc(p)}">`).join('')}</div>` : ''}</div>
<div style="display:flex;gap:10px;align-items:flex-start;margin-top:6px"><div class="tb" style="flex:1">${r(many ? 'Total approx. weight' : 'Approx. weight', o.weight > 0 ? g(o.weight) : '-')}${r(o.rate_type === 'delivery' ? 'Rate / g (today, final at delivery-day rate)' : 'Rate / g (fixed at ordering)', o.rate > 0 ? inr(o.rate, 2) : '-')}${r('Wastage', String(o.wastage || '-').replace(/^Wastage /, ''))}${r('Making charge', o.making > 0 ? inr(o.making, 2) + (o.making_type === 'fixed' ? ' (fixed)' : ' / g') : '-')}</div>
<div class="sum">${r('Estimated amount', inr(o.estimate, 2), 'm')}${o.payments.length ? '<hr>' + (older.length ? r(older.length + ' earlier advances', inr(older.reduce((s, p) => s + p.amount, 0), 2)) : '') + last.map(p => `<div class="r"><span>${day(p.date)} · ${esc(p.old ? p.old.split(' = ')[0] : METHODS[p.method] || p.method)}${p.no ? '<br>' + esc(p.no) : ''}</span><span>${inr(p.amount, 2)}</span></div>`).join('') + r('Advance paid', inr(o.advance, 2), 'b') + '<hr>' + r('Balance (estimate)', inr(o.pending, 2), 'l') : ''}</div></div>
<div class="t"><b>TERMS &amp; CONDITIONS</b>${terms(o).concat('Please bring this confirmation at delivery.').map((t, i) => `<div>${i + 1}. ${t}</div>`).join('')}</div>
<div class="r" style="margin-top:34px"><span class="g">Customer signature</span><span class="g">For ${esc(shop.name)}</span></div><div class="c b" style="margin-top:8px">Thank you!</div>`;
    }
    /** Thermal receipt of an advance paid after booking. */
    function advanceSlip(o, p) {
        return thermal('Advance ' + (p.no || o.no), `<div class="c big">ESTIMATE</div><div class="c"><b>ORDER ADVANCE RECEIPT</b></div><div class="d"></div>${row(...orderNo(o))}${row('Date', day(p.date))}${row('Name', o.name)}${row('Mobile', o.phone)}<div class="d"></div>`
            + o.items.map(i => row(i.name, '')).join('') + row('Metal', o.metal + ' ' + o.purity) + (o.due ? row('Delivery date', day(o.due)) : '')
            + `<div class="box"><b>AMOUNT RECEIVED</b><div class="big" style="text-align:right">${inr(p.amount, 2)}</div>${p.no ? row('Receipt', p.no) : ''}${row('Mode', (METHODS[p.method] || p.method) + (p.ref ? ' · ' + p.ref : ''))}${p.old ? `<div>${esc(p.old)}</div>` : ''}</div>`
            + `<div class="box">${row('Estimated amount', inr(o.estimate, 2))}${row('Advance paid', inr(o.advance, 2))}<div class="d"></div>${row('PENDING', inr(o.pending, 2), true)}</div><div class="d"></div>${terms(o).map((t, i) => `<div>${i + 1}. ${t}</div>`).join('')}<div class="c"><b>Thank you!</b></div>`);
    }
    const hallmarkSlip = o => thermal('Hallmark ' + o.no, `<div class="big">${esc(o.no)}<br>${esc(o.name)}<br>${esc(o.phone)}</div><div class="d"></div>${o.items.map(i => `<div class="big">${esc(i.name)}</div>`).join('')}`);
    /** Estimate (thermal, no shop name) or tax invoice (A5), from the bill as entered and the figures the PC returned. */
    function billSlip(e, shop) {
        const b = e.form, t = totals(b), r = e.result || {}, rows = b.rows.filter(x => +x.weight > 0), no = r.no || e.temp, on = day(dateOf(e.at)), total = r.total ?? t.total, paid = paidTotal(b, t.total);
        const pays = b.payments.map((p, j) => [METHODS[p.method], payAmount(b, j, t.total)]).filter(p => p[1] > 0);
        if (!b.gst) {
            return thermal('Estimate ' + no, `<div class="c big">ESTIMATE</div>${row('No.', no)}${row('Date', on)}${b.name ? row('Name', b.name) : ''}<div class="d"></div>`
                + rows.map(x => { const l = line(x, false); return row(`${x.name || x.metal + ' Ornament'} ${x.purity}`, inr(l.taxable)) + `<div>${g(x.weight)}${+x.stone > 0 ? ' - stone ' + g(x.stone) : ''} @ ${inr(x.rate)}${l.wastageWt > 0 ? ' · wastage ' + g(l.wastageWt) : ''}${l.making > 0 ? ' · MC ' + inr(l.making) : ''}</div>`; }).join('')
                + '<div class="d"></div>' + (+b.discount > 0 ? row('Discount', '- ' + inr(b.discount)) : '') + b.exchange.filter(x => +x.weight > 0).map(x => row(`Old ${x.metal} ${g(x.weight)}`, '- ' + inr(exAmount(x)))).join('')
                + row('Total', inr(total), true) + pays.map(p => row(p[0], inr(p[1]))).join('') + (total - paid > 0.5 ? row('Balance', inr(total - paid), true) : ''));
        }
        const inter = b.gstType === 'inter', td = (v, a) => `<td${a ? ' class="n"' : ''}>${esc(v)}</td>`;
        return `<!DOCTYPE html><meta charset="utf-8"><title>${esc(no)}</title><style>@page{size:A5;margin:8mm}body{font:11px/1.4 Arial,sans-serif;color:#000;margin:0}h1{font-size:17px;margin:0}table{width:100%;border-collapse:collapse;margin:8px 0}th,td{border:1px solid #888;padding:4px;text-align:left}.n{text-align:right}.r{display:flex;justify-content:space-between;gap:12px}.t{margin-left:auto;width:60%}.big{font-size:14px;font-weight:bold}</style>
<div class="r"><div><h1>${esc(shop.name)}</h1>${esc(shop.address)}<br>${shop.phone ? 'Ph: ' + esc(shop.phone) + '<br>' : ''}GSTIN: <b>${esc(shop.gstin)}</b></div><div class="n"><b>TAX INVOICE</b><br>${esc(no)}<br>${on}</div></div><hr>
<div><b>Billed to: ${esc(b.b2b ? b.company : b.name || 'Cash Customer')}</b>${b.b2b ? `<br>GSTIN: <b>${esc(b.gstin)}</b><br>${esc(b.address)}` : ''}${b.phone ? '<br>' + esc(b.phone) : ''}<br>Supply: ${inter ? 'Inter-state' : 'Intra-state'}</div>
<table><tr><th>Item</th><th>HSN</th><th class="n">Gross g</th><th class="n">Net g</th><th class="n">Rate</th><th class="n">Wastage</th><th class="n">Making</th><th class="n">Taxable</th></tr>${rows.map(x => { const l = line(x, true); return '<tr>' + td(`${x.name || x.metal + ' Ornament'} (${x.metal} ${x.purity})`) + td('7113') + td((+x.weight).toFixed(3), 1) + td(l.net.toFixed(3), 1) + td(inr(x.rate, 2), 1) + td(inr(l.wastage, 2), 1) + td(inr(l.making, 2), 1) + td(inr(l.taxable, 2), 1) + '</tr>'; }).join('')}</table>
<div class="t">${[[+b.discount > 0 && 'Discount', '- ' + inr(b.discount, 2)], ['Taxable value', inr(t.taxable, 2)], [!inter && 'CGST @ 1.5%', inr(r.cgst ?? t.tax / 2, 2)], [!inter && 'SGST @ 1.5%', inr(r.sgst ?? t.tax / 2, 2)], [inter && 'IGST @ 3%', inr(r.igst ?? t.tax, 2)], ['Round off', inr(r.round ?? t.round, 2)]].filter(x => x[0]).map(x => `<div class="r"><span>${x[0]}</span><span>${x[1]}</span></div>`).join('')}<div class="r big"><span>Total</span><span>${inr(total, 2)}</span></div>${pays.map(p => `<div class="r"><span>${esc(p[0])}</span><span>${inr(p[1], 2)}</span></div>`).join('')}${total - paid > 0.5 ? `<div class="r"><b>Balance</b><b>${inr(total - paid, 2)}</b></div>` : ''}</div>`;
    }

    root.Core = { r2, r3, inr, g, pct, day, dateOf, clone, STATUS, METHODS, line, exAmount, totals, payAmount, paidTotal, gstinOk, billError, billPayload, estimate, oldMetal, advanceError, advancePayload, advanceAmount,
        orderError, orderPayload, isOpen, signedFine, balance, karigarIds, notReceived, making, assignError, moveError, view, readyMessage, karigarMessage, jobSlip, orderA5, advanceSlip, hallmarkSlip, billSlip };
})(typeof window === 'undefined' ? globalThis : window);
