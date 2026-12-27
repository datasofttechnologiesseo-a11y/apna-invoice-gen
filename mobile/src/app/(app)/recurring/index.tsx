import { type Href, router } from 'expo-router';
import { Alert, View } from 'react-native';

import type { Recurring } from '@/api/compliance';
import { AppText } from '@/components/app-text';
import { Card, EmptyState, ErrorState, Loading } from '@/components/blocks';
import { Button } from '@/components/button';
import { Screen } from '@/components/screen';
import { Pill } from '@/components/status-pill';
import { useRecurring, useRecurringAction } from '@/hooks/compliance';
import { colors, fonts } from '@/theme';
import { date, money } from '@/utils/format';

/** Invoices that copy themselves into drafts on a schedule. */
export default function RecurringInvoices() {
  const q = useRecurring();
  const act = useRecurringAction();
  const failed = (e: Error) => Alert.alert('Could not change it', e.message);
  const stop = (r: Recurring) =>
    Alert.alert('Stop repeating?', `No more copies of ${r.number ?? 'this invoice'} are made. Invoices already made stay.`, [
      { text: 'Keep', style: 'cancel' },
      { text: 'Stop', style: 'destructive', onPress: () => act.mutate({ type: 'stop', id: r.id }, { onError: failed }) },
    ]);

  return (
    <Screen nav="back" title="Recurring invoices" subtitle="Copies are made as drafts" onRefresh={() => q.refetch()} refreshing={q.isRefetching}>
      {q.isLoading ? (
        <Loading />
      ) : !q.data ? (
        <ErrorState message={(q.error as Error)?.message ?? 'Not found'} onRetry={() => q.refetch()} />
      ) : !q.data.length ? (
        <EmptyState icon="repeat-outline" title="Nothing repeats yet" body="Open an issued invoice, tap the three dots and choose Repeat." action="Open invoices" onAction={() => router.push('/invoices' as Href)} />
      ) : (
        q.data.map((r) => (
          <Card key={r.id}>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 10 }}>
              <View style={{ flex: 1, gap: 2 }}>
                <AppText style={{ fontFamily: fonts.semibold, fontSize: 15 }}>{r.customer ?? 'Customer'}</AppText>
                <AppText variant="small" color={colors.textMuted}>{r.number} · {r.frequency_label}</AppText>
              </View>
              <View style={{ alignItems: 'flex-end', gap: 5 }}>
                <AppText variant="money">{money(r.total)}</AppText>
                <Pill end label={r.finished ? 'Finished' : r.active ? 'On' : 'Paused'} tone={r.finished ? 'draft' : r.active ? 'paid' : 'due'} />
              </View>
            </View>
            <AppText variant="small" color={colors.textBody}>
              {r.finished ? 'No more copies' : `Next copy ${date(r.next_on)}`}
              {r.ends_on ? ` · until ${date(r.ends_on)}` : ''} · {r.runs} made so far
            </AppText>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
              <Button label="Open invoice" kind="soft" size="sm" onPress={() => router.push(`/invoices/${r.invoice_id}` as Href)} />
              {!r.finished ? <Button label={r.active ? 'Pause' : 'Start again'} kind="outline" size="sm" disabled={act.isPending} onPress={() => act.mutate({ type: 'toggle', id: r.id }, { onError: failed })} /> : null}
              <Button label="Stop" kind="danger" size="sm" disabled={act.isPending} onPress={() => stop(r)} />
            </View>
          </Card>
        ))
      )}
    </Screen>
  );
}
