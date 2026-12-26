import * as SecureStore from 'expo-secure-store';

import { API_URL } from '@/config';

const TOKEN_KEY = 'apna.token';

let memoryToken: string | null = null;
let onUnauthorized: (() => void) | null = null;

export const tokenStore = {
  async load() {
    memoryToken = await SecureStore.getItemAsync(TOKEN_KEY);
    return memoryToken;
  },
  async save(token: string) {
    memoryToken = token;
    await SecureStore.setItemAsync(TOKEN_KEY, token);
  },
  async clear() {
    memoryToken = null;
    unanswered.clear();
    await SecureStore.deleteItemAsync(TOKEN_KEY);
  },
  get: () => memoryToken,
};

export function setUnauthorizedHandler(fn: () => void) {
  onUnauthorized = fn;
}

/** Every failed request becomes one of these — screens show `message`, forms show `fieldErrors`. */
export class ApiError extends Error {
  status: number;
  fieldErrors: Record<string, string>;
  constructor(status: number, message: string, fieldErrors: Record<string, string> = {}) {
    super(message);
    this.status = status;
    this.fieldErrors = fieldErrors;
  }
}

/** Not an error: there was no internet, and the entry is kept on the phone to be sent later. */
export class KeptError extends ApiError {
  constructor() {
    super(0, 'Saved on this phone. It is sent when the internet is back.');
  }
}

/** How a save may be kept when there is no internet. See offline/outbox. */
export type KeepInfo = {
  label: string;
  party?: string;
  amount?: number;
  then?: string;
  form?: unknown;
  /** The entry this one corrects. */
  replaces?: string;
  /** For something the next form needs at once: the record to go on with, under a stand-in id. */
  stub?: (id: number) => unknown;
};
type Keeper = (path: string, body: unknown, key: string, info: KeepInfo, sameScreen: boolean) => Promise<{ value: unknown } | null>;
let keeper: Keeper | null = null;
export const setKeeper = (k: Keeper) => {
  keeper = k;
};
/** Stand-in ids of customers and vendors made without internet, and how to get the real ones. */
let realIds: ((path: string, body: unknown) => Promise<{ path: string; body: unknown }>) | null = null;
export const setRealIds = (fn: typeof realIds) => {
  realIds = fn;
};
/** Where the person is now, to know if they are still on the form that asked. */
let screen: () => string = () => '';
export const setScreen = (fn: () => string) => {
  screen = fn;
};
let onAnswer: ((ok: boolean) => void) | null = null;
export const setConnectionHandler = (fn: (ok: boolean) => void) => {
  onAnswer = fn;
};

type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

/** A dead connection must end in a message, not an endless spinner. */
const TIMEOUT_MS = 45_000;
const UPLOAD_TIMEOUT_MS = 120_000;

/**
 * Saves that got no reply, by what was sent. Sending the same thing again
 * carries the same Idempotency-Key, so the server answers with what it already
 * saved instead of saving it twice. Any reply at all ends the entry.
 */
const unanswered = new Map<string, string>();
export const newKey = () => `${Date.now().toString(36)}-${Math.random().toString(36).slice(2)}${Math.random().toString(36).slice(2)}`;

export async function api<T>(method: Method, path: string, body?: unknown, opts: { keep?: KeepInfo; key?: string } = {}): Promise<T> {
  let res: Response;
  let text: string;
  const isForm = typeof FormData !== 'undefined' && body instanceof FormData;
  const sent = opts.key ? null : method === 'POST' && !isForm && memoryToken ? `${path} ${JSON.stringify(body ?? {})}` : null;
  if (sent && !unanswered.has(sent)) unanswered.set(sent, newKey());
  const abort = new AbortController();
  const from = screen();
  const timer = setTimeout(() => abort.abort(), isForm ? UPLOAD_TIMEOUT_MS : TIMEOUT_MS);
  try {
    // An entry being sent from the outbox has its real ids already.
    const real = opts.key || isForm || !realIds ? { path, body } : await realIds(path, body);
    res = await fetch(`${API_URL}${real.path}`, {
      signal: abort.signal,
      method,
      headers: {
        Accept: 'application/json',
        ...(body !== undefined && !isForm ? { 'Content-Type': 'application/json' } : {}),
        ...(memoryToken ? { Authorization: `Bearer ${memoryToken}` } : {}),
        ...(opts.key ? { 'Idempotency-Key': opts.key } : sent ? { 'Idempotency-Key': unanswered.get(sent)! } : {}),
      },
      body: body === undefined ? undefined : isForm ? (body as FormData) : JSON.stringify(real.body),
    });
    text = await res.text();
  } catch (e) {
    // Refused before anything was sent.
    if (e instanceof ApiError && e.status !== 0) {
      if (sent) unanswered.delete(sent);
      throw e;
    }
    if (!(e instanceof ApiError)) onAnswer?.(false);
    // Kept with the key of this try: if it did arrive, the server knows it.
    if (sent && opts.keep && keeper) {
      const kept = keeper(path, body, unanswered.get(sent)!, opts.keep, screen() === from).catch((e) => {
        if (e instanceof KeptError) unanswered.delete(sent);
        throw e instanceof ApiError ? e : new ApiError(0, 'No internet, and this phone has no room to keep the entry. What you typed is still here.');
      });
      const done = await kept;
      if (done) {
        unanswered.delete(sent);
        return done.value as T;
      }
    }
    throw new ApiError(
      0,
      abort.signal.aborted
        ? 'No reply from Apna Invoice. Your internet may be slow. Please try again.'
        : 'Cannot reach Apna Invoice. Check your internet connection and try again.',
    );
  } finally {
    clearTimeout(timer);
  }
  onAnswer?.(true);
  if (sent) unanswered.delete(sent);

  let json: any = null;
  try {
    json = text ? JSON.parse(text) : null;
  } catch {
    json = null;
  }

  if (!res.ok) {
    if (res.status === 401 && memoryToken) onUnauthorized?.();
    const fieldErrors: Record<string, string> = {};
    if (json?.errors && typeof json.errors === 'object') {
      for (const [k, v] of Object.entries(json.errors)) fieldErrors[k] = Array.isArray(v) ? String(v[0]) : String(v);
    }
    const message =
      res.status === 429
        ? 'Too many tries. Please wait a minute and try again.'
        : res.status === 403
          ? json?.message || 'Your role does not allow this. Ask the business owner.'
          : res.status === 404
            ? 'This is not there any more, or this app needs an update.'
            : json?.message || `Something went wrong (${res.status}). Please try again.`;
    throw new ApiError(res.status, message, fieldErrors);
  }
  return json as T;
}

export const get = <T>(path: string) => api<T>('GET', path);
export const post = <T>(path: string, body: unknown = {}, keep?: KeepInfo) => api<T>('POST', path, body, { keep });
export const put = <T>(path: string, body: unknown) => api<T>('PUT', path, body);
export const patch = <T>(path: string, body: unknown) => api<T>('PATCH', path, body);
export const del = <T>(path: string, body?: unknown) => api<T>('DELETE', path, body);

/**
 * Multipart upload (logo, GSTR-2B file, attachments). `file` is a picked asset:
 * { uri, name, type }. Extra fields go alongside it.
 */
export function upload<T>(path: string, field: string, file: { uri: string; name: string; type: string }, fields: Record<string, string> = {}) {
  const form = new FormData();
  // React Native's FormData accepts { uri, name, type } for files
  form.append(field, file as unknown as Blob);
  for (const [k, v] of Object.entries(fields)) form.append(k, v);
  return api<T>('POST', path, form);
}

/** Query string from an object, skipping empty values. */
export function qs(params: Record<string, string | number | undefined | null>): string {
  const parts = Object.entries(params)
    .filter(([, v]) => v !== undefined && v !== null && v !== '')
    .map(([k, v]) => `${encodeURIComponent(k)}=${encodeURIComponent(String(v))}`);
  return parts.length ? `?${parts.join('&')}` : '';
}

export function authHeader(): Record<string, string> {
  return memoryToken ? { Authorization: `Bearer ${memoryToken}` } : {};
}
