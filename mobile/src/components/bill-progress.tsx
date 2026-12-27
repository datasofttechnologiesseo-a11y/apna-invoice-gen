import { StyleSheet, View } from 'react-native';

import type { Invoice } from '@/api/types';
import { colors, fonts } from '@/theme';
import { date, daysFromToday, money } from '@/utils/format';

import { AppText } from './app-text';
import { Icon } from './icon';

type State = 'done' | 'now' | 'late' | 'next';

const DOT: Record<State, { bg: string; fg: string; ring?: string }> = {
  done: { bg: colors.green, fg: colors.onDark },
  now: { bg: colors.surface, fg: colors.teal, ring: colors.teal },
  late: { bg: colors.red, fg: colors.onDark },
  next: { bg: colors.slateTint, fg: colors.textMuted },
};

/** Where a bill has reached: issued, due, paid. The website's invoice page shows the same line. */
export function BillProgress({ inv }: { inv: Invoice }) {
  const draft = inv.status === 'draft';
  const settled = !draft && inv.effective_balance <= 0;
  const due = inv.due_date ?? inv.invoice_date;
  const days = daysFromToday(due);
  const late = !draft && !settled && days !== null && days < 0;
  const last = inv.payments.reduce<string | null>((a, p) => (!a || p.received_at > a ? p.received_at : a), null);
  const received = inv.grand_total - inv.effective_balance;
  const steps: { label: string; note: string; state: State }[] = [
    { label: draft ? 'Draft' : 'Issued', note: draft ? 'Not issued yet' : date(inv.invoice_date, true), state: draft ? 'now' : 'done' },
    { label: 'Due', note: late ? `${-days!} day${days === -1 ? '' : 's'} late` : date(due, true), state: draft ? 'next' : settled ? 'done' : late ? 'late' : 'now' },
    { label: settled && !last ? 'Credited' : 'Paid', note: settled ? (last ? date(last, true) : 'In full') : !draft && received > 0 ? `${money(received, { paise: false })} so far` : 'Not yet', state: settled ? 'done' : 'next' },
  ];
  return (
    <View style={styles.row} accessible accessibilityLabel={steps.map((s) => `${s.label}: ${s.note}`).join('. ')}>
      {steps.map((s, i) => {
        const d = DOT[s.state];
        return (
          <View key={s.label} style={styles.step}>
            {i > 0 ? <View style={[styles.line, { backgroundColor: s.state === 'done' || s.state === 'late' ? colors.green : colors.border }]} /> : null}
            <View style={[styles.dot, { backgroundColor: d.bg }, d.ring ? { borderWidth: 2, borderColor: d.ring } : null]}>
              {s.state === 'done' ? (
                <Icon name="checkmark" size={15} color={d.fg} />
              ) : (
                <AppText style={{ fontFamily: fonts.bold, fontSize: 12 }} color={d.fg}>
                  {s.state === 'late' ? '!' : i + 1}
                </AppText>
              )}
            </View>
            <AppText style={{ fontFamily: fonts.semibold, fontSize: 13 }} color={s.state === 'late' ? colors.redText : s.state === 'next' ? colors.textMuted : colors.text}>
              {s.label}
            </AppText>
            <AppText variant="small" numberOfLines={1} color={s.state === 'late' ? colors.redText : colors.textMuted}>
              {s.note}
            </AppText>
          </View>
        );
      })}
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', backgroundColor: colors.surface, borderRadius: 20, paddingVertical: 14, paddingHorizontal: 6 },
  step: { flex: 1, alignItems: 'center', gap: 2 },
  line: { position: 'absolute', top: 12, left: '-50%', right: '50%', marginHorizontal: 15, height: 2 },
  dot: { width: 26, height: 26, borderRadius: 13, alignItems: 'center', justifyContent: 'center', marginBottom: 4 },
});
