import { Href, router } from 'expo-router';
import { Alert, View } from 'react-native';

import { AppText } from '@/components/app-text';
import { Card, EmptyState } from '@/components/blocks';
import { Button } from '@/components/button';
import { Screen } from '@/components/screen';
import { Entry, removeEntry, retryEntry, sendWaiting, useOutbox } from '@/offline/outbox';
import { colors, fonts } from '@/theme';
import { money } from '@/utils/format';

const when = (at: string) => new Date(at).toLocaleString('en-IN', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
/** Forms that open again with what was entered. */
const FORMS: Record<string, string> = { Invoice: '/invoices/new', Quotation: '/quotations/new' };

/** Entries made without internet that the server does not have yet. */
export default function Waiting() {
  const { entries, elsewhere, sending, now } = useOutbox();
  const others = [...new Set(elsewhere.map((e) => e.companyName).filter(Boolean))].join(', ');
  const remove = (e: Entry) =>
    Alert.alert(`Delete this ${e.label.toLowerCase()}?`, 'It has not been sent and cannot be brought back.', [
      { text: 'Keep', style: 'cancel' },
      { text: 'Delete', style: 'destructive', onPress: async () => {
        if (!(await removeEntry(e.id))) Alert.alert('Being sent now', 'It has just been sent. Open it from its list to change or cancel it.');
      } },
    ]);

  return (
    <Screen nav="back" title="Waiting to be sent">
      {entries.length ? (
        <>
          <AppText variant="small" color={colors.textMuted}>
            Sent by itself when the internet is back and the app is open. An invoice gets its number then.
          </AppText>
          <Button label="Send now" icon="send" kind="soft" loading={sending} onPress={() => void sendWaiting()} />
        </>
      ) : (
        <EmptyState icon="checkmark-done-outline" title="Everything has been sent" />
      )}
      {elsewhere.length ? (
        <AppText variant="small" color={colors.amberText}>
          {elsewhere.length === 1 ? '1 entry was' : `${elsewhere.length} entries were`} made in {others || 'your other business'} and will be sent when you open that business.
        </AppText>
      ) : null}
      {entries.map((e) => (
        <Card key={e.id} style={{ gap: 8 }}>
          <View style={{ flexDirection: 'row', gap: 12 }}>
            <View style={{ flex: 1, gap: 2 }}>
              <AppText style={{ fontFamily: fonts.bold, fontSize: 15 }}>{e.party || e.label}</AppText>
              <AppText variant="small" color={colors.textMuted}>
                {[e.label, when(e.at), e.then === 'finalize' ? 'to be issued' : null].filter(Boolean).join(' · ')}
              </AppText>
            </View>
            {e.amount ? <AppText variant="money">{money(e.amount)}</AppText> : null}
          </View>
          {e.error ? <AppText variant="small" color={colors.redText}>{e.error}</AppText> : null}
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
            {e.error && e.form && FORMS[e.label] ? (
              <Button label="Open and correct" size="sm" onPress={() => router.push(`${FORMS[e.label]}?waiting=${encodeURIComponent(e.id)}` as Href)} />
            ) : null}
            {e.repeat ? (
              <Button label="It is a separate payment, save it" size="sm" onPress={() => void retryEntry(e.id, { confirm_duplicate: true })} />
            ) : null}
            {e.error ? <Button label="Send again" size="sm" kind="soft" onPress={() => void retryEntry(e.id)} /> : null}
            <Button label="Delete" size="sm" kind="outline" disabled={now === e.id} onPress={() => remove(e)} />
          </View>
        </Card>
      ))}
    </Screen>
  );
}
