/**
 * What was last seen, kept on the phone so screens open without internet, and
 * the customers and items ready for a new bill. Written for one person and
 * business; anyone else starts empty.
 */
import { dehydrate, DehydratedState, hydrate, QueryClient } from '@tanstack/react-query';

import { get } from '@/api/client';
import type { Customer, Paginated } from '@/api/types';

import { readJson, removeFile, writeJson } from './files';

const FILE = 'last-seen.json';
const DAYS = 14;
/** Beyond this the oldest screens are left out: the file is read on every start. */
const MAX_CHARS = 4_000_000;

export type ItemRow = { id: number; name: string; sku?: string | null; hsn_sac: string | null; unit: string; rate: string; gst_rate: string; stock: number | null };
type Ready = { at: number; customers: Customer[]; items: ItemRow[] };
type Saved = { owner: string; at: number; state: DehydratedState; ready: Ready | null };

let owner = '';
let ready: Ready | null = null;
let timer: ReturnType<typeof setTimeout> | null = null;
let filling = false;

export async function openSaved(qc: QueryClient, forOwner: string) {
  if (owner === forOwner) return;
  owner = forOwner;
  ready = null;
  const saved = await readJson<Saved>(FILE);
  if (saved?.owner === forOwner && Date.now() - saved.at < DAYS * 86_400_000) {
    hydrate(qc, saved.state);
    ready = saved.ready;
  }
}

export function closeSaved() {
  owner = '';
  ready = null;
  if (timer) clearTimeout(timer);
  timer = null;
  removeFile(FILE);
}

/** Save a few seconds after the last change. */
export function keepSaved(qc: QueryClient) {
  return qc.getQueryCache().subscribe((event) => {
    if (event.type !== 'updated' || event.action.type !== 'success' || !owner || timer) return;
    timer = setTimeout(() => {
      timer = null;
      void write(qc);
    }, 4000);
  });
}

async function write(qc: QueryClient) {
  const forOwner = owner;
  if (!forOwner) return;
  const state = dehydrate(qc, { shouldDehydrateQuery: (q) => q.state.status === 'success' && !JSON.stringify(q.queryKey).includes('"search"') });
  state.queries.sort((a, b) => b.state.dataUpdatedAt - a.state.dataUpdatedAt);
  let size = 0;
  state.queries = state.queries.filter((q) => (size += JSON.stringify(q.state.data)?.length ?? 0) < MAX_CHARS);
  state.mutations = [];
  if (forOwner !== owner) return;
  await writeJson(FILE, { owner: forOwner, at: Date.now(), state, ready } satisfies Saved).catch(() => {});
}

/** Fetch every customer and item for use without internet, at most every two hours. */
export async function makeReady(qc: QueryClient, again = false) {
  if (filling || !owner || (!again && ready && Date.now() - ready.at < 2 * 3_600_000)) return;
  filling = true;
  const forOwner = owner;
  try {
    const customers: Customer[] = [];
    for (let page = 1; page <= 20; page++) {
      const res = await get<Paginated<Customer>>(`/customers?per_page=100&page=${page}`);
      customers.push(...res.data);
      if (res.meta.current_page >= res.meta.last_page) break;
    }
    const items = await get<ItemRow[]>('/products/search?all=1');
    await qc.prefetchQuery({ queryKey: ['states'], queryFn: async () => (await get<{ data: unknown }>('/states')).data, staleTime: Infinity });
    if (forOwner !== owner) return;
    ready = { at: Date.now(), customers, items };
    await write(qc);
  } catch {
    // Next time.
  } finally {
    filling = false;
  }
}

export function savedCustomers(search = ''): Paginated<Customer> | null {
  if (!ready) return null;
  const q = search.trim().toLowerCase();
  const data = ready.customers.filter((c) => [c.name, c.phone, c.gstin].some((v) => (v ?? '').toLowerCase().includes(q)));
  return { data, meta: { current_page: 1, last_page: 1, total: data.length, per_page: data.length } } as Paginated<Customer>;
}

export function savedItems(search: string): ItemRow[] | null {
  if (!ready) return null;
  const q = search.trim().toLowerCase();
  return ready.items.filter((p) => [p.name, p.sku, p.hsn_sac].some((v) => (v ?? '').toLowerCase().includes(q))).slice(0, 50);
}

export function addSavedCustomer(c: Customer) {
  if (ready) ready = { ...ready, customers: [c, ...ready.customers] };
}
