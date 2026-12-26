{{--
    A copy of the half-typed invoice on this device, so a dropped connection,
    an expired sign-in or a closed tab does not lose it. Nothing leaves the
    browser. The copy is kept per user, business and invoice for three days and
    removed as soon as the invoice is saved (see keep-typing-clear) or on log out.

    Coming back to the form offers the copy; it is never put in by itself.
--}}
@php
    $keptKey = 'keptInvoice:' . auth()->id() . ':' . $company->id . ':' . ($invoice->exists ? $invoice->id . ':' . ($invoice->updated_at?->timestamp ?? 0) : ($invoice->isDebitNote() ? 'debit-' . $invoice->original_invoice_id : 'new'));
    $keptHasErrors = $errors->any();
@endphp
<div id="kept-invoice" hidden role="status"
     class="px-4 py-3 bg-accent-50 border border-accent-200 text-accent-900 rounded-xl flex flex-col sm:flex-row sm:items-center gap-3 text-sm">
    <p class="flex-1"><span class="font-semibold">You have an unsaved {{ $docWord }} here</span> <span data-kept-detail></span></p>
    <div class="flex gap-2">
        <button type="button" data-kept-use class="inline-flex items-center justify-center h-10 px-4 rounded-md text-sm font-semibold bg-brand-700 hover:bg-brand-800 text-white">Continue with it</button>
        <button type="button" data-kept-drop class="inline-flex items-center justify-center h-10 px-4 rounded-md text-sm font-semibold bg-white ring-1 ring-gray-300 text-gray-800 hover:bg-gray-50">Discard</button>
    </div>
</div>

@push('scripts')
<script>
(() => {
    const KEY = @json($keptKey);
    const MAX_AGE = 3 * 24 * 60 * 60 * 1000;
    // What the form keeps in Alpine rather than in the boxes themselves.
    const STATE = ['customerId', 'invoiceDate', 'dueDate', 'termDays', 'termsTouched', 'supplyType', 'reverseCharge',
        'discountMode', 'discountInput', 'keepLines', 'posOverride', 'shipToStateId'];
    const store = {
        get() { try { return JSON.parse(localStorage.getItem(KEY) || 'null'); } catch (e) { return null; } },
        set(v) { try { localStorage.setItem(KEY, JSON.stringify(v)); } catch (e) { /* full or blocked: the form works as before */ } },
        drop() { try { localStorage.removeItem(KEY); } catch (e) {} },
    };
    const start = () => {
        const form = document.getElementById('invoice-form');
        const box = document.getElementById('kept-invoice');
        const d = form && window.Alpine ? window.Alpine.$data(form) : null;
        if (!d || !box) return;

        // Plain boxes (notes, terms, transport...). The items and everything
        // in STATE are drawn from Alpine, so they are not repeated here.
        const plain = () => [...form.elements].filter((el) => el.name && !el.disabled
            && !/^(_token|_method|post_save_action|items\[|customer_id$)/.test(el.name)
            && !['submit', 'button', 'file'].includes(el.type));
        const started = () => !!d.customerId || d.items.some((i) => d.rowHasContent(i));
        const copy = () => ({
            at: Date.now(),
            state: Object.fromEntries(STATE.map((k) => [k, d[k]])),
            customer: d.customerCombo.search,
            items: d.items.map((i) => ({ ...i })),
            fields: plain().map((el) => [el.name, ['checkbox', 'radio'].includes(el.type) ? el.checked : el.value, el.type === 'radio' ? el.value : null]),
        });

        let touched = false; let last = ''; let timer;
        const keep = () => {
            if (!touched || !started()) return;
            const c = copy();
            const now = JSON.stringify({ ...c, at: 0 });
            if (now === last) return;
            last = now;
            store.set(c);
        };
        const soon = () => { touched = true; clearTimeout(timer); timer = setTimeout(keep, 800); };
        // Typing, and clicks that change lines (add, remove, pick an item).
        // The item list and dialogs sit outside the form, so listen on the page.
        ['input', 'change'].forEach((e) => form.addEventListener(e, soon));
        document.addEventListener('click', (e) => { if (touched || form.contains(e.target)) soon(); });
        form.addEventListener('submit', () => { touched = true; keep(); });
        window.addEventListener('pagehide', keep);

        const old = store.get();
        if (!old || !Array.isArray(old.items) || Date.now() - old.at > MAX_AGE) { if (old) store.drop(); return; }
        // Sent back by the server with errors: what was typed is already here.
        if (@json($keptHasErrors)) return;

        const lines = old.items.filter((i) => d.rowHasContent(i)).length;
        box.querySelector('[data-kept-detail]').textContent = 'from '
            + new Date(old.at).toLocaleString('en-IN', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' })
            + (old.customer ? ', for ' + old.customer : '') + ' (' + lines + (lines === 1 ? ' item).' : ' items).');
        box.hidden = false;
        box.querySelector('[data-kept-drop]').addEventListener('click', () => { store.drop(); box.hidden = true; });
        box.querySelector('[data-kept-use]').addEventListener('click', async () => {
            box.hidden = true;
            STATE.forEach((k) => { if (k in old.state) d[k] = old.state[k]; });
            d.customerCombo.search = old.customer || '';
            d.items = old.items.map((i) => ({ ...i, _uid: d._newUid() }));
            await d.$nextTick();
            const boxes = plain();
            old.fields.forEach(([name, value, radio]) => {
                const el = boxes.find((b) => b.name === name && (radio === null || b.value === radio));
                if (!el) return;
                if (['checkbox', 'radio'].includes(el.type)) el.checked = value; else el.value = value;
            });
            // Watchers may have reacted to the customer or the dates: the
            // kept values have the last word.
            await d.$nextTick();
            STATE.forEach((k) => { if (k in old.state) d[k] = old.state[k]; });
            d.recompute();
            touched = true;
        });
    };
    // After Alpine has set the form up.
    window.addEventListener('load', () => setTimeout(start, 0));
})();
</script>
@endpush
