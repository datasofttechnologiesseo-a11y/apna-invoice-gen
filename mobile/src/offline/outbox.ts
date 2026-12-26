/**
 * Entries made without internet. A save that cannot reach the server is kept
 * here and sent when the connection returns, oldest first. Each keeps the
 * Idempotency-Key of its first try, so the server saves it once even if that
 * first try did arrive. Invoices get their number from the server when sent.
 *
 * Entries belong to the person and business they were made under, and are only
 * sent for the same two.
 */
import { useSyncExternalStore } from 'react';

import { api, ApiError, KeepInfo, KeptError, setKeeper, setRealIds } from '@/api/client';

import { readJson, writeJson } from './files';

export type Entry = {
  id: string;
  user: number;
  company: number;
  /** Its name, to say where an entry waits. */
  companyName?: string;
  at: string;
  path: string;
  body: Record<string, unknown>;
  label: string;
  party?: string;
  amount?: number;
  /** Second step once saved: 'finalize' for an invoice, 'send' for a quotation. */
  then?: string;
  /** Shown to the form that made it, to open it again. */
  form?: unknown;
  /** Stands in for the id of a customer or vendor not saved yet. */
  tempId?: number;
  /** Saved already; only the second step is left. */
  savedId?: number;
  error?: string;
  /** Refused because the same payment was just recorded. */
  repeat?: boolean;
  /** Times the server failed on it. */
  tries?: number;
};

type Box = { entries: Entry[]; ids: Record<string, number> };

const FILE = 'outbox.json';
let box: Box = { entries: [], ids: {} };
type Owner = { user: number; company: number; companyName?: string };
let owner: Owner | null = null;
let offline = false;
let sending = false;
/** The entry on its way now: the server may have it already, so it cannot be deleted. */
let now: string | null = null;
let mine: Entry[] = [];
const listeners = new Set<() => void>();
const loaded = readJson<Box>(FILE).then((b) => {
  if (b?.entries) box = { entries: [...b.entries, ...box.entries], ids: { ...b.ids, ...box.ids } };
  changed();
});

function changed() {
  mine = owner ? box.entries.filter((e) => e.user === owner!.user && e.company === owner!.company) : [];
  const elsewhere = owner ? box.entries.filter((e) => e.user === owner!.user && e.company !== owner!.company) : [];
  snapshot = { entries: mine, elsewhere, offline, sending, now };
  listeners.forEach((l) => l());
}
let snapshot: { entries: Entry[]; elsewhere: Entry[]; offline: boolean; sending: boolean; now: string | null } = { entries: mine, elsewhere: [], offline, sending, now };

/**
 * Take the new list and write it down. `must`: when it cannot be written (a
 * full phone) go back to what was, so an entry is never half kept. Otherwise
 * it stands for as long as the app is open, and is written the next time.
 */
async function store(next: Box, must = false) {
  const before = box;
  box = next;
  changed();
  try {
    await writeJson(FILE, box);
  } catch (e) {
    if (!must) return;
    if (box === next) box = before;
    changed();
    throw e;
  }
}
const update = (id: string, patch: Partial<Entry>) => store({ ...box, entries: box.entries.map((e) => (e.id === id ? { ...e, ...patch } : e)) });

export function useOutbox() {
  return useSyncExternalStore(
    (l) => {
      listeners.add(l);
      return () => listeners.delete(l);
    },
    () => snapshot,
  );
}

export function setOutboxOwner(next: Owner | null) {
  owner = next;
  changed();
}

/** Told by every request: did the server answer? */
export function connection(ok: boolean) {
  if (offline === ok) {
    offline = !ok;
    changed();
  }
  if (ok && !sending && mine.some((e) => !e.error)) setTimeout(() => void sendWaiting(), 0);
}

type Told = {
  /** `here`: the person is still on the form that made it. */
  kept: (e: Entry, here: boolean) => void;
  /** `drafts`: saved, but the second step (issuing) was refused. */
  sent: (messages: string[], drafts: string[]) => void;
  /** The server has another business open than this app. */
  otherBusiness: () => void;
};
let told: Told | null = null;
export const onOutbox = (t: Told) => {
  told = t;
  return () => {
    told = null;
  };
};

setKeeper(async (path, body, key, info: KeepInfo, here) => {
  await loaded;
  if (!owner) return null;
  const tempId = info.stub ? -(Date.now() % 1_000_000_000) - Math.floor(Math.random() * 1000) : undefined;
  const entry: Entry = {
    id: key, ...owner, at: new Date().toISOString(), path, body: body as Record<string, unknown>,
    label: info.label, party: info.party, amount: info.amount, then: info.then, form: info.form, tempId,
  };
  // A phone with no room left: the form keeps what was typed and says so.
  await store({ ...box, entries: [...box.entries.filter((e) => e.id !== info.replaces), entry] }, true);
  if (info.stub) return { value: info.stub(tempId!) };
  told?.kept(entry, here);
  throw new KeptError();
});

/** False when it is being sent this moment and so cannot be taken back. */
export async function removeEntry(id: string): Promise<boolean> {
  if (now === id) return false;
  await drop(id);
  return true;
}
const drop = (id: string) => store({ ...box, entries: box.entries.filter((e) => e.id !== id) });

/** After account deletion: nothing of this person stays. */
export async function forgetEntries(user: number) {
  await store({ ...box, entries: box.entries.filter((e) => e.user !== user) });
}

export async function retryEntry(id: string, more: Record<string, unknown> = {}) {
  const entry = box.entries.find((e) => e.id === id);
  await update(id, { error: undefined, repeat: undefined, tries: undefined, ...(entry ? { body: { ...entry.body, ...more } } : {}) });
  return sendWaiting();
}

/** Swap stand-in ids for the real ones. Null while one is still missing. */
function withRealIds(value: unknown): unknown {
  if (Array.isArray(value)) return value.map(withRealIds);
  if (!value || typeof value !== 'object') return value;
  return Object.fromEntries(
    Object.entries(value).map(([k, v]) => {
      if (k.endsWith('_id') && typeof v === 'number' && v < 0) {
        const real = box.ids[String(v)];
        if (!real) throw new ApiError(422, 'Its new customer or vendor is not saved yet. Correct that one first, then send this again.');
        return [k, real];
      }
      return [k, withRealIds(v)];
    }),
  );
}

const standsIn = (value: unknown): boolean =>
  !!value && typeof value === 'object' && Object.entries(value).some(([k, v]) => (k.endsWith('_id') && typeof v === 'number' && v < 0) || standsIn(v));
const PATH_ID = /\/(customers|vendors)\/(-\d+)/;

/** A save made with a stand-in id: send what waits first, then go on with the real one. */
setRealIds(async (path, body) => {
  const stand = path.match(PATH_ID)?.[2];
  if (!stand && !standsIn(body)) return { path, body };
  await loaded;
  const swap = () => {
    if (stand && !box.ids[stand]) throw new ApiError(422, 'This customer or vendor was added without internet and is not saved yet.');
    return { path: stand ? path.replace(stand, String(box.ids[stand])) : path, body: withRealIds(body) };
  };
  try {
    return swap();
  } catch {
    await sendWaiting();
    // Still no internet: handled like any other save without it.
    if (offline) throw new ApiError(0, 'No internet');
    return swap();
  }
});

const stops = (e: unknown) => !(e instanceof ApiError) || e.status === 0 || e.status === 401 || e.status === 409 || e.status === 429 || e.status >= 500;

/** The server failing on one entry must not hold up the others for ever: after three times it is set aside. */
async function setAside(id: string, err: unknown): Promise<boolean> {
  if (!(err instanceof ApiError) || err.status !== 500) return false;
  const tries = (box.entries.find((e) => e.id === id)?.tries ?? 0) + 1;
  await update(id, { tries });
  return tries >= 3;
}

let running: Promise<void> | null = null;
/** Send what waits. Asked again while at it, it answers when that round is done. */
export function sendWaiting(): Promise<void> {
  running ??= send().finally(() => {
    running = null;
  });
  return running;
}

async function send(): Promise<void> {
  await loaded;
  if (!owner) return;
  const list = mine.filter((e) => !e.error);
  if (!list.length) return;
  const from = owner;
  sending = true;
  changed();
  const done: string[] = [];
  const drafts: string[] = [];
  try {
    // The server's idea of the business open now must be the one it was entered in.
    const me = await api<{ active_company: { id: number } | null; user: { id: number } }>('GET', '/me');
    if (me.user?.id !== from.user || me.active_company?.id !== from.company) return told?.otherBusiness();
    for (const e of list) {
      if (owner !== from) return;
      // Deleted or corrected since this round began.
      if (!box.entries.some((x) => x.id === e.id)) continue;
      now = e.id;
      changed();
      let savedId = e.savedId;
      let number = '';
      if (!savedId) {
        try {
          const res = await api<{ data?: { id: number } }>('POST', e.path, withRealIds(e.body), { key: e.id });
          savedId = res?.data?.id;
          if (e.tempId && savedId) box = { ...box, ids: { ...box.ids, [String(e.tempId)]: savedId } };
          if (e.then && savedId) await update(e.id, { savedId });
        } catch (err) {
          if (await setAside(e.id, err)) {
            await update(e.id, { error: 'The server could not save this. Send it again, or open and check it.' });
            continue;
          }
          if (stops(err)) return;
          await update(e.id, { error: (err as Error).message, repeat: !!(err as ApiError).fieldErrors?.confirm_duplicate });
          continue;
        }
      }
      let said = `${e.label}${e.party ? ` for ${e.party}` : ''} saved.`;
      let notDone = false;
      if (e.then && savedId) {
        try {
          const res = await api<{ data?: { invoice_number?: string; quote_number?: string } }>('POST', `${e.path}/${savedId}/${e.then}`, {}, { key: `${e.id}-2` });
          number = res?.data?.invoice_number ?? res?.data?.quote_number ?? '';
          said = `${e.label} ${number} ${e.then === 'finalize' ? 'issued' : 'marked sent'}${e.party ? ` for ${e.party}` : ''}.`;
        } catch (err) {
          const aside = await setAside(e.id, err);
          if (!aside && stops(err)) return;
          notDone = true;
          said = `${e.label}${e.party ? ` for ${e.party}` : ''} saved as a draft. ${aside ? 'Open it to finish it.' : (err as Error).message}`;
        }
      }
      await drop(e.id);
      (notDone ? drafts : done).push(said);
    }
  } catch {
    // No connection after all; everything stays.
  } finally {
    sending = false;
    now = null;
    changed();
    if (done.length || drafts.length) told?.sent(done, drafts);
  }
}
