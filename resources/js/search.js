/* ------------------------------------------------------------------
 * The search behind the box in the app and the one on the website.
 *
 * People do not type our labels. They type "gstr1", "eway bill", "kaise
 * bill banaye", "invioce" or "how do I add my logo". So: spaces, dashes and
 * capitals do not matter, the small words of a question are skipped, one
 * wrong letter is forgiven (two in a long word), and when nothing matches
 * every word, the entries that match most of them are shown.
 *
 * Each entry: {label, keywords, group, ...}. The label counts most.
 * mobile/src/utils/find.ts is the same thing for the phone app.
 * ---------------------------------------------------------------- */
const SKIP = new Set(('a an the to of in on for from with and or is are be it my me i we our you your do does did can could how what where when which why '
    + 'want need please show find see open get make use about '
    + 'kaise kare karu karna karen kya hai hain ka ki ke ko se me mein mera meri apna apni chahiye kahan').split(' '));

export const plain = (s) => String(s ?? '').normalize('NFKC').toLowerCase()
    .replace(/[^\p{L}\p{M}\p{N}&%₹]+/gu, ' ').trim();

/** Letters that differ between two words, a swapped pair counting as one. Stops counting past `max`. */
function apart(a, b, max) {
    if (Math.abs(a.length - b.length) > max) return max + 1;
    let before = [], prev = Array.from({ length: b.length + 1 }, (_, i) => i);
    for (let i = 1; i <= a.length; i++) {
        const row = [i];
        for (let j = 1; j <= b.length; j++) {
            row[j] = Math.min(prev[j] + 1, row[j - 1] + 1, prev[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
            if (i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1]) row[j] = Math.min(row[j], before[j - 2] + 1);
        }
        before = prev;
        prev = row;
    }
    return prev[b.length];
}

/** How well one typed word matches a list of words: 0 is not at all. */
function fit(word, words, joined) {
    let best = 0;
    const slack = word.length >= 8 ? 2 : (word.length >= 4 && !/\d/.test(word) ? 1 : 0);
    for (const w of words) {
        if (w === word) return 10;
        if (w.startsWith(word)) best = Math.max(best, word.length > 2 ? 8 : 4);
        else if (word.length >= 4 && w.length >= 4 && word.startsWith(w)) best = Math.max(best, 5);
        else if (word.length >= 4 && w.includes(word)) best = Math.max(best, 5);
        else if (slack && best < 3 && w[0] === word[0]
            && (apart(word, w, slack) <= slack || (w.length > word.length && apart(word, w.slice(0, word.length), slack) <= slack))) best = 3;
    }
    /* "gstr1" against "GSTR-1", "eway" against "e-way". */
    if (best < 7 && word.length >= 4 && joined.includes(word)) best = 7;
    return best;
}

export function smartSearch(entries, query, limit = 8) {
    const all = plain(query).split(' ').filter(Boolean);
    if (!all.length) return [];
    const useful = all.filter((w) => !SKIP.has(w));
    const words = useful.length ? useful : all;
    const whole = words.join(' ');
    const scored = [];
    entries.forEach((entry, i) => {
        const label = plain(entry.label);
        const more = plain((entry.keywords || '') + ' ' + (entry.group || ''));
        const labelWords = label.split(' '), moreWords = more.split(' ');
        const labelJoined = label.replace(/ /g, ''), moreJoined = more.replace(/ /g, '');
        let hits = 0, score = 0;
        for (const w of words) {
            const s = Math.max(fit(w, labelWords, labelJoined) * 2, fit(w, moreWords, moreJoined));
            if (s) { hits++; score += s; }
        }
        if (!hits) return;
        if (labelJoined === whole.replace(/ /g, '')) score += 40;
        else if (label.startsWith(whole)) score += 20;
        else if (label.includes(whole) || labelJoined.includes(whole.replace(/ /g, ''))) score += 10;
        scored.push({ entry, hits, score, i });
    });
    const most = Math.max(0, ...scored.map((s) => s.hits));
    if (most * 2 < words.length) return [];
    return scored.filter((s) => s.hits === most)
        .sort((a, b) => b.score - a.score || a.i - b.i)
        .slice(0, limit).map((s) => s.entry);
}

/* The website's search: one small list of every page, guide, feature and
 * question, fetched the first time the box is used. */
let siteIndex = null;
export function siteSearch(url, q = '') {
    return {
        q, entries: [], active: -1, failed: false, loading: false,
        async load() {
            if (this.entries.length || this.loading) return;
            this.loading = true;
            this.failed = false;
            try {
                siteIndex ??= fetch(url, { headers: { Accept: 'application/json' } }).then((r) => (r.ok ? r.json() : Promise.reject(new Error(r.status))));
                this.entries = await siteIndex;
            } catch (e) {
                siteIndex = null;
                this.failed = true;
            }
            this.loading = false;
        },
        get asked() { return this.q.trim() !== ''; },
        get results() { return this.asked ? smartSearch(this.entries, this.q, 12) : this.entries.filter((e) => e.top); },
        move(step) {
            const n = this.results.length;
            if (!n) return;
            this.active = (this.active + step + n) % n;
            this.$nextTick(() => this.$root.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' }));
        },
        go() {
            const hit = this.results[Math.max(0, this.active)];
            if (this.asked && hit) window.location.assign(hit.url);
        },
    };
}

if (typeof window !== 'undefined') {
    window.smartSearch = smartSearch;
    window.siteSearch = siteSearch;
}
