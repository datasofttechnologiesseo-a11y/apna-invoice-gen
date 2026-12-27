/**
 * Apna Invoice — service worker
 *
 * Strategy (deliberately conservative):
 *  - GET /build/assets/* (CSS/JS hashed by Vite) → cache-first, no revalidation.
 *    A hashed file never changes, so asking the network again on every page
 *    view only re-downloads it. When a new build of the same entry is cached,
 *    the older copies of that entry are dropped so the cache does not grow
 *    with every deploy.
 *  - GET /brand/*, /favicon.ico, /manifest.json (and anything else under
 *    /build) → cache-first, refreshed in
 *    the background (these names are stable, so they can change in place).
 *  - Pages → always from the network while there is one. A page the server
 *    marks with X-Offline-Copy is also kept, and shown only when the network
 *    cannot be reached, with the time of the copy written on <html> so the
 *    page can say so. The mark names the person and the business: a page of
 *    another one, or any page seen signed out, throws the old copies away.
 *  - A page with no copy, and no connection → /offline.html, a small page
 *    that lists what does open.
 *  - Everything else, and every form being sent → network-only. Entries made
 *    without internet are kept and sent by resources/js/offline.js.
 *
 * Bumping the CACHE_VERSION will invalidate every cache the next time a user
 * visits — increment when this file or the cached asset rules change.
 */
const CACHE_VERSION = 'v7';
const PAGES = 'apna-pages';
const KEY_URL = '/__offline-key';
const MAX_PAGES = 120;
const STATIC_CACHE = `apna-static-${CACHE_VERSION}`;

const isHashedBuildAsset = (url) => url.pathname.startsWith('/build/assets/');

const SHOULD_CACHE = (url) =>
    url.pathname.startsWith('/build/')
    || url.pathname.startsWith('/brand/')
    || url.pathname === '/favicon.ico'
    || url.pathname === '/manifest.json';

// "/build/assets/app-BQau9GzB.css" → "/build/assets/app.css": the same entry
// across builds, so a new build can replace the old one. Vite's hash is 8
// base64url characters; a name it does not fit is simply never pruned.
const buildEntryKey = (pathname) => pathname.replace(/-[A-Za-z0-9_-]{8}(\.[a-z0-9]+)$/i, '$1');

// Only a complete, same-origin 200 is worth keeping; errors, redirects and
// opaque responses are passed through untouched.
const cacheable = (res) => res && res.status === 200 && res.type === 'basic';

const OFFLINE_PAGE = '/offline.html';

self.addEventListener('install', (event) => {
    // Keep the offline page ready. If it cannot be stored, the worker still
    // installs and a failed page load shows the browser's own error as before.
    event.waitUntil(
        caches.open(STATIC_CACHE)
            .then((cache) => cache.add(new Request(OFFLINE_PAGE, { cache: 'reload' })))
            .catch(() => {})
    );
    // Take over from any older worker as soon as we're installed.
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        // Clean up any cache from a previous version.
        caches.keys().then((names) =>
            Promise.all(names.filter((n) => n !== STATIC_CACHE && n !== PAGES).map((n) => caches.delete(n)))
        ).then(() => self.clients.claim())
    );
});

async function pruneOlderBuilds(cache, url) {
    const entry = buildEntryKey(url.pathname);
    const keys = await cache.keys();
    await Promise.all(keys.map((key) => {
        const path = new URL(key.url).pathname;
        return path !== url.pathname && path.startsWith('/build/assets/') && buildEntryKey(path) === entry
            ? cache.delete(key)
            : null;
    }));
}

// What a kept page needs to look right: its styles, script, fonts and pictures.
// On a first visit they load before this worker is in charge, so they are
// fetched here. The business's own logo goes with the pages, not the assets.
async function keepAssets(text) {
    const found = new Set([...text.matchAll(/(?:src|href)="([^"]+)"|url\((\/build\/[^)"']+)\)/g)].map((m) => (m[1] || m[2]).replace(/&amp;/g, '&')));
    for (const link of found) {
        let url;
        try { url = new URL(link, self.location.origin); } catch { continue; }
        if (url.origin !== self.location.origin) continue;
        const own = url.pathname.startsWith('/storage/');
        if (!own && !/^\/(build\/assets|brand)\//.test(url.pathname)) continue;
        const cache = await caches.open(own ? PAGES : STATIC_CACHE);
        if (await cache.match(url.href)) continue;
        const res = await fetch(url.href);
        if (!cacheable(res) || (own && !/^image\//.test(res.headers.get('Content-Type') || ''))) continue;
        const css = url.pathname.endsWith('.css') ? await res.clone().text() : '';
        await cache.put(url.href, res);
        if (isHashedBuildAsset(url)) await pruneOlderBuilds(cache, url);
        if (css) await keepAssets(css);
    }
}

// A copy kept before an update of the software names files of the older
// build; point it at the ones kept now.
async function withKeptBuild(html) {
    const names = (await (await caches.open(STATIC_CACHE)).keys()).map((k) => new URL(k.url).pathname).filter((p) => p.startsWith('/build/assets/'));
    return html.replace(/\/build\/assets\/[A-Za-z0-9_.-]+/g, (path) => names.includes(path) ? path
        : names.find((n) => buildEntryKey(n) === buildEntryKey(path)) || path);
}

// The page itself fetches the main pages ahead and hands them over here.
self.addEventListener('message', (event) => {
    if (event.data && event.data.assetsOf) event.waitUntil(keepAssets(event.data.assetsOf).catch(() => {}));
});

// Keep a copy, for the person and business the server names. Copies of anyone
// else go first. Also used by the page itself (resources/js/offline.js).
async function keepCopy(url, res) {
    const key = res.headers.get('X-Offline-Copy');
    if (!key) return;
    if (key === 'clear') {
        await caches.delete(PAGES);
        return;
    }
    let cache = await caches.open(PAGES);
    const held = await cache.match(KEY_URL);
    if (held && (await held.text()) !== key) {
        await caches.delete(PAGES);
        cache = await caches.open(PAGES);
    }
    await cache.put(KEY_URL, new Response(key));
    const headers = new Headers(res.headers);
    headers.set('X-Kept-At', new Date().toISOString());
    const name = url.pathname + url.search;
    const html = await res.text();
    const copy = new Response(html, { status: 200, headers });
    await cache.delete(name);
    await cache.put(name, copy);
    const names = (await cache.keys()).filter((k) => !/^\/(__offline-key$|storage\/)/.test(new URL(k.url).pathname));
    await Promise.all(names.slice(0, Math.max(0, names.length - MAX_PAGES)).map((k) => cache.delete(k)));
    await keepAssets(html);
}

async function page(event, req, url) {
    try {
        const res = await fetch(req);
        if (res.status === 200 && res.type === 'basic') {
            const copy = res.clone();
            event.waitUntil(keepCopy(url, copy).catch(() => {}));
        }
        return res;
    } catch (offline) {
        try {
            const cache = await caches.open(PAGES);
            // A new form opened for one customer: the plain new form will do.
            const kept = await cache.match(url.pathname + url.search)
                || (/\/create$/.test(url.pathname) || url.pathname === '/dashboard' ? await cache.match(url.pathname) : null);
            if (kept) {
                const at = kept.headers.get('X-Kept-At') || '';
                const html = (await withKeptBuild(await kept.text())).replace(/<html\b/i, `<html data-offline-copy="${at}"`);
                return new Response(html, { status: 200, headers: kept.headers });
            }
            const none = await caches.match(OFFLINE_PAGE);
            if (none) return none;
        } catch {
            // fall through to the browser's own error
        }
        return Response.error();
    }
}

self.addEventListener('fetch', (event) => {
    const req = event.request;

    // Only handle GET. Anything else (POST/PATCH/DELETE) goes straight to the
    // network so CSRF, session, and write-side semantics are untouched.
    if (req.method !== 'GET') return;

    let url;
    try { url = new URL(req.url); } catch { return; }

    // Only cache same-origin requests. Don't touch fonts.bunny.net etc.
    if (url.origin !== self.location.origin) return;

    // A page load: from the network whenever it can be reached.
    if (req.mode === 'navigate') {
        event.respondWith(page(event, req, url));
        return;
    }

    // The business's logo on a kept page.
    if (url.pathname.startsWith('/storage/') && req.destination === 'image') {
        event.respondWith(fetch(req).catch(async () => (await (await caches.open(PAGES)).match(req)) || Response.error()));
        return;
    }

    if (!SHOULD_CACHE(url)) return; // network-only for HTML & dynamic routes

    event.respondWith((async () => {
        // Cache storage can be full, blocked or broken (private windows, some
        // embedded browsers). Then behave as if there were no worker at all:
        // a cache problem must never cost the page its CSS, JS or images.
        let cache;
        let cached;
        try {
            cache = await caches.open(STATIC_CACHE);
            cached = await cache.match(req);
        } catch {
            return fetch(req);
        }

        if (cached && isHashedBuildAsset(url)) {
            return cached;
        }

        const network = fetch(req).then(async (res) => {
            if (cacheable(res)) {
                try {
                    await cache.put(req, res.clone());
                    if (isHashedBuildAsset(url)) {
                        await pruneOlderBuilds(cache, url);
                    }
                } catch {
                    // Not cached this time; the response itself is fine.
                }
            }
            return res;
        });

        if (cached) {
            // Stable-name asset: answer from cache now, refresh for next time.
            event.waitUntil(network.catch(() => {}));
            return cached;
        }

        return network;
    })());
});
