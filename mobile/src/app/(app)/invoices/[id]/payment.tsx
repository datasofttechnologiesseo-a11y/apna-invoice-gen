import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Alert, TextInput, View } from 'react-native';

import { ApiError } from '@/api/client';
import { documentsApi } from '@/api/workspace';
import { AppText } from '@/components/app-text';
import { Card, Chips, ErrorState, Loading } from '@/components/blocks';
import { Button } from '@/components/button';
import { DateField } from '@/components/date-field';
import { Screen } from '@/components/screen';
import { TextField } from '@/components/text-field';
import { useInvoice, useRecordPayment } from '@/hooks/queries';
import { useDiscardGuard } from '@/hooks/use-discard-guard';
import { colors, fonts } from '@/theme';
import { money, today } from '@/utils/format';
import { downloadAndShare } from '@/utils/share';

/** Same methods as config/payment_methods.php on the web. */
const METHODS = [
  { value: 'upi', label: 'UPI' },
  { value: 'cash', label: 'Cash' },
  { value: 'neft', label: 'NEFT' },
  { value: 'imps', label: 'IMPS' },
  { value: 'rtgs', label: 'RTGS' },
  { value: 'cheque', label: 'Cheque' },
  { value: 'card', label: 'Card' },
  { value: 'other', label: 'Other' },
];
const NEEDS_REF = new Set(['upi', 'neft', 'imps', 'rtgs', 'cheque', 'card']);

export default function RecordPayment() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const q = useInvoice(Number(id));
  const save = useRecordPayment(Number(id), q.data?.customer.name);
  const [typed, setAmount] = useState<string | null>(null);
  const [method, setMethod] = useState('upi');
  const [on, setOn] = useState(today());
  const [ref, setRef] = useState('');
  const inv = q.data;

  const leave = useDiscardGuard((typed !== null || ref.trim() !== '') && !save.isSuccess);

  if (q.isLoading) return <Screen nav="close" title="Record payment"><Loading /></Screen>;
  if (!inv) return <Screen nav="close" title="Record payment"><ErrorState message={(q.error as Error)?.message ?? 'Not found'} onRetry={() => q.refetch()} /></Screen>;

  // Defaults to the full balance until the user types something.
  const amount = typed ?? String(inv.effective_balance);

  const value = Number(amount.replace(/,/g, '')) || 0;
  const errors = save.error instanceof ApiError ? save.error.fieldErrors : {};
  const quick = [inv.effective_balance, Math.round(inv.effective_balance / 2)].filter((v, i, a) => v > 0 && a.indexOf(v) === i);

  const submit = (again = false) =>
    save.mutate(
      { amount: value, method, received_at: on, reference_number: ref.trim() || undefined, ...(again ? { confirm_duplicate: true } : {}) },
      {
        onSuccess: (res) => {
          leave();
          router.back();
          const p = res?.data;
          if (!p?.id) return;
          // offer the receipt right away, as the web does after saving a payment
          Alert.alert('Payment saved', `${money(p.amount)} recorded · receipt ${p.receipt_number}.`, [
            { text: 'Done', style: 'cancel' },
            { text: 'Share receipt', onPress: () => downloadAndShare(documentsApi.receiptPath(p.id), `receipt-${p.receipt_number}.pdf`) },
          ]);
        },
      },
    );

  return (
    <Screen
      nav="close"
      title="Record payment"
      subtitle={`${inv.display_number} · ${inv.customer.name}`}
      footer={
        <Button
          label={value >= inv.effective_balance ? `Save ${money(value)} · mark paid` : `Save ${money(value)}`}
          loading={save.isPending}
          disabled={value <= 0}
          onPress={() => submit()}
        />
      }
    >
      <Card style={{ alignItems: 'center', backgroundColor: colors.tealTint }}>
        <AppText variant="label" color={colors.tealDark}>
          Amount received · {money(inv.effective_balance)} due
        </AppText>
        <View style={{ flexDirection: 'row', alignItems: 'baseline', gap: 4 }}>
          <AppText style={{ fontFamily: fonts.displayHeavy, fontSize: 28 }} color={colors.tealDark}>
            ₹
          </AppText>
          <TextAmount value={amount} onChange={setAmount} />
        </View>
        <View style={{ flexDirection: 'row', gap: 8 }}>
          {quick.map((v, i) => (
            <Button key={v} label={i === 0 ? 'Full balance' : money(v)} kind={value === v ? 'primary' : 'outline'} size="sm" onPress={() => setAmount(String(v))} />
          ))}
        </View>
        {errors.amount ? <AppText variant="small" color={colors.redText}>{errors.amount}</AppText> : null}
      </Card>

      <AppText variant="label" color={colors.textBody}>Paid by</AppText>
      <Chips value={method} options={METHODS} onChange={setMethod} />

      <DateField label="Date received" quick value={on} onChange={setOn} min={inv.invoice_date} max={today()} error={errors.received_at} />

      {NEEDS_REF.has(method) ? (
        <TextField label={`${METHODS.find((m) => m.value === method)?.label} reference (optional)`} value={ref} onChangeText={setRef} placeholder="Transaction / cheque number" autoCapitalize="characters" error={errors.reference_number} />
      ) : null}
      {save.error ? <AppText variant="small" color={colors.redText}>{(save.error as Error).message}</AppText> : null}
      {errors.confirm_duplicate ? <Button label="It is a second payment, save it" kind="outline" size="md" loading={save.isPending} onPress={() => submit(true)} /> : null}
    </Screen>
  );
}

function TextAmount({ value, onChange }: { value: string; onChange: (v: string) => void }) {
  return (
    <TextInput
      accessibilityLabel="Amount received"
      value={value}
      onChangeText={(t) => onChange(t.replace(/[^\d.]/g, ''))}
      keyboardType="decimal-pad"
      selectTextOnFocus
      maxFontSizeMultiplier={1.2}
      style={{ fontFamily: fonts.displayHeavy, fontSize: 42, color: colors.navy, textAlign: 'center', minWidth: 140, paddingVertical: 4 }}
    />
  );
}
