import { type Href, router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Alert, View } from 'react-native';

import { ApiError } from '@/api/client';
import { einvoiceApi } from '@/api/compliance';
import { currentMonth, monthLabel, shiftMonth } from '@/api/purchases';
import { AppText } from '@/components/app-text';
import { Card, EmptyState, ErrorState, Loading, Row } from '@/components/blocks';
import { Button } from '@/components/button';
import { Screen } from '@/components/screen';
import { Pill } from '@/components/status-pill';
import { useEInvoiceMonth, useEInvoiceResults } from '@/hooks/compliance';
import { MonthSwitcher, StatTile } from '@/screens/purchases/parts';
import { date, money } from '@/utils/format';
import { pickFile } from '@/utils/pick-file';
import { downloadAndShare } from '@/utils/share';

/** A month's e-invoices in one file for the IRP, and the results back. Accepts ?month=YYYY-MM. */
export default function EInvoiceMonthScreen() {
  const params = useLocalSearchParams<{ month?: string }>();
  const [month, setMonth] = useState(/^\d{4}-(0[1-9]|1[0-2])$/.test(params.month ?? '') ? params.month! : currentMonth());
  const [busy, setBusy] = useState(false);
  const q = useEInvoiceMonth(month);
  const results = useEInvoiceResults();
  const d = q.data;

  const share = async () => {
    if (!d) return;
    setBusy(true);
    await downloadAndShare(einvoiceApi.monthFilePath(month), d.file_name, 'application/json');
    setBusy(false);
  };
  const upload = async () => {
    const file = await pickFile();
    if (!file) return;
    results.mutate(
      { month, file },
      {
        onSuccess: (r) => Alert.alert(r.saved ? 'Results saved' : 'Nothing saved', r.message),
        onError: (e) => Alert.alert('Could not read the file', (e as ApiError).fieldErrors?.result_file ?? e.message),
      },
    );
  };

  return (
    <Screen
      nav="back"
      title="E-invoices"
      subtitle="One file for the portal"
      onRefresh={() => q.refetch()}
      refreshing={q.isRefetching}
      headerExtra={<MonthSwitcher label={monthLabel(month)} onPrev={() => setMonth(shiftMonth(month, -1))} onNext={() => setMonth(shiftMonth(month, 1))} canNext={month < currentMonth()} />}
      footer={
        <View style={{ gap: 8 }}>
          <Button label={d?.pending ? `Share file for ${d.pending} invoice${d.pending === 1 ? '' : 's'}` : 'Share file'} icon="share-outline" size="md" disabled={!d?.pending} loading={busy} onPress={share} />
          <Button label="Upload portal results" icon="cloud-upload-outline" kind="soft" size="md" loading={results.isPending} onPress={upload} />
        </View>
      }
    >
      {q.isLoading ? (
        <Loading />
      ) : !d ? (
        <ErrorState message={(q.error as Error)?.message ?? 'Not found'} onRetry={() => q.refetch()} />
      ) : !d.rows.length ? (
        <EmptyState icon="document-text-outline" title={`Nothing for ${d.label}`} body="Invoices to GST registered buyers and exports are listed here once issued." />
      ) : (
        <>
          <View style={{ flexDirection: 'row', gap: 8 }}>
            <StatTile label="Ready" value={String(d.pending)} full={String(d.pending)} />
            <StatTile label="To fix" value={String(d.blocked)} full={String(d.blocked)} tone={d.blocked ? 'warn' : undefined} />
            <StatTile label="IRN saved" value={String(d.done)} full={String(d.done)} />
          </View>
          <Card style={{ paddingVertical: 2, gap: 0 }}>
            {d.rows.map((r, i) => (
              <Row
                key={r.id}
                divider={i < d.rows.length - 1}
                title={r.customer ?? r.number}
                subtitle={`${r.number} · ${r.errors[0] ?? date(r.date, true)}`}
                onPress={() => router.push(`/invoices/${r.id}/e-invoice` as Href)}
                trailing={
                  <View style={{ alignItems: 'flex-end', gap: 4 }}>
                    <AppText variant="money">{money(r.total)}</AppText>
                    <Pill end label={r.irn ? 'IRN saved' : r.errors.length ? 'To fix' : 'Ready'} tone={r.irn ? 'paid' : r.errors.length ? 'late' : 'info'} />
                  </View>
                }
              />
            ))}
          </Card>
        </>
      )}
    </Screen>
  );
}
