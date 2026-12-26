import { type Href, router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';

import { MEMO_GST_RATES } from '@/api/cash-memos';
import { ApiError } from '@/api/client';
import type { Customer } from '@/api/types';
import { AppText } from '@/components/app-text';
import { Chips, Segmented } from '@/components/blocks';
import { Button } from '@/components/button';
import { DateField } from '@/components/date-field';
import { PartyPicker } from '@/components/party-picker';
import { PickerRow, PickerSheet } from '@/components/picker-sheet';
import { Screen } from '@/components/screen';
import { SelectField } from '@/components/select-field';
import { TextField } from '@/components/text-field';
import { useSaveAdvance } from '@/hooks/compliance';
import { useLedger, useStates } from '@/hooks/queries';
import { useDiscardGuard } from '@/hooks/use-discard-guard';
import { amountText, METHODS } from '@/screens/payments/methods';
import { colors } from '@/theme';
import { money, today } from '@/utils/format';

const RATES = MEMO_GST_RATES.map((r) => ({ value: String(r), label: `${r}%` }));

/** Money received before the invoice. Accepts ?customer=ID. */
export default function NewAdvance() {
  const preset = Number(useLocalSearchParams<{ customer?: string }>().customer) || 0;
  const known = useLedger(preset);
  const states = useStates();
  const save = useSaveAdvance();
  const [picked, setPicked] = useState<Customer | null>(null);
  const [amount, setAmount] = useState('');
  const [on, setOn] = useState(today());
  const [method, setMethod] = useState('upi');
  const [ref, setRef] = useState('');
  const [kind, setKind] = useState<'services' | 'goods'>('services');
  const [rate, setRate] = useState('18');
  const [pos, setPos] = useState<number | null>(null);
  const [posOpen, setPosOpen] = useState(false);
  const [find, setFind] = useState('');
  const [what, setWhat] = useState('');
  const [notes, setNotes] = useState('');

  const customer = picked ?? known.data?.customer ?? null;
  const value = Number(amount) || 0;
  const errors = save.error instanceof ApiError ? save.error.fieldErrors : {};
  const leave = useDiscardGuard((!!picked || amount !== '' || what !== '' || notes !== '' || ref !== '') && !save.isSuccess);
  const stateId = pos ?? customer?.state?.id ?? null;
  const shown = (states.data ?? []).filter((s) => s.name.toLowerCase().includes(find.trim().toLowerCase()));

  const submit = () =>
    customer &&
    save.mutate(
      {
        customer_id: customer.id,
        received_on: on,
        amount: value,
        method,
        reference_number: ref.trim() || undefined,
        supply_kind: kind,
        gst_rate: kind === 'services' ? Number(rate) : undefined,
        place_of_supply_state_id: stateId ?? undefined,
        description: what.trim() || undefined,
        notes: notes.trim() || undefined,
      },
      {
        onSuccess: (r) => {
          leave();
          router.replace(`/advances/${r.data.id}` as Href);
        },
      },
    );

  return (
    <Screen nav="close" title="Record an advance" subtitle="Money received before the invoice" footer={<Button label={value > 0 ? `Save ${money(value)}` : 'Save advance'} disabled={!customer || value <= 0} loading={save.isPending} onPress={submit} />}>
      <PartyPicker value={customer} onChange={setPicked} error={errors.customer_id} />
      <TextField label="Amount received" value={amount} onChangeText={(t) => setAmount(amountText(t))} keyboardType="decimal-pad" prefix={<AppText color={colors.textMuted}>₹</AppText>} error={errors.amount} />
      <DateField label="Date received" quick value={on} onChange={setOn} max={today()} error={errors.received_on} />
      <AppText variant="label" color={colors.textBody}>Paid by</AppText>
      <Chips value={method} options={METHODS} onChange={setMethod} />
      {method !== 'cash' ? <TextField label="Reference (optional)" value={ref} onChangeText={setRef} autoCapitalize="characters" error={errors.reference_number} /> : null}

      <AppText variant="label" color={colors.textBody}>Advance for</AppText>
      <Segmented value={kind} options={[{ value: 'services', label: 'Services' }, { value: 'goods', label: 'Goods' }]} onChange={setKind} />
      {kind === 'services' ? (
        <>
          <AppText variant="label" color={colors.textBody}>GST rate</AppText>
          <Chips value={rate} options={RATES} onChange={setRate} />
          <AppText variant="small" color={errors.gst_rate ? colors.redText : colors.textMuted}>{errors.gst_rate ?? 'GST is taken as included in the amount. If the rate is not known yet, use 18%.'}</AppText>
        </>
      ) : (
        <AppText variant="small" color={colors.textMuted}>No GST is due on an advance for goods.</AppText>
      )}
      <SelectField label="Place of supply" value={states.data?.find((s) => s.id === stateId)?.name} placeholder="Choose the state" onPress={() => setPosOpen(true)} error={errors.place_of_supply_state_id} />
      <TextField label="What it is for (optional)" value={what} onChangeText={setWhat} maxLength={150} error={errors.description} />
      <TextField label="Notes (optional)" value={notes} onChangeText={setNotes} maxLength={500} multiline error={errors.notes} />
      {save.error ? <AppText variant="small" color={colors.redText}>{save.error.message}</AppText> : null}

      <PickerSheet
        visible={posOpen}
        title="Place of supply"
        placeholder="Search states"
        items={shown}
        loading={states.isLoading}
        onSearch={setFind}
        onClose={() => setPosOpen(false)}
        keyOf={(s) => String(s.id)}
        renderItem={(s) => (
          <PickerRow
            title={s.name}
            onPress={() => {
              setPos(s.id);
              setPosOpen(false);
            }}
          />
        )}
      />
    </Screen>
  );
}
