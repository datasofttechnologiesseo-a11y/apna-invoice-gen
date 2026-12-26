/**
 * Finds a screen or an answer from whatever words the person types: "gstr1",
 * "kaise bill banaye", "invioce". The same rules as resources/js/search.js on
 * the website: spaces, dashes and capitals do not matter, the small words of
 * a question are skipped, and one wrong letter is forgiven (two in a long word).
 */
export type Findable = { label: string; keywords: string };

const SKIP = new Set(
  (
    'a an the to of in on for from with and or is are be it my me i we our you your do does did can could how what where when which why ' +
    'want need please show find see open get make use about ' +
    'kaise kare karu karna karen kya hai hain ka ki ke ko se me mein mera meri apna apni chahiye kahan'
  ).split(' '),
);

export const plain = (s: string) =>
  s
    .toLowerCase()
    .replace(/[\s\-_./,:;?!'"()#+*]+/g, ' ')
    .trim();

/** Letters that differ between two words, a swapped pair counting as one. */
function apart(a: string, b: string, max: number): number {
  if (Math.abs(a.length - b.length) > max) return max + 1;
  let before: number[] = [];
  let prev = Array.from({ length: b.length + 1 }, (_, i) => i);
  for (let i = 1; i <= a.length; i++) {
    const row = [i];
    for (let j = 1; j <= b.length; j++) {
      let v = Math.min(prev[j]! + 1, row[j - 1]! + 1, prev[j - 1]! + (a[i - 1] === b[j - 1] ? 0 : 1));
      if (i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1]) v = Math.min(v, before[j - 2]! + 1);
      row[j] = v;
    }
    before = prev;
    prev = row;
  }
  return prev[b.length]!;
}

/** How well one typed word matches a list of words: 0 is not at all. */
function fit(word: string, words: string[], joined: string): number {
  let best = 0;
  const slack = word.length >= 8 ? 2 : word.length >= 4 && !/\d/.test(word) ? 1 : 0;
  for (const w of words) {
    if (w === word) return 10;
    if (w.startsWith(word)) best = Math.max(best, word.length > 2 ? 8 : 4);
    else if (word.length >= 4 && w.length >= 4 && word.startsWith(w)) best = Math.max(best, 5);
    else if (word.length >= 4 && w.includes(word)) best = Math.max(best, 5);
    else if (slack && best < 3 && w[0] === word[0] && (apart(word, w, slack) <= slack || (w.length > word.length && apart(word, w.slice(0, word.length), slack) <= slack))) best = 3;
  }
  if (best < 7 && word.length >= 4 && joined.includes(word)) best = 7;
  return best;
}

export function find<T extends Findable>(entries: T[], query: string, limit = 6): T[] {
  const all = plain(query).split(' ').filter(Boolean);
  if (!all.length) return [];
  const useful = all.filter((w) => !SKIP.has(w));
  const words = useful.length ? useful : all;
  const whole = words.join(' ');
  const tight = words.join('');
  const scored = entries.map((entry, i) => {
    const label = plain(entry.label);
    const more = plain(entry.keywords);
    const labelJoined = label.replace(/ /g, '');
    let hits = 0;
    let score = 0;
    for (const w of words) {
      const s = Math.max(fit(w, label.split(' '), labelJoined) * 2, fit(w, more.split(' '), more.replace(/ /g, '')));
      if (s) {
        hits++;
        score += s;
      }
    }
    if (labelJoined === tight) score += 40;
    else if (label.startsWith(whole)) score += 20;
    else if (labelJoined.includes(tight)) score += 10;
    return { entry, hits, score, i };
  });
  const most = Math.max(...scored.map((s) => s.hits));
  if (!most || most * 2 < words.length) return [];
  return scored
    .filter((s) => s.hits === most)
    .sort((a, b) => b.score - a.score || a.i - b.i)
    .slice(0, limit)
    .map((s) => s.entry);
}
