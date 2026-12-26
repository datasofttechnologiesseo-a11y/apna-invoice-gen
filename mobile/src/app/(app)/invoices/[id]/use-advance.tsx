import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';

import { ApiError } from '@/api/client';
import { AppText } from '@/components/app-text';
import { Card, EmptyState, ErrorState, Loading, Row } from '@/components/blocks';
import { Button } from '@/components/button';
import { Icon } from '@/components/icon';
import { Screen } from '@/components/screen';
import { TextField } from '@/components/text-field';
import { useOpenAdvances, useSetAgainst } from '@/hooks/compliance';
import { useInvoice } from '@/hooks/queries';
import { amountText } from '@/screens/payments/methods';
import { colors } from '@/theme';
import { date, money } from '@/utils/format';

/** Set an advance the customer already paid against this invoice. */
export default function UseAdvance() {
  const id = Number(useLocalSearchParams<{ id: string }>().id);
  const inv = useInvoice(id).data;
  const q = useOpenAdvances(id, true);
  const save = useSetAgainst(id);
  const [chosen, setChosen] = useState<number | null>(null);
  const [typed, setTyped] = useState<string | null>(null);
  const rows = q.data ?? [];
  const a = rows.find((r) => r.id === chosen) ?? rows[0];
  const most = a && inv ? Math.min(a.remaining, inv.effective_balance) : 0;
  const amount = typed ?? (most ? String(most) : '');
  const errors = save.error instanceof ApiError ? save.error.fieldErrors : {};

  return (
    <Screen
      nav="close"
      title="Use an advance"
      subtitle={inv ? `${inv.display_number} · ${money(inv.effective_balance)} due` : undefined}
      footer={a ? <Button label={`Set ${money(Number(amount) || 0)} against the invoice`} loading={save.isPending} disabled={!(Number(amount) > 0)} onPress={() => save.mutate({ advance: a.id, amount: Number(amount) }, { onSuccess: () => router.back() })} /> : undefined}
    >
      {q.isLoading ? (
        <Loading />
      ) : q.error ? (
        <ErrorState message={(q.error as Error).message} onRetry={() => q.refetch()} />
      ) : !a ? (
        <EmptyState icon="cash-outline" title="No open advance" body="This customer has no advance left to use." />
      ) : (
        <>
          <Card style={{ paddingVertical: 2, gap: 0 }}>
            {rows.map((r, i) => (
              <Row
                key={r.id}
                divider={i < rows.length - 1}
                title={`${r.voucher_number} · ${money(r.remaining)} left`}
                subtitle={`${r.kind_label} · received ${date(r.received_on)}`}
                accessibilityLabel={`${r.voucher_number}, ${money(r.remaining)} left${r.id === a.id ? ', chosen' : ''}`}
                onPress={() => {
                  setChosen(r.id);
                  setTyped(null);
                }}
                trailing={<Icon name={r.id === a.id ? 'radio-button-on' : 'radio-button-off'} size={22} color={r.id === a.id ? colors.teal : colors.textMuted} />}
              />
            ))}
          </Card>
          <TextField label="Amount to use" value={amount} onChangeText={(t) => setTyped(amountText(t))} keyboardType="decimal-pad" error={errors.amount ?? errors.customer_advance_id} />
          {save.error && !Object.keys(errors).length ? <AppText variant="small" color={colors.redText}>{save.error.message}</AppText> : null}
        </>
      )}
    </Screen>
  );
}
