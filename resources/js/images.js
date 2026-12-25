/* ------------------------------------------------------------------
 * Pictures that are ready before they are looked at.
 *
 * Images below the first screen are marked loading="lazy", so the page
 * itself opens fast. Left alone, the browser fetches each one only as it
 * is about to scroll into view, and on a slow line it shows as an empty
 * box. Once the page has finished loading, fetch the rest quietly, one
 * after another. Not on a 2G line or when the phone is set to save data.
 *
 * A picture whose download breaks off is tried again, up to three times,
 * and once more when the connection comes back.
 * ---------------------------------------------------------------- */
const TRIES = 3;
const failed = new Set();

const again = (img) => {
    if (!img.isConnected) return failed.delete(img);
    const { src, srcset } = img;
    img.removeAttribute('srcset');
    img.src = '';
    if (srcset) img.srcset = srcset;
    img.src = src;
};

const onFail = (img) => {
    if (!(img instanceof HTMLImageElement) || !/^https?:/.test(img.src)) return;
    failed.add(img);
    const n = Number(img.dataset.tries || 0) + 1;
    if (n > TRIES) return;
    img.dataset.tries = n;
    setTimeout(() => again(img), 1500 * n);
};
document.addEventListener('error', (e) => onFail(e.target), true);
// Those that broke before this script was running.
[...document.images].filter((img) => img.complete && !img.naturalWidth && img.loading !== 'lazy').forEach(onFail);

document.addEventListener('load', (e) => failed.delete(e.target), true);

window.addEventListener('online', () => [...failed].forEach((img) => {
    img.dataset.tries = 0;
    again(img);
}));

const fetchRest = async () => {
    const line = navigator.connection;
    if (line && (line.saveData || /2g/.test(line.effectiveType || ''))) return;
    for (const img of document.querySelectorAll('img[loading="lazy"]')) {
        if (img.complete && img.naturalWidth) continue;
        await new Promise((done) => {
            img.addEventListener('load', done, { once: true });
            img.addEventListener('error', done, { once: true });
            setTimeout(done, 4000);
            img.loading = 'eager';
        });
    }
};

const whenIdle = () => (window.requestIdleCallback || ((f) => setTimeout(f, 200)))(fetchRest);
if (document.readyState === 'complete') whenIdle();
else window.addEventListener('load', whenIdle);
