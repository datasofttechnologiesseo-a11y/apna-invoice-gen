/* ------------------------------------------------------------------
 * Working without internet.
 *
 * Reading: the service worker keeps a copy of the pages the server allows
 * (App\Support\Offline) and shows it when the network cannot be reached.
 * The main ones, and the item list, are fetched ahead from here.
 *
 * Writing: a new invoice, quotation, customer, item, expense, purchase, cash
 * memo or payment made offline is kept in this browser (IndexedDB) and sent
 * when the connection returns, oldest first, each with an id of its own so
 * the server saves it once however often it is sent. An invoice gets its
 * number from the server then: two devices numbering by themselves would
 * break the series. An entry the server refuses stays in the list with the
 * reason, to be corrected.
 *
 * Entries carry the key of the person and business they were made under, and
 * are only ever sent under the same key.
 * ---------------------------------------------------------------- */
const meta = (() => { try { return JSON.parse(document.querySelector('meta[name="offline"]').content); } catch (e) { return null; } })();
const PAGES = 'apna-pages';
const KEY_URL = '/__offline-key';
const root = document.documentElement;

const KINDS = [
    [/^\/invoices$/, 'Invoice'], [/^\/quotations$/, 'Quotation'], [/^\/customers$/, 'New customer'], [/^\/products$/, 'New item'],
    [/^\/finance\/expenses$/, 'Expense'], [/^\/finance\/cash-memos$/, 'Cash memo'], [/^\/purchases$/, 'Purchase invoice'],
    [/^\/invoices\/\d+\/payments$/, 'Payment received'],
];
const uuid = () => (crypto.randomUUID ? crypto.randomUUID()
    : [...crypto.getRandomValues(new Uint8Array(16))].map((b) => b.toString(16).padStart(2, '0')).join(''));
const rupees = (n) => '₹' + (Number(n) || 0).toLocaleString('en-IN', { maximumFractionDigits: 2 });
const wait = (ms) => new Promise((r) => setTimeout(r, ms));

/* The store in the browser. */
let opened;
const db = () => opened ||= new Promise((ok, no) => {
    const r = indexedDB.open('apna-offline', 1);
    r.onupgradeneeded = () => { r.result.createObjectStore('entries', { keyPath: 'id' }); r.result.createObjectStore('ids'); };
    r.onsuccess = () => ok(r.result);
    r.onerror = () => { opened = null; no(r.error); };
});
const run = async (store, mode, fn) => {
    const tx = (await db()).transaction(store, mode);
    const req = fn(tx.objectStore(store));
    return new Promise((ok, no) => { tx.oncomplete = () => ok(req.result); tx.onerror = tx.onabort = () => no(tx.error); });
};
const all = () => run('entries', 'readonly', (s) => s.getAll());
const every = async () => (await all()).filter((e) => e.key === meta?.key).sort((a, b) => a.n - b.n);
const save = (e) => run('entries', 'readwrite', (s) => s.put(e));
const drop = (id) => run('entries', 'readwrite', (s) => s.delete(id));
const realId = (temp) => run('ids', 'readonly', (s) => s.get(temp));

const onCopy = () => 'offlineCopy' in root.dataset;

/* Can Apna Invoice be reached? A phone on a dead Wi-Fi says it is online, so
 * ask. No answer in time means slow, not gone: the form is then sent as usual. */
const reachable = async () => {
    try {
        await fetch('/up?' + Date.now(), { method: 'HEAD', cache: 'no-store', signal: AbortSignal.timeout ? AbortSignal.timeout(6000) : undefined });
        return true;
    } catch (e) {
        return e.name === 'TimeoutError' && navigator.onLine !== false && !onCopy();
    }
};

const kept = async (path) => { try { return await (await caches.open(PAGES)).match(path); } catch (e) { return undefined; } };
window.apnaOffline = {
    onCopy,
    hasCopy: async (url) => !! (await kept(url.pathname + url.search) || (/\/create$/.test(url.pathname) && await kept(url.pathname))),
};

const state = {
    entries: [], elsewhere: 0, drafts: [], copyAt: root.dataset.offlineCopy || '', open: false, saved: '', busy: false,
    when(at) {
        const d = new Date(at);
        const time = d.toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit' });
        return d.toDateString() === new Date().toDateString() ? 'today, ' + time : d.toLocaleDateString('en-IN', { day: 'numeric', month: 'short' }) + ', ' + time;
    },
    summary() {
        const bad = this.entries.filter((e) => e.error).length;
        const n = this.entries.length;
        if (this.busy) return 'Sending ' + n + (n === 1 ? ' entry…' : ' entries…');
        if (bad) return bad + (bad === 1 ? ' entry needs' : ' entries need') + ' a correction before it can be saved.';
        return n + (n === 1 ? ' entry is' : ' entries are') + ' on this device, to be sent when the internet is back.';
    },
    async refresh() {
        try { this.entries = await every(); this.elsewhere = (await all()).length - this.entries.length; } catch (e) { this.entries = []; this.elsewhere = 0; }
        try { this.drafts = JSON.parse(localStorage.getItem('offlineDrafts:' + meta?.key) || '[]'); } catch (e) { /* blocked */ }
    },
    // Bills sent but not issued stay on screen until the person has seen them.
    keepDrafts(list) {
        this.drafts = list;
        try { list.length ? localStorage.setItem('offlineDrafts:' + meta.key, JSON.stringify(list)) : localStorage.removeItem('offlineDrafts:' + meta.key); } catch (e) { /* blocked */ }
    },
    close() { this.open = false; if (this.saved) location.assign(this.saved); },
    async retry(e) { await save({ ...plain(e), error: '', tries: 0 }); await this.refresh(); send(true); },
    async remove(e) {
        if (! confirm('Delete this ' + e.label.toLowerCase() + '? It has not been sent and cannot be brought back.')) return;
        await drop(e.id);
        await this.refresh();
    },
    // Corrected by hand, it is saved the way the form then asks: no issuing by itself.
    async fix(e) { await save({ ...plain(e), issue: false }); this.open = false; this.saved = ''; location.assign(e.page + (e.page.includes('?') ? '&' : '?') + 'waiting=' + encodeURIComponent(e.id)); },
    print(e) { slip(plain(e)); },
};
// Alpine hands out proxies; IndexedDB takes plain objects only.
const plain = (e) => JSON.parse(JSON.stringify(e));
const store = () => window.Alpine?.store('offline') || state;
document.addEventListener('alpine:init', () => window.Alpine.store('offline', state));

const note = (text, tone = 'on') => {
    const el = document.createElement('div');
    el.className = 'net-note';
    el.setAttribute('role', 'status');
    el.dataset.tone = tone;
    el.textContent = text;
    document.body.appendChild(el);
    setTimeout(() => el.remove(), 7000);
};

/* What the list says about an entry. */
function describe(form, fields, label) {
    const get = (name) => fields.find(([k]) => k === name)?.[1] || '';
    const d = window.Alpine && form.closest('[x-data]') ? window.Alpine.$data(form.closest('[x-data]')) : null;
    const text = (sel) => { const s = form.querySelector(sel); return s?.tagName === 'SELECT' ? s.selectedOptions[0]?.textContent.trim() : ''; };
    const party = {
        Invoice: d?.customerCombo?.search, Quotation: text('[name="customer_id"]'), 'New customer': get('name'), 'New item': get('name'),
        Expense: get('vendor_name') || get('description'), 'Cash memo': get('seller_name'), 'Purchase invoice': get('bill_number'),
        'Payment received': (document.querySelector('h1')?.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 60),
    }[label] || '';
    const total = d?.totals?.grandTotal ?? d?.totals?.grand ?? null;
    const amount = total ? rupees(total) : get('amount') && label !== 'New item' ? rupees(get('amount')) : '';
    const bill = label === 'Invoice' && d?.items ? {
        business: document.querySelector('[data-business-name]')?.textContent.trim() || '', customer: d.customerCombo?.search || '', date: get('invoice_date'),
        lines: d.items.filter((i) => d.rowHasContent(i)).map((i) => [i.description, i.quantity, i.unit || '', i.rate, i.gst_rate, i.total]),
        discount: d.totals.discount, taxable: d.totals.subtotal, tax: d.totals.totalTax + (d.totals.cess || 0), total: d.totals.grandTotal,
    } : null;
    return { party, amount, slip: bill };
}

/* A paper for the customer at the counter. It is not the tax invoice and says so. */
function slip({ slip: b, at }) {
    const esc = (v) => String(v ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
    const num = (v) => (Number(v) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const f = document.createElement('iframe');
    f.style.cssText = 'position:fixed;width:0;height:0;border:0;right:0;bottom:0';
    f.srcdoc = `<!doctype html><meta charset="utf-8"><title>Estimate</title><style>body{font:13px/1.45 Inter,Arial,sans-serif;color:#000;margin:0;max-width:180mm}
        h1{font-size:17px;margin:0}p{margin:2px 0}table{width:100%;border-collapse:collapse;margin:10px 0}th,td{padding:4px 3px;border-bottom:1px solid #999;text-align:right;vertical-align:top}
        th:first-child,td:first-child{text-align:left}.t td{border:0;padding:2px 3px}.g td{font-weight:700;font-size:15px;border-top:1px solid #000}small{color:#333}@page{margin:10mm}</style>
        <h1>${esc(b.business)}</h1><p><b>Estimate</b> · ${esc(new Date(at).toLocaleString('en-IN', { dateStyle: 'medium', timeStyle: 'short' }))}</p><p>For ${esc(b.customer)}</p>
        <table><tr><th>Item</th><th>Qty</th><th>Rate</th><th>GST</th><th>Amount</th></tr>${b.lines.map((l) => `<tr><td>${esc(l[0])}</td><td>${esc(l[1])} ${esc(l[2])}</td><td>${num(l[3])}</td><td>${esc(l[4])}%</td><td>${num(l[5])}</td></tr>`).join('')}</table>
        <table class="t">${b.discount > 0 ? `<tr><td>Discount</td><td>${num(b.discount)}</td></tr>` : ''}<tr><td>Before GST</td><td>${num(b.taxable)}</td></tr><tr><td>GST</td><td>${num(b.tax)}</td></tr><tr class="g"><td>Total</td><td>₹${num(b.total)}</td></tr></table>
        <small>This is not a tax invoice. The invoice with its number follows.</small>`;
    f.onload = () => { f.contentWindow.focus(); f.contentWindow.print(); setTimeout(() => f.remove(), 60000); };
    document.body.appendChild(f);
}

const keep = async (entry) => {
    await save({ key: meta.key, at: new Date().toISOString(), n: Date.now() + Math.random(), error: '', ...entry });
    // Ask the browser not to clear this to make room.
    navigator.storage?.persist?.().catch(() => {});
    await store().refresh();
};

/* A form on its way without internet: keep it. First of all submit handlers. */
let through = false;
document.addEventListener('submit', async (e) => {
    const form = e.target;
    if (! meta || through || ! (form instanceof HTMLFormElement) || e.defaultPrevented || ! window.indexedDB) return;
    if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') return;
    const url = new URL(form.getAttribute('action') || location.href, location.href);
    if (url.pathname === '/logout') return leaving(e, form);
    if (form.querySelector('input[name="_method"]') || form.querySelector('input[name="_offline_id"]')) return;
    const label = KINDS.find(([path]) => path.test(url.pathname))?.[1];
    if (! label || [...form.querySelectorAll('input[type="file"]')].some((f) => f.files.length)) return;

    e.preventDefault();
    e.stopImmediatePropagation();
    const submitter = e.submitter;
    if (form.dataset.checking) return;
    form.dataset.checking = '1';
    try {
        if (! onCopy() && await reachable()) {
            through = true;
            try { form.requestSubmit(submitter?.form === form ? submitter : undefined); } finally { through = false; }
            return;
        }
        const data = new FormData(form);
        if (['Invoice', 'Quotation'].includes(label) && ! data.get('customer_id')) {
            note('Select a customer first.', 'off');
            form.querySelector('[id*="customer"]:not([type="hidden"])')?.scrollIntoView({ block: 'center' });
            return;
        }
        if (submitter?.name) data.append(submitter.name, submitter.value);
        const action = data.get('post_save_action');
        const fields = [...data.entries()].filter(([k]) => ! ['_token', 'post_save_action'].includes(k))
            // The form's own key goes along: if a first try did reach the server, this one is known as its repeat.
            .map(([k, v]) => [k, String(v)]);
        const about = describe(form, fields, label);
        try {
            await keep({ id: uuid(), url: url.pathname, page: location.pathname + location.search, label, fields, issue: label === 'Invoice' && action === 'issue', ...about });
        } catch (err) {
            note('This browser has no room to keep the entry. What you typed is still here; send it when the internet is back.', 'off');
            return;
        }
        newKeys(form);
        try { Object.keys(localStorage).filter((k) => /^keptInvoice:.*:new$/.test(k)).forEach((k) => localStorage.removeItem(k)); } catch (err) { /* blocked */ }
        window.dispatchEvent(new Event('entry-kept'));
        const s = store();
        s.saved = /\/create$/.test(location.pathname) ? location.pathname : location.pathname + location.search;
        s.open = true;
    } finally {
        delete form.dataset.checking;
    }
}, true);

// Two bills may well be alike (cash sales): the next one from this page or copy is a new form.
const newKeys = (from) => from.querySelectorAll('input[name="form_key"]').forEach((i) => { i.value = uuid(); });

/* Logging out removes the copies. Entries not yet sent stay, for the next sign-in here. */
function leaving(e) {
    const n = store().entries.length;
    if (n && ! confirm(n + (n === 1 ? ' entry has' : ' entries have') + ' not been sent yet. They stay on this device and are sent when you sign in here again. Log out?')) {
        e.preventDefault();
        e.stopImmediatePropagation();
        return;
    }
    window.caches?.delete(PAGES);
    if (onCopy() || navigator.onLine === false) {
        // The server cannot be told now; it is, as soon as this browser reaches it again.
        e.preventDefault();
        e.stopImmediatePropagation();
        try { localStorage.setItem('offlineLogout', meta.key); } catch (err) { /* blocked */ }
        (async () => { try { await window.caches?.delete(PAGES); } catch (err) { /* blocked */ } location.replace('/dashboard'); })();
    }
}

/* Small requests the bill form makes: item search, new customer, new item. */
const plainFetch = window.fetch.bind(window);
const json = (data, status = 200) => new Response(JSON.stringify(data), { status, headers: { 'Content-Type': 'application/json' } });
window.fetch = async (input, init = {}) => {
    const url = new URL(typeof input === 'string' ? input : input.url || input, location.href);
    const post = (init.method || 'GET').toUpperCase() === 'POST';
    const search = ! post && url.pathname === '/products/search' && ! url.searchParams.has('all');
    const quick = post && { '/customers/quick-create': 'New customer', '/products/quick-create': 'New item' }[url.pathname];
    if (! meta || ! (search || quick)) return plainFetch(input, init);
    try {
        return await plainFetch(input, init);
    } catch (err) {
        if (err.name === 'TimeoutError' && ! onCopy() && navigator.onLine !== false) throw err;
        if (search) {
            const all = await kept('/products/search?all=1');
            const waiting = (await every()).filter((x) => x.label === 'New item' && x.temp).map((x) => x.made);
            const q = (url.searchParams.get('q') || '').toLowerCase();
            const list = [...waiting, ...(all ? await all.json() : [])];
            if (! all && ! waiting.length) throw err;
            const exact = (p) => (p.sku || '').toLowerCase() === q ? 0 : 1;
            return json(list.filter((p) => [p.name, p.sku, p.hsn_sac].some((v) => (v || '').toLowerCase().includes(q))).sort((a, b) => exact(a) - exact(b)).slice(0, 50));
        }
        const given = JSON.parse(init.body || '{}');
        if (! String(given.name || '').trim() || (quick === 'New customer' && ! given.state_id)) throw err;
        const id = uuid();
        const temp = 'offline-' + id;
        const state = quick === 'New customer' ? document.querySelector(`select option[value="${CSS.escape(String(given.state_id))}"]`)?.textContent.trim() || '' : '';
        const made = { ...given, id: temp, has_gstin: !! given.gstin, state_id: Number(given.state_id) || null, state_name: state.replace(/\s*\(\d+\)$/, ''), unit: given.unit || 'NOS', stock: null };
        await keep({ id, url: url.pathname, page: '', label: quick, party: given.name, amount: '', fields: Object.entries(given).filter(([, v]) => v !== null && v !== '').map(([k, v]) => [k, String(v)]), temp, made });
        return json(made, 201);
    }
};

/* Send what is waiting, oldest first. One tab at a time. */
let token = '';
const session = async (ids = []) => {
    const res = await plainFetch('/offline/session?ids=' + ids.join(','), { headers: { Accept: 'application/json' }, cache: 'no-store' });
    if (! res.ok) throw Object.assign(new Error('session'), { status: res.status });
    const data = await res.json();
    token = data.token;
    return data;
};
const postOne = async (id, path, fields, at) => {
    const body = new FormData();
    fields.forEach(([k, v]) => body.append(k, v));
    body.append('_token', token);
    const res = await plainFetch(path, { method: 'POST', body, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-Offline-Id': id, 'X-Offline-Key': meta.key, 'X-Offline-At': at } });
    let data = {};
    try { data = await res.json(); } catch (e) { /* no body */ }
    return { status: res.status, data };
};
const swap = async (fields) => {
    const out = [];
    for (const [k, v] of fields) {
        if (! /^offline-/.test(v)) { out.push([k, v]); continue; }
        const real = await realId(v);
        if (! real) return null;
        out.push([k, String(real)]);
    }
    return out;
};

async function sendAll(loud) {
    let list = await every();
    if (! list.length) return;
    const s = store();
    let now;
    try { now = await session(list.slice(0, 50).map((e) => e.id)); } catch (e) {
        if (loud) note([401, 419].includes(e.status) ? 'Sign in again to send what is waiting.' : 'Still no internet.', 'off');
        return;
    }
    if (now.key !== meta.key) return;
    s.busy = true;
    const done = [];
    const drafts = [];
    // The server failing on one entry must not hold up the others for ever.
    const failed = async (e, status) => {
        const tries = status === 500 ? (e.tries || 0) + 1 : 0;
        if (tries) await save({ ...e, tries, error: tries < 3 ? '' : 'The server could not save this. Send it again, or open and check it.' });
        return tries >= 3;
    };
    try {
        for (const [i, e] of list.entries()) {
            if (i && i % 50 === 0) now = await session(list.slice(i, i + 50).map((x) => x.id));
            if (now.key !== meta.key) break;
            let answer = now.done[e.id];
            if (! answer) {
                if (e.error) continue;
                const fields = await swap(e.fields);
                if (! fields) { await save({ ...e, error: 'Its new customer or item is not saved yet. Correct that one first, then send this again.' }); continue; }
                const { status, data } = await postOne(e.id, e.url, fields, e.at);
                if (status === 409 || status === 401) return;
                if (status === 419) { await session(); break; }
                if (status === 429 || status >= 500) { if (await failed(e, status)) continue; break; }
                if (status >= 400) { await save({ ...e, error: data.message || 'Not saved. Open it and check the details.' }); continue; }
                answer = data;
            }
            if (e.temp && answer.id) await run('ids', 'readwrite', (x) => x.put(answer.id, e.temp));
            let said = answer.message || e.label + ' saved.';
            const invoice = /\/invoices\/(\d+)/.exec(answer.url || '')?.[1];
            if (e.issue && invoice) {
                const issued = await postOne(e.id + ':i', `/invoices/${invoice}/finalize`, [], e.at);
                // The draft is safe; ask again.
                if ((issued.status >= 500 || issued.status === 429 || issued.status === 419) && ! await failed(e, issued.status)) break;
                if (issued.status < 400) said = issued.data.message;
                else {
                    drafts.push({ url: '/invoices/' + invoice, party: e.party, why: issued.status >= 500 ? 'Open it to issue it.' : issued.data.message || 'Open it to see why.' });
                    said = '';
                }
            }
            await drop(e.id);
            if (said) done.push(said);
        }
    } catch (e) { /* the connection went again: the rest waits */ } finally {
        s.busy = false;
        await s.refresh();
        if (drafts.length) s.keepDrafts([...plain(s.drafts), ...drafts]);
    }
    if (! done.length && drafts.length) prime(true);
    if (done.length) {
        note(done.length === 1 ? done[0] : done.length + ' entries sent. ' + done.slice(0, 3).join(' '));
        prime(true);
    }
}
const send = (loud = false) => meta && window.indexedDB && ! onCopy()
    && (navigator.locks ? navigator.locks.request('apna-offline-send', { ifAvailable: true }, (lock) => lock && sendAll(loud)) : sendAll(loud));

/* Keep the main pages ready: every two hours, and after entries are sent. */
async function prime(now = false) {
    const line = navigator.connection;
    if (! meta || ! window.caches || onCopy() || (line && (line.saveData || /2g/.test(line.effectiveType || '')))) return;
    const name = 'offlineReady:' + meta.key;
    try { if (! now && Date.now() - Number(localStorage.getItem(name) || 0) < 2 * 3600 * 1000 && await kept(KEY_URL)) return; } catch (e) { /* blocked */ }
    for (const path of meta.pages) {
        try {
            const res = await plainFetch(path, { headers: { Accept: path.includes('search') ? 'application/json' : 'text/html', 'X-Offline-Ready': '1' } });
            if (! res.ok || res.redirected || res.headers.get('X-Offline-Copy') !== meta.key) continue;
            let cache = await caches.open(PAGES);
            const held = await cache.match(KEY_URL);
            if (held && await held.text() !== meta.key) { await caches.delete(PAGES); cache = await caches.open(PAGES); }
            await cache.put(KEY_URL, new Response(meta.key));
            const headers = new Headers(res.headers);
            headers.set('X-Kept-At', new Date().toISOString());
            const text = await res.text();
            await cache.put(path, new Response(text, { status: 200, headers }));
            if (! path.includes('search')) (await navigator.serviceWorker?.ready)?.active?.postMessage({ assetsOf: text });
        } catch (e) { return; }
        await wait(400);
    }
    try { localStorage.setItem(name, String(Date.now())); } catch (e) { /* blocked */ }
}

/* A copy of a new-entry page still has the dates of the day it was kept. */
async function freshenCopy() {
    const made = new Date(root.dataset.offlineCopy);
    const days = Math.round((new Date(new Date().toDateString()) - new Date(made.toDateString())) / 86400000);
    if (/\/create$/.test(location.pathname) && days > 0) {
        const boxes = [...document.querySelectorAll('main input[type="date"]')].filter((b) => b.value);
        const moved = boxes.map((b) => { const d = new Date(b.value + 'T12:00:00'); d.setDate(d.getDate() + days); return d.toLocaleDateString('en-CA'); });
        // Twice: a due date may follow the first change by itself.
        for (let i = 0; i < 2; i++) {
            boxes.forEach((b, j) => {
                if (b.max && b.max < moved[j]) b.max = moved[j];
                if (b.value === moved[j]) return;
                b.value = moved[j];
                b.dispatchEvent(new Event('input', { bubbles: true }));
                b.dispatchEvent(new Event('change', { bubbles: true }));
            });
            await wait(50);
        }
    }
    newKeys(document);
    // Customers added offline are not in the copy.
    const form = document.querySelector('#invoice-form, form[action$="/quotations"]');
    const d = form && window.Alpine?.$data(form);
    if (d?.addCustomer) {
        for (const e of (await every()).filter((x) => x.temp && x.label === 'New customer')) d.addCustomer(e.made);
        if (d.clearCustomer) d.clearCustomer(); else d.customerId = '';
    }
}

/* The connection is back while a kept copy is on screen. */
let touched = false;
document.addEventListener('input', (e) => { if (e.isTrusted) touched = true; }, true);
async function backOnline() {
    if (onCopy()) {
        if (! await reachable()) return;
        if (! touched && ! store().open) { location.reload(); return; }
        try {
            await session();
            document.querySelectorAll('input[name="_token"]').forEach((i) => { i.value = token; });
            document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', token);
        } catch (e) { return; }
        delete root.dataset.offlineCopy;
        store().copyAt = '';
        note('Back online.');
    }
    send();
}

/* "Open and correct": send the entry as an ordinary form, so the page comes
 * back filled in, with what is wrong marked. The id goes along, so once it is
 * saved the entry leaves the list. */
async function correct() {
    const id = new URLSearchParams(location.search).get('waiting');
    if (id && ! onCopy()) {
        const e = (await every()).find((x) => x.id === id);
        history.replaceState(null, '', location.pathname);
        if (! e) return;
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = e.url;
        const add = (k, v) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = k; i.value = v; form.appendChild(i); };
        for (const [k, v] of e.fields) add(k, (/^offline-/.test(v) && await realId(v)) || v);
        add('_token', document.querySelector('meta[name="csrf-token"]').content);
        add('_offline_id', id);
        document.body.appendChild(form);
        form.submit();
        return true;
    }
    // Sent back with something still to correct: the server names the entry, on
    // this one page only, so no later form can carry its id.
    const fixing = meta.fixing && ! onCopy() && (await every()).find((x) => x.id === meta.fixing);
    if (! fixing) return;
    const form = [...document.querySelectorAll('form[method="POST" i]')].find((f) => new URL(f.action, location.href).pathname === fixing.url && ! f.querySelector('input[name="_method"]'));
    if (! form) return;
    const i = document.createElement('input');
    i.type = 'hidden'; i.name = '_offline_id'; i.value = fixing.id;
    form.appendChild(i);
}

if (meta) {
    window.addEventListener('load', async () => {
        // "Log out" was pressed without internet.
        let out; try { out = localStorage.getItem('offlineLogout'); if (! onCopy()) localStorage.removeItem('offlineLogout'); } catch (e) { /* blocked */ }
        const door = document.querySelector('form[action$="/logout"]');
        if (out === meta.key && door && ! onCopy()) { door.submit(); return; }
        await store().refresh();
        if (onCopy()) await freshenCopy();
        if (await correct()) return;
        send();
        setTimeout(() => prime(), 4000);
    });
    window.addEventListener('online', backOnline);
    setInterval(() => { if (! document.hidden && (onCopy() || store().entries.some((e) => ! e.error))) backOnline(); }, 20000);
    document.addEventListener('visibilitychange', () => { if (! document.hidden && store().entries.length) backOnline(); });
}
