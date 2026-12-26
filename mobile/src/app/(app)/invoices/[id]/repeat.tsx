import { type Href, router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Alert } from 'react-native';

import { ApiError } from '@/api/client';
import type { Frequency } from '@/api/compliance';
import { AppText } from '@/components/app-text';
import { Chips } from '@/components/blocks';
import { Button } from '@/components/button';
import { DateField } from '@/components/date-field';
import { Screen } from '@/components/screen';
import { useSaveRecurring } from '@/hooks/compliance';
import { useInvoice } from '@/hooks/queries';
import { Note } from '@/screens/purchases/parts';
import { colors } from '@/theme';
import { addDays, money, today } from '@/utils/format';

const EVERY: { value: Frequency; label: string }[] = [
  { value: 'weekly', label: 'Every week' },
  { value: 'monthly', label: 'Every month' },
  { value: 'quarterly', label: 'Every 3 months' },
  { value: 'yearly', label: 'Every year' },
];
const MONTHS: Record<Frequency, number> = { weekly: 0, monthly: 1, quarterly: 3, yearly: 12 };

/** One period after today, on the last day of the month when that date does not exist. */
function first(f: Frequency): string {
  if (f === 'weekly') return addDays(today(), 7);
  const [y, m, d] = today().split('-').map(Number);
  const total = y * 12 + (m - 1) + MONTHS[f];
  const year = Math.floor(total / 12);
  const month = (total % 12) + 1;
  const day = Math.min(d, new Date(year, month, 0).getDate());
  return `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
}

/** Make a draft copy of this invoice again and again. */
export default function RepeatInvoice() {
  const id = Number(useLocalSearchParams<{ id: string }>().id);
  const inv = useInvoice(id).data;
  const save = useSaveRecurring(id);
  const [every, setEvery] = useState<Frequency>('monthly');
  const [typed, setNext] = useState<string | null>(null);
  const [ends, setEnds] = useState('');
  const next = typed ?? first(every);
  const errors = save.error instanceof ApiError ? save.error.fieldErrors : {};

  return (
    <Screen
      nav="close"
      title="Repeat this invoice"
      subtitle={inv ? `${inv.display_number} · ${money(inv.grand_total)}` : undefined}
      footer={
        <Button
          label="Save"
          loading={save.isPending}
          onPress={() =>
            save.mutate(
              { frequency: every, next_on: next, ends_on: ends || null },
              {
                onSuccess: (r) => {
                  Alert.alert('Repeat saved', r.message ?? 'Draft copies will be made on the dates you chose.');
                  router.replace('/recurring' as Href);
                },
              },
            )
          }
        />
      }
    >
      <Chips value={every} options={EVERY} onChange={setEvery} />
      <DateField label="First copy on" value={next} onChange={setNext} min={addDays(today(), 1)} error={errors.next_on} />
      <DateField label="Stop after (optional)" optional value={ends} onChange={setEnds} min={next} error={errors.ends_on} />
      <Note>Each copy is made as a draft. Check it and issue it yourself.</Note>
      {save.error ? <AppText variant="small" color={colors.redText}>{save.error.message}</AppText> : null}
    </Screen>
  );
}
