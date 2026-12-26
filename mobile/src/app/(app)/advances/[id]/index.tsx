import { type Href, router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Alert } from 'react-native';

import { ApiError } from '@/api/client';
import { Advance, advancesApi } from '@/api/compliance';
import { AppText } from '@/components/app-text';
import { Card, Chips, ErrorState, KeyValue, Loading, Row, SectionTitle } from '@/components/blocks';
import { Button } from '@/components/button';
import { DateField } from '@/components/date-field';
import { Screen } from '@/components/screen';
import { TextField } from '@/components/text-field';
import { useAdvance, useAdvanceAction } from '@/hooks/compliance';
import { amountText, METHODS } from '@/screens/payments/methods';
import { colors } from '@/theme';
import { date, money, today } from '@/utils/format';
import { downloadAndShare } from '@/utils/share';

/** One advance: its voucher, the invoices it was set against and any refund. */
export default function AdvanceDetail() {
  const id = Number(useLocalSearchParams<{ id: string }>().id);
  const q = useAdvance(id);
  return (
    <Screen nav="back" title={q.data?.voucher_number ?? 'Advance'} subtitle={q.data?.customer ?? undefined} onRefresh={() => q.refetch()} refreshing={q.isRefetching}>
      {q.isLoading ? <Loading /> : !q.data ? <ErrorState message={(q.error as Error)?.message ?? 'Not found'} onRetry={() => q.refetch()} /> : <Body a={q.data} />}
    </Screen>
  );
}

function Body({ a }: { a: Advance }) {
  const act = useAdvanceAction(a.id);
  const [refunding, setRefunding] = useState(false);
  const [busy, setBusy] = useState(false);
  const name = (n: string) => `${n.replace(/\W+/g, '-')}.pdf`;
  const pdf = async (path: string, file: string) => {
    setBusy(true);
    await downloadAndShare(path, file);
    setBusy(false);
  };
  const ask = (title: string, body: string, what: Parameters<typeof act.mutate>[0], after?: () => void) =>
    Alert.alert(title, body, [
      { text: 'Keep', style: 'cancel' },
      { text: 'Delete', style: 'destructive', onPress: () => act.mutate(what, { onSuccess: after, onError: (e) => Alert.alert('Could not delete', e.message) }) },
    ]);

  return (
    <>
      <Card>
        <KeyValue label="Received" value={money(a.amount, { paise: true })} strong />
        <KeyValue label="Not yet used" value={money(a.remaining, { paise: true })} />
        <KeyValue label="Date" value={date(a.received_on)} />
        <KeyValue label="Paid by" value={a.reference_number ? `${a.method_label} · ${a.reference_number}` : a.method_label} />
        <KeyValue label="Advance for" value={a.supply_kind === 'services' ? `${a.kind_label} · GST ${a.gst_rate}%` : a.kind_label} />
        {a.place_of_supply ? <KeyValue label="Place of supply" value={a.place_of_supply} /> : null}
        {a.tax > 0 ? (
          <>
            <KeyValue label="Taxable value" value={money(a.taxable_value, { paise: true })} />
            {a.igst > 0 ? (
              <KeyValue label="IGST" value={money(a.igst, { paise: true })} />
            ) : (
              <>
                <KeyValue label="CGST" value={money(a.cgst, { paise: true })} />
                <KeyValue label={a.state_tax_label} value={money(a.sgst, { paise: true })} />
              </>
            )}
          </>
        ) : null}
        {a.description ? <AppText variant="small" color={colors.textBody}>{a.description}</AppText> : null}
        {a.notes ? <AppText variant="small" color={colors.textBody}>{a.notes}</AppText> : null}
        <Button label="Share receipt voucher" icon="share-outline" kind="soft" size="md" loading={busy} onPress={() => pdf(advancesApi.pdfPath(a.id), name(a.voucher_number))} />
      </Card>

      {a.remaining > 0 ? (
        <AppText variant="small" color={colors.textMuted} style={{ paddingHorizontal: 4 }}>
          To use it, open an unpaid invoice of this customer and choose “Use an advance” in its menu.
        </AppText>
      ) : null}

      {a.adjustments.length ? (
        <>
          <SectionTitle title="Used on" />
          <Card style={{ paddingVertical: 2, gap: 0 }}>
            {a.adjustments.map((x, i) => (
              <Row key={x.id} divider={i < a.adjustments.length - 1} title={x.number ?? 'Invoice'} subtitle={date(x.adjusted_on)} trailing={<AppText variant="money">{money(x.amount)}</AppText>} onPress={() => router.push(`/invoices/${x.invoice_id}` as Href)} />
            ))}
          </Card>
        </>
      ) : null}

      {a.refunds.length ? (
        <>
          <SectionTitle title="Refunds" />
          {a.refunds.map((r) => (
            <Card key={r.id}>
              <KeyValue label={`${r.voucher_number} · ${date(r.refunded_on, true)}`} value={money(r.amount)} />
              {r.reason ? <AppText variant="small" color={colors.textMuted}>{r.reason}</AppText> : null}
              <Button label="Share refund voucher" icon="share-outline" kind="soft" size="md" disabled={busy} onPress={() => pdf(advancesApi.refundPdfPath(a.id, r.id), name(r.voucher_number))} />
              {a.can_remove_refund ? <Button label="Delete refund" kind="ghost" size="md" disabled={act.isPending} onPress={() => ask('Delete this refund?', 'The amount becomes open on the advance again.', { type: 'remove-refund', refund: r.id })} /> : null}
            </Card>
          ))}
        </>
      ) : null}

      {a.can_refund ? refunding ? <Refund a={a} act={act} onDone={() => setRefunding(false)} /> : <Button label="Refund the customer" icon="return-up-back-outline" kind="outline" size="md" onPress={() => setRefunding(true)} /> : null}
      {a.can_delete ? <Button label="Delete advance" kind="danger" size="md" disabled={act.isPending} onPress={() => ask('Delete this advance?', 'This cannot be undone.', { type: 'delete' }, () => router.back())} /> : null}
    </>
  );
}

function Refund({ a, act, onDone }: { a: Advance; act: ReturnType<typeof useAdvanceAction>; onDone: () => void }) {
  const [amount, setAmount] = useState(String(a.remaining));
  const [on, setOn] = useState(today());
  const [method, setMethod] = useState('upi');
  const [ref, setRef] = useState('');
  const [reason, setReason] = useState('');
  const errors = act.error instanceof ApiError ? act.error.fieldErrors : {};
  return (
    <Card>
      <AppText variant="h3" accessibilityRole="header">Record a refund</AppText>
      <AppText variant="small" color={colors.textMuted}>For money you have already paid back. A refund voucher is made.</AppText>
      <TextField label="Amount" value={amount} onChangeText={(t) => setAmount(amountText(t))} keyboardType="decimal-pad" error={errors.amount} />
      <DateField label="Refunded on" quick value={on} onChange={setOn} min={a.received_on} max={today()} error={errors.refunded_on} />
      <Chips value={method} options={METHODS} onChange={setMethod} />
      <TextField label="Reference (optional)" value={ref} onChangeText={setRef} autoCapitalize="characters" error={errors.reference_number} />
      <TextField label="Reason (optional)" value={reason} onChangeText={setReason} error={errors.reason} />
      {act.error ? <AppText variant="small" color={colors.redText}>{act.error.message}</AppText> : null}
      <Button
        label="Save refund"
        size="md"
        loading={act.isPending}
        disabled={!(Number(amount) > 0)}
        onPress={() => act.mutate({ type: 'refund', input: { refunded_on: on, amount: Number(amount), method, reference_number: ref.trim() || undefined, reason: reason.trim() || undefined } }, { onSuccess: onDone })}
      />
      <Button label="Cancel" kind="ghost" size="md" onPress={onDone} />
    </Card>
  );
}
