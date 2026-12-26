import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';

import { ApiError } from '@/api/client';
import { AppText } from '@/components/app-text';
import { Card, Loading, Row } from '@/components/blocks';
import { Button } from '@/components/button';
import { Icon } from '@/components/icon';
import { Screen } from '@/components/screen';
import { TextField } from '@/components/text-field';
import { useBankAction, useBankLines } from '@/hooks/compliance';
import { colors } from '@/theme';
import { money } from '@/utils/format';

/** Book a bank line that is not in the books yet as an expense, and match it. */
export default function BankExpense() {
  const p = useLocalSearchParams<{ line: string; amount: string; about?: string }>();
  const categories = useBankLines('unmatched', '').data?.pages[0]?.categories;
  const save = useBankAction();
  const [category, setCategory] = useState('');
  const [what, setWhat] = useState(p.about ?? '');
  const [who, setWho] = useState('');
  const errors = save.error instanceof ApiError ? save.error.fieldErrors : {};

  return (
    <Screen
      nav="close"
      title="Add as expense"
      subtitle={money(Number(p.amount), { paise: true })}
      footer={
        <Button
          label="Save expense"
          loading={save.isPending}
          disabled={!category || !what.trim()}
          onPress={() => save.mutate({ type: 'expense', line: Number(p.line), category, description: what.trim(), vendor_name: who.trim() || undefined }, { onSuccess: () => router.back() })}
        />
      }
    >
      <TextField label="What was it for" value={what} onChangeText={setWhat} maxLength={200} error={errors.description} />
      <TextField label="Paid to (optional)" value={who} onChangeText={setWho} error={errors.vendor_name} />
      {save.error ? <AppText variant="small" color={colors.redText}>{errors.category ?? save.error.message}</AppText> : null}
      <AppText variant="label" color={colors.textBody}>Category</AppText>
      {!categories ? (
        <Loading />
      ) : (
        <Card style={{ paddingVertical: 2, gap: 0 }}>
          {categories.map((c, i) => (
            <Row
              key={c.value}
              divider={i < categories.length - 1}
              title={c.label}
              accessibilityLabel={`${c.label}${c.value === category ? ', chosen' : ''}`}
              onPress={() => setCategory(c.value)}
              trailing={<Icon name={c.value === category ? 'radio-button-on' : 'radio-button-off'} size={22} color={c.value === category ? colors.teal : colors.textMuted} />}
            />
          ))}
        </Card>
      )}
    </Screen>
  );
}
