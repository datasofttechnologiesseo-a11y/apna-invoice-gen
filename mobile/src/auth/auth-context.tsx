import { useQueryClient } from '@tanstack/react-query';
import * as SecureStore from 'expo-secure-store';
import { createContext, ReactNode, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react';
import { AppState } from 'react-native';

import { ApiError, setUnauthorizedHandler, tokenStore } from '@/api/client';
import { authApi } from '@/api/endpoints';
import { setOutboxOwner } from '@/offline/outbox';
import { closeSaved, openSaved } from '@/offline/saved-pages';
import type { ActiveCompany, AuthResponse, Me, User } from '@/api/types';

type Status = 'loading' | 'signedOut' | 'signedIn';

type AuthState = {
  status: Status;
  user: User | null;
  company: ActiveCompany | null;
  seenWelcome: boolean;
  markWelcomeSeen: () => void;
  signIn: (email: string, password: string) => Promise<void>;
  signUp: (input: Parameters<typeof authApi.register>[0]) => Promise<void>;
  signOut: () => Promise<void>;
  /** The server ended this sign-in, usually because the account was opened on another phone. */
  signedOutElsewhere: boolean;
  refreshMe: () => Promise<void>;
  /** After account deletion: forget everything locally without calling logout. */
  forget: () => Promise<void>;
};

const Ctx = createContext<AuthState | null>(null);
const WELCOME_KEY = 'apna.welcome';
/** Who was signed in last, so the app opens without internet. */
const ME_KEY = 'apna.me';

const readMe = async (): Promise<Pick<Me, 'user' | 'active_company'> | null> => {
  try {
    return JSON.parse((await SecureStore.getItemAsync(ME_KEY)) ?? 'null');
  } catch {
    return null;
  }
};

export function AuthProvider({ children }: { children: ReactNode }) {
  const qc = useQueryClient();
  const [status, setStatus] = useState<Status>('loading');
  const [user, setUser] = useState<User | null>(null);
  const [company, setCompany] = useState<ActiveCompany | null>(null);
  const [seenWelcome, setSeenWelcome] = useState(true);

  /** What this person and business has kept on the phone. */
  const opened = useRef('');
  const open = useCallback(
    async (me: Pick<Me, 'user' | 'active_company'>) => {
      const key = `${me.user.id}:${me.active_company?.id ?? 0}`;
      // Switched to another business on the web: what is on screen is the old one's.
      if (opened.current && opened.current !== key) void qc.resetQueries();
      opened.current = key;
      setOutboxOwner(me.active_company ? { user: me.user.id, company: me.active_company.id, companyName: me.active_company.name } : null);
      await openSaved(qc, key);
    },
    [qc],
  );

  /** Show who is signed in, and remember it for an offline start. */
  const show = useCallback((me: Pick<Me, 'user' | 'active_company'>) => {
    setUser(me.user);
    setCompany(me.active_company);
    void open(me);
    SecureStore.setItemAsync(ME_KEY, JSON.stringify({ user: me.user, active_company: me.active_company })).catch(() => {});
  }, [open]);

  const [signedOutElsewhere, setSignedOutElsewhere] = useState(false);

  const forget = useCallback(async () => {
    await tokenStore.clear();
    await SecureStore.deleteItemAsync(ME_KEY).catch(() => {});
    qc.clear();
    opened.current = '';
    closeSaved();
    setOutboxOwner(null);
    setUser(null);
    setCompany(null);
    setStatus('signedOut');
  }, [qc]);

  useEffect(() => {
    setUnauthorizedHandler(() => {
      setSignedOutElsewhere(true);
      forget();
    });
    (async () => {
      setSeenWelcome((await SecureStore.getItemAsync(WELCOME_KEY)) === '1');
      const token = await tokenStore.load();
      if (!token) return setStatus('signedOut');
      // Known already: open at once with what was last seen, and check meanwhile.
      const last = await readMe();
      if (last?.user) {
        await open(last);
        setUser(last.user);
        setCompany(last.active_company ?? null);
        setStatus('signedIn');
      }
      try {
        show(await authApi.me());
        setStatus('signedIn');
      } catch (e) {
        // Signed out only when the server refuses the token. No internet or a
        // server fault keeps the login: screens show "Try again" instead.
        if (e instanceof ApiError && e.status === 401) return forget();
        setStatus('signedIn');
      }
    })().catch(() => setStatus('signedOut'));
  }, [forget, open, show]);

  // Opened without internet and no name to show: ask again on return to the app.
  useEffect(() => {
    if (status !== 'signedIn' || user) return;
    const sub = AppState.addEventListener('change', (s) => {
      if (s === 'active') authApi.me().then(show).catch(() => {});
    });
    return () => sub.remove();
  }, [status, user, show]);

  const accept = useCallback(async (res: AuthResponse) => {
    await tokenStore.save(res.token);
    await SecureStore.setItemAsync(WELCOME_KEY, '1');
    setSeenWelcome(true);
    setSignedOutElsewhere(false);
    show(res);
    setStatus('signedIn');
  }, [show]);

  const value = useMemo<AuthState>(
    () => ({
      status,
      user,
      company,
      seenWelcome,
      markWelcomeSeen: () => {
        setSeenWelcome(true);
        SecureStore.setItemAsync(WELCOME_KEY, '1').catch(() => {});
      },
      signIn: async (email, password) => accept(await authApi.login(email.trim().toLowerCase(), password)),
      signUp: async (input) => accept(await authApi.register(input)),
      signedOutElsewhere,
      signOut: async () => {
        await authApi.logout().catch(() => {});
        await forget();
        setSignedOutElsewhere(false);
      },
      refreshMe: async () => {
        show(await authApi.me());
      },
      forget,
    }),
    [status, user, company, seenWelcome, signedOutElsewhere, accept, forget, show],
  );

  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}

export function useAuth() {
  const v = useContext(Ctx);
  if (!v) throw new Error('useAuth outside AuthProvider');
  return v;
}
