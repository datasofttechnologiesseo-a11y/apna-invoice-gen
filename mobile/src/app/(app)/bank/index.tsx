import { type Href, router } from 'expo-router';
import { useState } from 'react';
import { Alert, View } from 'react-native';

import type { BankAction, BankEntry, BankLine, BankStatus } from '@/api/compliance';
import { AppText } from '@/components/app-text';
import { Card, Chips, EmptyState } from '@/components/blocks';
import { Button } from '@/components/button';
import { PagedList } from '@/components/paged-list';
import { BarAction, Screen } from '@/components/screen';
import { useBankAction, useBankLines } from '@/hooks/compliance';
import { useCan } from '@/hooks/role';
import { colors, fonts } from '@/theme';
import { date, money } from '@/utils/format';

/** Bank statement lines, matched with what is in the books. */
export default function BankMatching() {
  const [status, setStatus] = useState<BankStatus>('unmatched');
  const [account, setAccount] = useState('');
  const can = useCan();
  const q = useBankLines(status, account);
  const act = useBankAction();
  const head = q.data?.pages[0];
  const upload = () => router.push('/bank/upload' as Href);
  const run = (a: BankAction, tell = false) =>
    act.mutate(a, { onSuccess: (r) => tell && Alert.alert('Bank matching', r.message), onError: (e) => Alert.alert('Could not do this', e.message) });
  const settle = () =>
    Alert.alert('Record the sure ones?', 'A payment is recorded where the full balance and the name on the statement both match one open bill.', [
      { text: 'Not now', style: 'cancel' },
      { text: 'Record', onPress: () => run({ type: 'settle' }, true) },
    ]);

  return (
    <Screen
      scroll={false}
      nav="back"
      title="Bank matching"
      subtitle={head ? `${head.counts.unmatched} to match · ${money(head.totals.unmatched_in)} in, ${money(head.totals.unmatched_out)} out` : undefined}
      right={<BarAction icon="cloud-upload-outline" label="Upload statement" onPress={upload} />}
      headerExtra={
        <Chips
          value={status}
          onChange={setStatus}
          options={[
            { value: 'unmatched', label: `To match${head ? ` · ${head.counts.unmatched}` : ''}` },
            { value: 'matched', label: `Matched${head ? ` · ${head.counts.matched}` : ''}` },
            { value: 'ignored', label: `Set aside${head ? ` · ${head.counts.ignored}` : ''}` },
          ]}
        />
      }
      collapsible={
        head && (head.accounts.length > 1 || (status === 'unmatched' && head.counts.unmatched > 0)) ? (
          <View style={{ gap: 8 }}>
            {head.accounts.length > 1 ? <Chips value={account} options={[{ value: '', label: 'All accounts' }, ...head.accounts.map((a) => ({ value: a, label: a }))]} onChange={setAccount} /> : null}
            {status === 'unmatched' && head.counts.unmatched > 0 ? (
              <View style={{ flexDirection: 'row', gap: 8 }}>
                <Button label="Match again" kind="soft" size="sm" disabled={act.isPending} onPress={() => run({ type: 'auto' }, true)} />
                {head.any_sure ? <Button label="Record the sure ones" kind="accent" size="sm" disabled={act.isPending} onPress={settle} /> : null}
              </View>
            ) : null}
          </View>
        ) : undefined
      }
    >
      <PagedList
        query={q}
        tabBar={false}
        renderItem={(l) => <LineCard l={l} busy={act.isPending} run={run} expenses={can.expenses} />}
        empty={
          head?.statements.length ? (
            <EmptyState icon="checkmark-done-outline" title={status === 'unmatched' ? 'Everything is matched' : 'Nothing here'} />
          ) : (
            <EmptyState icon="swap-horizontal-outline" title="No statement yet" body="Upload the statement you downloaded from your bank. Its lines are matched with your payments and expenses." action="Upload statement" onAction={upload} />
          )
        }
      />
    </Screen>
  );
}

const about = (e: BankEntry) => [e.kind, e.party, e.document, e.date ? date(e.date, true) : null].filter(Boolean).join(' · ');

function LineCard({ l, busy, run, expenses }: { l: BankLine; busy: boolean; run: (a: BankAction) => void; expenses: boolean }) {
  const match = (candidate: string) => run({ type: 'match', line: l.id, candidate });
  return (
    <Card>
      <View style={{ flexDirection: 'row', gap: 10 }}>
        <View style={{ flex: 1, gap: 2 }}>
          <AppText style={{ fontFamily: fonts.medium, fontSize: 14 }}>{l.description ?? 'Bank line'}</AppText>
          <AppText variant="small" color={colors.textMuted}>{date(l.date)}{l.reference ? ` · ${l.reference}` : ''}</AppText>
        </View>
        <View style={{ alignItems: 'flex-end' }}>
          <AppText variant="money" color={l.money_in ? colors.greenText : colors.text}>{money(l.amount, { paise: true })}</AppText>
          <AppText variant="small" color={colors.textMuted}>{l.money_in ? 'came in' : 'went out'}</AppText>
        </View>
      </View>

      {l.status === 'matched' ? (
        <>
          <AppText variant="small" color={colors.textBody}>Matched with {l.matched ? about(l.matched) : 'an entry since removed'}</AppText>
          <Button label="Undo the match" kind="outline" size="sm" disabled={busy} onPress={() => run({ type: 'unmatch', line: l.id })} />
        </>
      ) : l.status === 'ignored' ? (
        <Button label="Bring back" kind="outline" size="sm" disabled={busy} onPress={() => run({ type: 'unmatch', line: l.id })} />
      ) : (
        <>
          {l.already_entered ? <AppText variant="small" color={colors.amberText}>{l.already_entered}</AppText> : null}
          {l.suggestions.map((s) => (
            <Offer key={s.key} text={`In your books: ${about(s)}`} label="Match" busy={busy} onPress={() => match(s.key)} />
          ))}
          {l.open_bills.map((b) => (
            <Offer key={b.key} text={`Open bill ${b.number} · ${b.party} · ${money(b.balance)} due${b.tds ? ` · TDS ${money(b.tds)}` : ''}`} label="Record payment" busy={busy} onPress={() => match(b.key)} />
          ))}
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
            {!l.money_in && expenses ? (
              <Button label="Add as expense" kind="outline" size="sm" disabled={busy} onPress={() => router.push(`/bank/expense?line=${l.id}&amount=${l.amount}&about=${encodeURIComponent((l.description ?? '').slice(0, 150))}` as Href)} />
            ) : null}
            <Button label="Set aside" kind="ghost" size="sm" disabled={busy} onPress={() => run({ type: 'ignore', line: l.id })} />
          </View>
        </>
      )}
    </Card>
  );
}

function Offer({ text, label, busy, onPress }: { text: string; label: string; busy: boolean; onPress: () => void }) {
  return (
    <View style={{ backgroundColor: colors.tealTint, borderRadius: 14, padding: 12, gap: 8 }}>
      <AppText variant="small" color={colors.textBody}>{text}</AppText>
      <Button label={label} size="sm" disabled={busy} onPress={onPress} accessibilityLabel={`${label}. ${text}`} />
    </View>
  );
}
