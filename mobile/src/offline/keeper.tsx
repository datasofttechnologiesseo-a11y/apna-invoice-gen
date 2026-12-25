import { useQueryClient } from '@tanstack/react-query';
import { Href, router, usePathname } from 'expo-router';
import { ReactNode, useEffect, useRef } from 'react';
import { Alert, AppState, Pressable, View } from 'react-native';
import { SafeAreaInsetsContext, useSafeAreaInsets } from 'react-native-safe-area-context';

import { setConnectionHandler, setScreen } from '@/api/client';
import { useAuth } from '@/auth/auth-context';
import { AppText } from '@/components/app-text';
import { Icon } from '@/components/icon';
import { releaseForms } from '@/hooks/use-discard-guard';
import { colors, fonts } from '@/theme';

import { connection, onOutbox, sendWaiting, useOutbox } from './outbox';
import { keepSaved, makeReady } from './saved-pages';

/** Around the signed-in app: keeps what was seen, sends what waits, and says which of the two is going on. */
export function OfflineKeeper({ children }: { children: ReactNode }) {
  const qc = useQueryClient();
  const { user, company, refreshMe } = useAuth();
  const path = usePathname();
  const at = useRef(path);
  useEffect(() => {
    at.current = path;
  }, [path]);
  const { entries, elsewhere, offline } = useOutbox();
  const insets = useSafeAreaInsets();

  useEffect(() => {
    setConnectionHandler(connection);
    setScreen(() => at.current);
    const stopKeeping = keepSaved(qc);
    const stopTelling = onOutbox({
      kept: (e, here) => {
        // Left the form while it was still trying: do not close what is open now.
        if (here) {
          releaseForms();
          if (router.canGoBack()) router.back();
        }
        Alert.alert(
          'Saved on this phone',
          e.label === 'Invoice' ? 'It is sent when the internet is back, and gets its number then.' : 'It is sent when the internet is back.',
        );
      },
      sent: (messages, drafts) => {
        void qc.invalidateQueries();
        // New customers now have their real ids.
        void makeReady(qc, true);
        const more = (list: string[]) => list.slice(0, 6).join('\n') + (list.length > 6 ? `\nand ${list.length - 6} more` : '');
        const told = messages.length ? more(messages) : '';
        // What was not issued comes first: it still needs the person.
        if (drafts.length) Alert.alert(drafts.length === 1 ? 'Saved as a draft' : `${drafts.length} saved as drafts`, more(drafts) + (told ? `\n\nAlso sent:\n${told}` : ''));
        else Alert.alert(messages.length === 1 ? 'Sent' : `${messages.length} entries sent`, told);
      },
      otherBusiness: () => void refreshMe().catch(() => {}),
    });
    const sub = AppState.addEventListener('change', (s) => {
      if (s !== 'active') return;
      void sendWaiting();
      void makeReady(qc);
    });
    return () => {
      stopKeeping();
      stopTelling();
      sub.remove();
    };
  }, [qc, refreshMe]);

  useEffect(() => {
    if (!user || !company) return;
    void sendWaiting();
    const t = setTimeout(() => void makeReady(qc), 3000);
    return () => clearTimeout(t);
  }, [qc, user, company]);

  const waiting = entries.some((e) => !e.error);
  useEffect(() => {
    if (!waiting) return;
    const t = setInterval(() => AppState.currentState === 'active' && void sendWaiting(), 30_000);
    return () => clearInterval(t);
  }, [waiting]);

  const wrong = entries.filter((e) => e.error).length;
  const text = wrong
    ? `${wrong} ${wrong === 1 ? 'entry needs' : 'entries need'} a correction`
    : entries.length
      ? `${entries.length} waiting to be sent`
      : elsewhere.length
        ? `${elsewhere.length} waiting in another business`
        : 'No internet. Showing what was last loaded.';
  const some = entries.length + elsewhere.length > 0;
  const show = offline || some;

  return (
    <View style={{ flex: 1, backgroundColor: some ? colors.amberTint : colors.slateTint }}>
      {show ? (
        <Pressable
          accessibilityRole={some ? 'button' : 'text'}
          disabled={!some}
          onPress={() => router.navigate('/waiting' as Href)}
          style={{ paddingTop: insets.top, paddingHorizontal: 16 }}
        >
          <View style={{ minHeight: 40, flexDirection: 'row', alignItems: 'center', gap: 8 }}>
            <Icon name={wrong ? 'alert-circle-outline' : offline ? 'cloud-offline-outline' : 'time-outline'} size={18} color={some ? colors.amberText : colors.navy} />
            <AppText style={{ flex: 1, fontFamily: fonts.semibold, fontSize: 13 }} color={some ? colors.amberText : colors.navy}>
              {text}
            </AppText>
            {some ? <AppText style={{ fontFamily: fonts.bold, fontSize: 13 }} color={colors.amberText}>See</AppText> : null}
          </View>
        </Pressable>
      ) : null}
      <SafeAreaInsetsContext.Provider value={show ? { ...insets, top: 0 } : insets}>
        <View style={{ flex: 1 }}>{children}</View>
      </SafeAreaInsetsContext.Provider>
    </View>
  );
}
