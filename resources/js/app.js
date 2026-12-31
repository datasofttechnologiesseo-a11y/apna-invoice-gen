import './bootstrap';
import './html-to-markdown';
import './images';
import './offline';
import './search';
import './gst-calculator';

import Alpine from 'alpinejs';

window.Alpine = Alpine;

/* Copy text for the "Copy link" buttons. The clipboard API is refused on
 * plain http, in some in-app browsers and when the page is not focused, so
 * fall back to the older copy command and, failing that, show the text to
 * copy by hand. Resolves true only when the text really was copied, so a
 * button never says "Copied" when nothing was. */
window.copyText = async (text) => {
    try {
        await navigator.clipboard.writeText(text);
        return true;
    } catch (e) { /* fall through */ }
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.cssText = 'position:fixed;top:0;left:0;opacity:0';
    document.body.appendChild(ta);
    ta.select();
    let ok = false;
    try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
    ta.remove();
    if (!ok) window.prompt('Copy this:', text);
    return ok;
};

/* A row of a list table opens its record when clicked anywhere that is
 * not itself a control (link, button, tick box, menu). Ctrl or Cmd click
 * opens it in a new tab, and selecting text in a row does not navigate.
 * The document number in the row stays a real link for the keyboard. */
document.addEventListener('click', (e) => {
    const row = e.target.closest?.('tr[data-href]');
    if (!row || e.defaultPrevented || e.button !== 0) return;
    if (e.target.closest('a, button, input, label, select, textarea, form, [role="menu"]')) return;
    if (String(window.getSelection?.() || '').trim() !== '') return;
    if (e.ctrlKey || e.metaKey) {
        window.open(row.dataset.href, '_blank', 'noopener');
    } else {
        window.location.assign(row.dataset.href);
    }
});

/* ------------------------------------------------------------------
 * Modal focus management.
 *
 * Our dialogs handled Escape and carried aria-modal, but focus stayed on
 * whatever was behind them: opening "Delete this customer?" with a keyboard
 * left you tabbing through the page underneath, unable to reach the two
 * buttons you were being asked to choose between.
 *
 * This keys off the semantics that are already in the markup -
 * [role="dialog"][aria-modal="true"] - rather than a custom directive, so it
 * works no matter how a dialog is shown (Alpine x-show, a class toggle, or
 * plain JS) and covers dialogs added later without anyone remembering to opt
 * in. A first attempt used an Alpine directive and silently never fired;
 * observing the DOM is harder to get subtly wrong.
 * ---------------------------------------------------------------- */
const FOCUSABLE = [
    'a[href]', 'button:not([disabled])', 'input:not([disabled]):not([type="hidden"])',
    'select:not([disabled])', 'textarea:not([disabled])', '[tabindex]:not([tabindex="-1"])',
].join(',');

const isVisible = (n) => n.offsetWidth > 0 || n.offsetHeight > 0 || n.getClientRects().length > 0;
// A Set as well as the WeakMap, because a dialog can leave by being REMOVED
// from the DOM rather than hidden. querySelectorAll cannot see those, so
// without a list of what is currently open the listener leaks and focus is
// never handed back.
const trapped = new WeakMap();
const openDialogs = new Set();

function focusablesIn(dialog) {
    return Array.from(dialog.querySelectorAll(FOCUSABLE)).filter(isVisible);
}

function openTrap(dialog) {
    if (trapped.has(dialog)) return;

    const onKeydown = (e) => {
        if (e.key !== 'Tab') return;
        const items = focusablesIn(dialog);
        if (!items.length) return;
        const first = items[0];
        const last = items[items.length - 1];
        // Wrap both ways so focus can never escape behind the dialog.
        if (e.shiftKey && document.activeElement === first) {
            e.preventDefault();
            last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault();
            first.focus();
        }
    };

    trapped.set(dialog, { onKeydown, previous: document.activeElement });
    openDialogs.add(dialog);
    document.addEventListener('keydown', onKeydown, true);

    // Move focus in. A dialog may still be mid-transition, so retry for a few
    // frames rather than guessing a delay.
    const grab = (tries = 0) => {
        if (!trapped.has(dialog)) return;
        const first = dialog.querySelector('[data-first-focus]') || focusablesIn(dialog)[0];
        if (first) { first.focus(); return; }
        if (tries < 30) requestAnimationFrame(() => grab(tries + 1));
    };
    grab();
}

function closeTrap(dialog) {
    const state = trapped.get(dialog);
    if (!state) return;
    document.removeEventListener('keydown', state.onKeydown, true);
    trapped.delete(dialog);
    openDialogs.delete(dialog);
    // Send focus back to whatever opened it, rather than dumping the user at
    // the top of the document.
    if (state.previous && document.contains(state.previous) && isVisible(state.previous)) {
        state.previous.focus();
    }
}

function syncTraps() {
    // Close any dialog that was detached from the document entirely.
    openDialogs.forEach((dialog) => {
        if (!document.contains(dialog)) closeTrap(dialog);
    });

    document.querySelectorAll('[role="dialog"][aria-modal="true"]').forEach((dialog) => {
        isVisible(dialog) ? openTrap(dialog) : closeTrap(dialog);
    });
}

const dialogObserver = new MutationObserver(syncTraps);
document.addEventListener('DOMContentLoaded', () => {
    dialogObserver.observe(document.body, {
        subtree: true, childList: true,
        attributes: true, attributeFilter: ['style', 'class', 'hidden', 'aria-modal', 'role'],
    });
    syncTraps();
});

// A wide table scrolls sideways inside its box. With nothing in it to tab to,
// a keyboard could not reach the far columns, so the box itself takes focus.
function focusableScrollers() {
    document.querySelectorAll('.overflow-x-auto, .max-sm\\:overflow-x-auto').forEach((el) => {
        if (el.dataset.scroller !== undefined ? false : el.hasAttribute('tabindex')) return;
        const needs = el.scrollWidth > el.clientWidth + 1 && !el.querySelector('a[href], button, input, select, textarea');
        if (needs) { el.tabIndex = 0; el.dataset.scroller = ''; } else if (el.dataset.scroller !== undefined) { el.removeAttribute('tabindex'); delete el.dataset.scroller; }
    });
}
window.addEventListener('load', () => setTimeout(focusableScrollers, 100));
window.addEventListener('resize', () => setTimeout(focusableScrollers, 100));

Alpine.start();

/* ------------------------------------------------------------------
 * Global form-submit UX
 *
 * Every non-GET form automatically:
 *   - disables its submit button(s) on submit
 *   - sets [data-submitting] on the form (for CSS spinner hooks)
 *   - restores state if the browser cancels the navigation (bfcache)
 *
 * Opt out with: <form data-no-submit-state>
 * ---------------------------------------------------------------- */
document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement)) return;
    if (form.hasAttribute('data-no-submit-state')) return;
    // getAttribute, not form.method: a field named "method" (the payment
    // forms have one) shadows the property with the element itself.
    if ((form.getAttribute('method') || 'get').toLowerCase() === 'get') return;

    // HTML5 validation failed — do not lock the button.
    if (typeof form.checkValidity === 'function' && !form.checkValidity()) return;

    form.setAttribute('data-submitting', '');

    // Disable every submit control, but keep it in the form so the server
    // still receives its name=value when the last-clicked button has one.
    form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((btn) => {
        btn.disabled = true;
        btn.setAttribute('data-was-enabled', '1');
    });
});

/* If the user navigates back (bfcache) and sees the same page, restore
 * the button states so they're not stuck. */
window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-submitting]').forEach((form) => {
        form.removeAttribute('data-submitting');
        form.querySelectorAll('[data-was-enabled]').forEach((btn) => {
            btn.disabled = false;
            btn.removeAttribute('data-was-enabled');
        });
    });
});

/* ------------------------------------------------------------------
 * Slow and unsteady internet.
 *
 * Three things, all additive:
 *   1. A thin bar across the top from the moment a link or a form is used
 *      until the next page arrives, so a slow page load does not look like
 *      a dead button.
 *   2. A notice when the connection drops and when it returns.
 *   3. With no connection, a form is not sent and a link is not followed:
 *      both would end on the browser's error page, and a half-filled
 *      invoice can be lost with it. The page stays as it is instead.
 *
 * "No connection" is only what the browser itself reports
 * (navigator.onLine === false). On a computer running the app locally the
 * guards are off, since the app is reachable there without internet.
 * ---------------------------------------------------------------- */
(() => {
    const local = ['localhost', '127.0.0.1', '[::1]'].includes(location.hostname) || /\.(test|localhost)$/.test(location.hostname);
    const down = () => (!local && navigator.onLine === false) || window.apnaOffline.onCopy();

    let note; let noteTimer;
    const say = (text, tone) => {
        if (!note) {
            note = document.createElement('div');
            note.className = 'net-note';
            note.setAttribute('role', 'status');
            note.setAttribute('aria-live', 'polite');
            document.body.appendChild(note);
        }
        clearTimeout(noteTimer);
        note.textContent = text;
        note.dataset.tone = tone;
        note.hidden = false;
    };
    const hush = () => { if (note) note.hidden = true; };

    let bar; let barTimer; let slowTimer;
    const loading = (on) => {
        clearTimeout(barTimer);
        clearTimeout(slowTimer);
        if (!on) {
            if (bar) bar.hidden = true;
            if (note && note.dataset.tone === 'slow') hush();
            return;
        }
        if (!bar) {
            bar = document.createElement('div');
            bar.className = 'nav-progress';
            bar.setAttribute('aria-hidden', 'true');
            document.body.appendChild(bar);
        }
        bar.hidden = false;
        // A download (PDF, Excel) never leaves the page: stop on our own.
        barTimer = setTimeout(() => loading(false), 20000);
    };

    window.addEventListener('offline', () => {
        if (!local) say('No internet. What you have typed stays on this screen.', 'off');
    });
    window.addEventListener('online', () => {
        if (local) return;
        say('Back online.', 'on');
        noteTimer = setTimeout(hush, 3000);
    });
    if (down() && !window.apnaOffline.onCopy()) say('No internet. What you have typed stays on this screen.', 'off');

    // Capture phase, ahead of every other submit handler: nothing is locked
    // or sent while there is no connection.
    document.addEventListener('submit', (e) => {
        if (!(e.target instanceof HTMLFormElement) || e.target.hasAttribute('data-works-offline')) return;
        if (down()) {
            e.preventDefault();
            e.stopImmediatePropagation();
            if ((e.target.getAttribute('method') || 'get').toLowerCase() === 'get') say('No internet. Search and filters work again when the connection is back.', 'off');
            else say('No internet. Nothing was sent and what you typed is still here. Press the button again when the connection is back.', 'off');
        }
    }, true);

    // After the other handlers: a form that really is on its way.
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || e.defaultPrevented) return;
        if (form.target === '_blank' || form.hasAttribute('data-no-submit-state')) return;
        loading(true);
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'get') {
            slowTimer = setTimeout(() => say('Slow connection. Still sending, please wait and do not press again.', 'slow'), 8000);
        }
    });

    document.addEventListener('click', (e) => {
        if (e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        const a = e.target.closest?.('a[href]');
        if (!a || a.target === '_blank' || a.hasAttribute('download')) return;
        const href = a.getAttribute('href') || '';
        if (href === '' || href.startsWith('#') || /^(tel|mailto|sms|whatsapp|javascript|blob|data):/i.test(href)) return;
        let url;
        try { url = new URL(a.href); } catch (err) { return; }
        if (url.origin !== location.origin) return;
        if (url.pathname === location.pathname && url.search === location.search && url.hash) return;
        if (down()) {
            // Pages kept on this device open without internet.
            e.preventDefault();
            window.apnaOffline.hasCopy(url).then((kept) => {
                if (kept) location.assign(url.href);
                else say('No internet. This page is not kept on this device, it will open when the connection is back.', 'off');
            });
            return;
        }
        // Files that download leave the page where it is.
        if (/(\/pdf|\/export|\/download|\.(pdf|csv|xlsx?|json|zip))(\/|\?|$)/i.test(url.pathname + url.search)) return;
        loading(true);
    });

    window.addEventListener('pageshow', () => loading(false));
})();

/* ------------------------------------------------------------------
 * PWA — register service worker for offline asset caching + install prompt.
 *
 * The worker (public/service-worker.js) answers from the network whenever
 * there is one. Without it, pages kept on this device open; see offline.js.
 *
 * Skipped on localhost without HTTPS would normally fail, but localhost
 * is treated as a secure context by browsers, so SW registers there too.
 * ---------------------------------------------------------------- */
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/service-worker.js', { scope: '/' })
            .catch(() => { /* fail silently — SW is progressive enhancement */ });
    });
}

/* ------------------------------------------------------------------
 * Count-up animation for marketing-page stats.
 *
 * Any element with [data-countup="N"] animates 0 → N when it scrolls
 * into view. Add data-format="inr" for Indian number system (₹12,50,000).
 * Respects prefers-reduced-motion: snaps straight to final value.
 * ---------------------------------------------------------------- */
(() => {
    const formatInr = (n) => {
        // xx,xx,xxx layout — lakhs/crores
        const s = Math.round(n).toString();
        if (s.length <= 3) return s;
        const last3 = s.slice(-3);
        const rest = s.slice(0, -3);
        return `${rest.replace(/\B(?=(\d{2})+(?!\d))/g, ',')},${last3}`;
    };

    const animateOne = (el) => {
        const target = parseFloat(el.dataset.countup);
        if (!Number.isFinite(target)) return;
        const useInr = el.dataset.format === 'inr';
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (reduce) {
            el.textContent = useInr ? formatInr(target) : Math.round(target).toLocaleString('en-IN');
            return;
        }
        const duration = 1400;
        const start = performance.now();
        const easeOut = (t) => 1 - Math.pow(1 - t, 3);
        const tick = (now) => {
            const t = Math.min(1, (now - start) / duration);
            const v = target * easeOut(t);
            el.textContent = useInr ? formatInr(v) : Math.round(v).toLocaleString('en-IN');
            if (t < 1) requestAnimationFrame(tick);
        };
        requestAnimationFrame(tick);
    };

    const start = () => {
        const targets = document.querySelectorAll('[data-countup]:not([data-countup-done])');
        if (!targets.length) return;
        if (!('IntersectionObserver' in window)) {
            targets.forEach((el) => { animateOne(el); el.setAttribute('data-countup-done', ''); });
            return;
        }
        const io = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;
                animateOne(entry.target);
                entry.target.setAttribute('data-countup-done', '');
                io.unobserve(entry.target);
            });
        }, { threshold: 0.4 });
        targets.forEach((el) => io.observe(el));
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();

/* ----------------------------------------------------------------
 * Back to top
 * A round arrow at the bottom right once a long page has been scrolled,
 * on the site and inside the software. The ring around it shows how far
 * down the page is. It always stands above whatever else is pinned to
 * that corner: the chat button, the install and cookie bars, the phone
 * menu. Styled in app.css (.to-top).
 * -------------------------------------------------------------- */
(() => {
    if (window.self !== window.top) return; // the calculator embedded on another site

    const start = () => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'to-top';
        btn.setAttribute('aria-label', 'Back to top');
        btn.title = 'Back to top';
        btn.hidden = true;
        btn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5m0 0l-6 6m6-6l6 6"/></svg>';
        document.body.appendChild(btn);

        // Height taken at the right edge by other pinned things.
        const taken = () => {
            const w = document.documentElement.clientWidth;
            const h = window.innerHeight;
            let top = h;
            document.querySelectorAll('.fixed').forEach((el) => {
                const r = el.getBoundingClientRect();
                if (r.height === 0 || r.height > h * 0.5 || r.right < w - 70 || r.bottom < h - 190 || r.top >= h) return;
                const s = getComputedStyle(el);
                if (s.position !== 'fixed' || s.visibility === 'hidden' || s.opacity === '0') return;
                top = Math.min(top, r.top);
            });
            return h - top;
        };

        const update = () => {
            const root = document.documentElement;
            const room = root.scrollHeight - window.innerHeight;
            const typing = window.innerWidth < 1024 && /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement?.tagName || '');
            const on = window.scrollY > 500 && room > 700 && !typing;
            btn.hidden = !on;
            if (!on) return;
            btn.style.setProperty('--done', `${Math.min(100, Math.round((window.scrollY / room) * 100))}%`);
            btn.style.bottom = `${Math.max(20, taken() + 12)}px`;
        };

        let queued = false;
        const queue = () => {
            if (queued) return;
            queued = true;
            requestAnimationFrame(() => { queued = false; update(); });
        };
        window.addEventListener('scroll', queue, { passive: true });
        window.addEventListener('resize', queue);
        // A bar was closed, or a field left: look again once it has gone.
        ['click', 'focusin', 'focusout'].forEach((name) => document.addEventListener(name, () => setTimeout(update, 400)));

        btn.addEventListener('click', () => {
            const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            window.scrollTo({ top: 0, behavior: calm ? 'auto' : 'smooth' });
            btn.blur();
        });
        update();
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();

/* ------------------------------------------------------------------ *
 * Sign-up and login pages left open for long, or brought back with the Back
 * button, hold a key the server no longer knows. Get a new one while they are
 * open, so the form works when it is sent. If this fails the server brings the
 * filled form back (App\Support\StaleForm).
 * ---------------------------------------------------------------- */
(() => {
    const forms = () => [...document.querySelectorAll('form')].filter((f) => f.querySelector('input[name="_token"]') && f.querySelector('input[type="password"], input[name="code"]'));
    if (document.querySelector('.app-shell') || ! forms().length) return;
    const EVERY = 30 * 60 * 1000;
    let last = Date.now();
    const renew = async () => {
        last = Date.now();
        try {
            const res = await fetch('/form-key', { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
            if (! res.ok || res.redirected) return;
            const { key } = await res.json();
            if (! key) return;
            document.querySelectorAll('input[name="_token"]').forEach((i) => { i.value = key; });
            document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', key);
        } catch (e) { /* no connection: the server deals with an old key */ }
    };
    setInterval(renew, EVERY);
    document.addEventListener('visibilitychange', () => { if (! document.hidden && Date.now() - last > EVERY) renew(); });
    window.addEventListener('pageshow', (e) => { if (e.persisted) renew(); });
})();
