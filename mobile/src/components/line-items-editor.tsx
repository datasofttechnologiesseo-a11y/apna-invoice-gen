import { useState } from 'react';
import { Pressable, StyleSheet, TextInput, View } from 'react-native';

import { UNITS } from '@/api/items';
import type { LineItem } from '@/api/types';
import { useProductSearch } from '@/hooks/queries';
import { colors, fonts, radius } from '@/theme';
import { money } from '@/utils/format';

import { AppText } from './app-text';
import { Card } from './blocks';
import { Button } from './button';
import { Icon } from './icon';
import { NumberInput } from './number-input';
import { PickerRow, PickerSheet } from './picker-sheet';

/** GST slabs offered as quick picks (config/gst.php allows these). */
export const GST_SLABS = [0, 5, 12, 18, 28, 40];
/** The rest of the rates the server takes: gold, diamonds, job work and others. */
const OTHER_RATES = [0.1, 0.25, 1, 1.5, 3, 6, 7.5];

const CATEGORY = { nil: 'Nil rated', exempt: 'Exempt', non_gst: 'Non-GST' } as const;
const noTax = (l: LineItem) => !!l.tax_category && l.tax_category !== 'taxable';

/** A saved line as the form edits and sends it back: everything the server needs, nothing lost. */
export const toFormLine = (it: LineItem): LineItem => ({
  product_id: it.product_id,
  description: it.description,
  hsn_sac: it.hsn_sac,
  quantity: Number(it.quantity),
  unit: it.unit,
  rate: Number(it.rate),
  discount: Number(it.discount || 0),
  gst_rate: Number(it.gst_rate),
  ...(it.tax_category ? { tax_category: it.tax_category, cess_rate: Number(it.cess_rate || 0), cess_per_unit: Number(it.cess_per_unit || 0) } : {}),
});

/** Every line has a name and a quantity. A line without them must not be dropped quietly. */
export const linesReady = (items: LineItem[]) => items.length > 0 && items.every((l) => l.description.trim() && l.quantity > 0);

/** To the paisa, half up, as the server rounds. */
const paise = (n: number) => Math.round((n + Number.EPSILON * Math.sign(n) * Math.max(1, Math.abs(n))) * 100) / 100;

/** Taxable value of one line, as the server computes it (qty × rate − discount). */
export const lineTaxable = (l: LineItem) => {
  const gross = paise(l.quantity * l.rate);
  return paise(gross - Math.min(gross, Math.max(0, paise(l.discount || 0))));
};

/**
 * GST and cess on one line, rounded as the server rounds: CGST and SGST each on
 * their own at half the rate, or IGST once for another state.
 */
export const lineTax = (l: LineItem, interstate = false) => {
  if (noTax(l) || !(l.gst_rate > 0)) return 0;
  const taxable = lineTaxable(l);
  const gst = interstate ? paise((taxable * l.gst_rate) / 100) : 2 * paise((taxable * l.gst_rate) / 200);
  return paise(gst + paise((taxable * (l.cess_rate || 0)) / 100 + l.quantity * (l.cess_per_unit || 0)));
};

const round3 = (n: number) => Math.round(n * 1000) / 1000;

/**
 * Item lines for invoices (and later quotations, purchases, cash memos).
 * Pick from saved items or type a custom line; quantity stepper, rate and GST.
 */
export function LineItemsEditor({ items, onChange, error, discounts = true }: { items: LineItem[]; onChange: (items: LineItem[]) => void; error?: string; discounts?: boolean }) {
  const [picking, setPicking] = useState(false);
  const [q, setQ] = useState('');
  const search = useProductSearch(q);
  const [allRates, setAllRates] = useState<number | null>(null);
  const [unitFor, setUnitFor] = useState<number | null>(null);
  const [unitQ, setUnitQ] = useState('');
  const units = UNITS.filter((u) => !unitQ || `${u.code} ${u.label}`.toLowerCase().includes(unitQ.toLowerCase()));
  const rates = (i: number, current: number) =>
    [...new Set([...GST_SLABS, ...(allRates === i ? OTHER_RATES : []), current])].sort((a, b) => a - b);

  const update = (i: number, patch: Partial<LineItem>) => onChange(items.map((l, j) => (j === i ? { ...l, ...patch } : l)));
  const remove = (i: number) => onChange(items.filter((_, j) => j !== i));

  return (
    <View style={{ gap: 10 }}>
      <View style={styles.head}>
        <AppText variant="h3">Items</AppText>
        <Button label="Add item" icon="add" size="sm" onPress={() => setPicking(true)} />
      </View>

      {items.map((l, i) => (
        <Card key={i} style={{ gap: 10 }}>
          <View style={{ flexDirection: 'row', gap: 8, alignItems: 'flex-start' }}>
            <TextInput
              value={l.description}
              onChangeText={(t) => update(i, { description: t })}
              placeholder="Item name"
              style={styles.name}
              accessibilityLabel={`Item ${i + 1} name`}
              maxLength={150}
              multiline
            />
            <AppText variant="money" style={{ paddingTop: 4 }}>{money(lineTaxable(l))}</AppText>
            <Pressable accessibilityRole="button" accessibilityLabel={`Remove item ${i + 1}`} onPress={() => remove(i)} hitSlop={10} style={{ paddingTop: 4 }}>
              <Icon name="trash-outline" size={18} color={colors.redText} />
            </Pressable>
          </View>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
            <View style={styles.stepper} accessibilityRole="adjustable" accessibilityLabel={`Quantity ${l.quantity}`}>
              <Pressable accessibilityLabel="Decrease quantity" onPress={() => update(i, { quantity: l.quantity > 1 ? round3(l.quantity - 1) : l.quantity })} style={styles.stepBtn} hitSlop={6}>
                <Icon name="remove" size={18} color={colors.tealDark} />
              </Pressable>
              <NumberInput value={l.quantity} onChange={(quantity) => update(i, { quantity })} decimals={3} style={styles.qty} accessibilityLabel="Quantity" />
              <Pressable accessibilityLabel="Increase quantity" onPress={() => update(i, { quantity: round3(l.quantity + 1) })} style={styles.stepBtn} hitSlop={4}>
                <Icon name="add" size={18} color={colors.tealDark} />
              </Pressable>
            </View>
            <AppText color={colors.textMuted}>×</AppText>
            <View style={styles.rateBox}>
              <AppText style={{ fontFamily: fonts.bold }} color={colors.textMuted}>₹</AppText>
              <NumberInput value={l.rate} onChange={(rate) => update(i, { rate })} placeholder="Rate" placeholderTextColor="#8A94A6" style={styles.rate} accessibilityLabel="Rate before tax" />
            </View>
          </View>
          <View style={{ flexDirection: 'row', gap: 8 }}>
            <View style={[styles.small, { flex: 1.2 }]}>
              <AppText variant="small" color={colors.textMuted}>HSN/SAC</AppText>
              <TextInput
                value={l.hsn_sac ?? ''}
                onChangeText={(t) => update(i, { hsn_sac: t.replace(/\D/g, '') || null })}
                keyboardType="number-pad"
                maxLength={8}
                placeholder="Code"
                placeholderTextColor="#8A94A6"
                style={styles.smallInput}
                accessibilityLabel={`HSN or SAC code of item ${i + 1}`}
              />
            </View>
            <Pressable accessibilityRole="button" accessibilityLabel={`Unit ${l.unit ?? 'not set'}. Change`} onPress={() => setUnitFor(i)} style={[styles.small, { flex: 0.8 }]}>
              <AppText variant="small" color={colors.textMuted}>Unit</AppText>
              <AppText style={styles.smallInput} numberOfLines={1}>{l.unit || 'Choose'}</AppText>
            </Pressable>
            {discounts ? (
              <View style={[styles.small, { flex: 1 }]}>
                <AppText variant="small" color={colors.textMuted}>Discount ₹</AppText>
                <NumberInput value={l.discount || 0} onChange={(discount) => update(i, { discount })} placeholder="0" placeholderTextColor="#8A94A6" style={styles.smallInput} accessibilityLabel={`Discount in rupees on item ${i + 1}`} />
              </View>
            ) : null}
          </View>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6 }}>
            {rates(i, l.gst_rate).map((g) => {
              const on = l.gst_rate === g;
              return (
                <Pressable key={g} accessibilityRole="button" accessibilityState={{ selected: on }} accessibilityLabel={`GST ${g} percent`} onPress={() => update(i, { gst_rate: g, ...(g > 0 && noTax(l) ? { tax_category: 'taxable' as const } : {}) })} style={[styles.gst, on ? styles.gstOn : null]}>
                  <AppText style={{ fontFamily: on ? fonts.bold : fonts.semibold, fontSize: 12 }} color={on ? colors.amberText : colors.textMuted}>
                    GST {g}%
                  </AppText>
                </Pressable>
              );
            })}
            {allRates !== i ? (
              <Pressable accessibilityRole="button" accessibilityLabel="More GST rates" onPress={() => setAllRates(i)} style={styles.gst}>
                <AppText style={{ fontFamily: fonts.semibold, fontSize: 12 }} color={colors.tealDark}>Other rate</AppText>
              </Pressable>
            ) : null}
          </View>
          {l.tax_category === 'exempt' || l.tax_category === 'non_gst' ? <AppText variant="small" color={colors.textMuted}>{CATEGORY[l.tax_category]} item, no GST charged</AppText> : null}
          {l.cess_rate || l.cess_per_unit ? (
            <AppText variant="small" color={colors.textMuted}>
              Cess {[l.cess_rate ? `${l.cess_rate}%` : '', l.cess_per_unit ? `${money(l.cess_per_unit)} per ${l.unit || 'unit'}` : ''].filter(Boolean).join(' + ')}
            </AppText>
          ) : null}
        </Card>
      ))}

      {!items.length ? (
        <Pressable accessibilityRole="button" onPress={() => setPicking(true)} style={styles.emptyAdd}>
          <Icon name="add-circle-outline" size={22} color={colors.tealDark} />
          <AppText style={{ fontFamily: fonts.semibold }} color={colors.tealDark}>
            Add the first item
          </AppText>
        </Pressable>
      ) : null}
      {error ? <AppText variant="small" color={colors.redText}>{error}</AppText> : null}

      <PickerSheet
        visible={picking}
        title="Add item"
        placeholder="Search your items"
        items={search.data ?? []}
        loading={search.isFetching}
        onSearch={setQ}
        onClose={() => setPicking(false)}
        keyOf={(p) => String(p.id)}
        header={
          <View style={{ paddingHorizontal: 16, paddingBottom: 4 }}>
            <Button
              label={q ? `Add "${q}" as a new line` : 'Add a custom line'}
              kind="soft"
              size="md"
              icon="create-outline"
              onPress={() => {
                onChange([...items, { product_id: null, description: q, hsn_sac: null, quantity: 1, unit: 'NOS', rate: 0, discount: 0, gst_rate: 18 }]);
                setPicking(false);
              }}
            />
          </View>
        }
        renderItem={(p) => (
          <PickerRow
            title={p.name}
            subtitle={`${p.hsn_sac ? `HSN ${p.hsn_sac} · ` : ''}GST ${Number(p.gst_rate)}%${p.stock !== null ? ` · ${p.stock} in stock` : ''}`}
            right={money(Number(p.rate))}
            onPress={() => {
              onChange([...items, { product_id: p.id, description: p.name, hsn_sac: p.hsn_sac, quantity: 1, unit: p.unit, rate: Number(p.rate), discount: 0, gst_rate: Number(p.gst_rate), ...(p.tax_category ? { tax_category: p.tax_category, cess_rate: Number(p.cess_rate || 0), cess_per_unit: Number(p.cess_per_unit || 0) } : {}) }]);
              setPicking(false);
            }}
          />
        )}
        empty={<AppText color={colors.textMuted} align="center">No saved items match. Add it as a custom line above.</AppText>}
      />
      <PickerSheet
        visible={unitFor !== null}
        title="Unit"
        placeholder="Search units"
        items={units}
        onSearch={setUnitQ}
        onClose={() => setUnitFor(null)}
        keyOf={(u) => u.code}
        renderItem={(u) => (
          <PickerRow
            title={u.label}
            subtitle={u.code}
            onPress={() => {
              if (unitFor !== null) update(unitFor, { unit: u.code });
              setUnitFor(null);
            }}
          />
        )}
      />
    </View>
  );
}

const styles = StyleSheet.create({
  head: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 4 },
  name: { flex: 1, fontFamily: fonts.bold, fontSize: 15, color: colors.text, padding: 0 },
  stepper: { flexDirection: 'row', alignItems: 'center', height: 42, borderRadius: 12, backgroundColor: colors.ground },
  stepBtn: { width: 38, height: 42, alignItems: 'center', justifyContent: 'center' },
  qty: { minWidth: 34, textAlign: 'center', fontFamily: fonts.bold, fontSize: 15, color: colors.text, padding: 0 },
  rateBox: { flex: 1, flexDirection: 'row', alignItems: 'center', height: 42, borderRadius: 12, borderWidth: 1.5, borderColor: colors.borderStrong, paddingHorizontal: 10, gap: 4 },
  rate: { flex: 1, fontFamily: fonts.semibold, fontSize: 15, color: colors.text, padding: 0 },
  small: { minHeight: 48, borderRadius: 12, backgroundColor: colors.ground, paddingHorizontal: 10, paddingVertical: 5, gap: 1 },
  smallInput: { fontFamily: fonts.semibold, fontSize: 14, color: colors.text, padding: 0 },
  gst: { height: 38, paddingHorizontal: 10, borderRadius: radius.pill, backgroundColor: colors.ground, justifyContent: 'center' },
  gstOn: { backgroundColor: colors.amberTint },
  emptyAdd: { height: 64, borderRadius: 18, borderWidth: 1.5, borderStyle: 'dashed', borderColor: colors.tealLight, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8 },
});
