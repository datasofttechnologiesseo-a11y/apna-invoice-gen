import { type Href, router, useLocalSearchParams } from 'expo-router';
import { useMemo, useState } from 'react';
import { Alert, Pressable, View } from 'react-native';

import { useAuth } from '@/auth/auth-context';

import { ApiError } from '@/api/client';
import type { Customer, Invoice, LineItem } from '@/api/types';
import { AppText } from '@/components/app-text';
import { Card, Chips, ErrorState, KeyValue, Loading } from '@/components/blocks';
import { Button } from '@/components/button';
import { DateField } from '@/components/date-field';
import { Icon } from '@/components/icon';
import { LineItemsEditor, linesReady, lineTax, lineTaxable, toFormLine } from '@/components/line-items-editor';
import { PartyPicker } from '@/components/party-picker';
import { Screen } from '@/components/screen';
import { TextField } from '@/components/text-field';
import { useFreshInvoice, useLedger, useSaveInvoice } from '@/hooks/queries';
import { useDiscardGuard } from '@/hooks/use-discard-guard';
import { useOutbox } from '@/offline/outbox';
import { spokenBill, SpokenDraft } from '@/screens/invoices/spoken';
import { colors, fonts } from '@/theme';
import { addDays, date, daysBetween, money, today } from '@/utils/format';

/** "usual": the customer's payment terms, else the business's; the server knows them. */
const DUE = [
  { value: 'usual', label: 'Usual terms' },
  { value: '0', label: 'On receipt' },
  { value: '7', label: '7 days' },
  { value: '15', label: '15 days' },
  { value: '30', label: '30 days' },
];

/** New invoice, or edit a draft (?id=). GST split and numbering come from the server. */
export default function InvoiceForm() {
  const { id, customer, waiting, spoken } = useLocalSearchParams<{ id?: string; customer?: string; waiting?: string; spoken?: string }>();
  const editing = id ? Number(id) : undefined;
  const existing = useFreshInvoice(editing ?? 0);
  // Opened from a customer's page: that customer is filled in.
  const forCustomer = useLedger(editing ? 0 : Number(customer) || 0);
  if (editing && !existing.isFetchedAfterMount) return <Screen nav="close" title="Edit draft"><Loading /></Screen>;
  if (editing && !existing.data) {
    return <Screen nav="close" title="Edit draft"><ErrorState message={(existing.error as Error)?.message ?? 'Not found'} onRetry={() => existing.refetch()} /></Screen>;
  }
  if (forCustomer.isLoading) return <Screen nav="close" title="New invoice"><Loading /></Screen>;
  return <InvoiceFormBody key={editing ?? 'new'} editing={editing} initial={existing.data} startWith={forCustomer.data?.customer} waiting={waiting} said={editing ? undefined : spokenBill(spoken)} />;
}

/** What the form held, kept with an entry made without internet. */
type Held = { customer: Customer; items: LineItem[]; invoiceDate: string; due: string; extra: Record<'terms' | 'notes' | 'transporter_name' | 'vehicle_number' | 'eway_bill_number', string> };

function InvoiceFormBody({ editing, initial, startWith, waiting, said }: { editing?: number; initial?: Invoice; startWith?: Customer; waiting?: string; said?: SpokenDraft }) {
  const { entries } = useOutbox();
  const [held] = useState(() => entries.find((e) => e.id === waiting)?.form as Held | undefined);
  const { company } = useAuth();
  const save = useSaveInvoice();
  const [customer, setCustomer] = useState<Customer | null>(held?.customer ?? initial?.customer ?? said?.customer ?? startWith ?? null);
  const [items, setItems] = useState<LineItem[]>(() =>
    held?.items ?? said?.items ?? (initial?.items ?? []).map(toFormLine),
  );
  const [invoiceDate, setInvoiceDate] = useState(held?.invoiceDate ?? initial?.invoice_date ?? today());
  // An opened draft keeps its own due date until another is picked.
  const [due, setDue] = useState(() => held?.due ?? (!initial ? 'usual' : initial.due_date ? String(daysBetween(initial.invoice_date, initial.due_date)) : 'none'));
  const dueOptions = useMemo(() => {
    const own = initial?.due_date ? String(daysBetween(initial.invoice_date, initial.due_date)) : null;
    return [
      ...(initial ? DUE.slice(1) : DUE),
      ...(own && !DUE.some((d) => d.value === own) ? [{ value: own, label: `${own} days` }] : []),
      { value: 'none', label: 'No due date' },
    ];
  }, [initial]);
  const [more, setMore] = useState(false);
  const [extra, setExtra] = useState(held?.extra ?? {
    terms: initial?.terms ?? '',
    notes: initial?.notes ?? '',
    transporter_name: initial?.transporter_name ?? '',
    vehicle_number: initial?.vehicle_number ?? '',
    eway_bill_number: initial?.eway_bill_number ?? '',
  });
  const now = JSON.stringify([customer?.id, items, invoiceDate, due, extra]);
  // A spoken bill is work already done: leaving it asks first.
  const [opened, setOpened] = useState(said ? '' : now);
  const leave = useDiscardGuard(now !== opened && !save.isSuccess);
  // Tax is not charged by a composition dealer, under reverse charge, or under LUT.
  const untaxed = !!company?.composition_dealer || !!initial?.reverse_charge || !!initial?.supply_type?.endsWith('_lut');

  const interstate = !!company?.state_id && !!customer?.state_id && company.state_id !== customer.state_id;
  const preview = useMemo(() => {
    const taxable = items.reduce((s, l) => s + lineTaxable(l), 0);
    const tax = untaxed ? 0 : items.reduce((s, l) => s + lineTax(l, interstate), 0);
    return { taxable, tax, total: Math.round(Number((taxable + tax).toFixed(2))) };
  }, [items, untaxed, interstate]);

  const errors = save.error instanceof ApiError ? save.error.fieldErrors : {};
  const itemsError = errors.items ?? Object.entries(errors).find(([k]) => k.startsWith('items.'))?.[1];
  const set = (k: keyof typeof extra) => (v: string) => setExtra((s) => ({ ...s, [k]: v }));

  const submit = (issue: boolean) => {
    if (!customer) return;
    // The server refuses these. Asked here, or without internet it is only
    // found out when the invoice is sent, long after the customer has left.
    const noCode = (company?.gstin || customer.gstin) && items.some((l) => !l.hsn_sac);
    if (noCode) {
      Alert.alert('HSN or SAC code missing', 'A GST invoice needs the code on every item. Add it now, or it cannot be saved.', [{ text: 'Add the code' }]);
      return;
    }
    save.mutate(
      {
        id: editing,
        issue,
        keep: { party: customer.name, amount: preview.total, replaces: waiting, form: { customer, items, invoiceDate, due, extra } satisfies Held },
        input: {
          customer_id: customer.id,
          invoice_date: invoiceDate,
          ...(due === 'usual' ? {} : { due_date: due === 'none' ? null : addDays(invoiceDate, Number(due)) }),
          items,
          terms: extra.terms || null,
          notes: extra.notes || null,
          transporter_name: extra.transporter_name || null,
          vehicle_number: extra.vehicle_number || null,
          eway_bill_number: extra.eway_bill_number || null,
        },
      },
      {
        // Refused after the draft was saved: nothing is lost by leaving now.
        onError: (e) => {
          if ((e as Error).message.startsWith('Saved as a draft')) setOpened(now);
        },
        onSuccess: (inv) => {
          leave();
          router.replace(issue ? `/invoices/${inv.id}/issued` : `/invoices/${inv.id}`);
        },
      },
    );
  };

  const ready = !!customer && linesReady(items);

  return (
    <Screen
      nav="close"
      title={editing ? 'Edit draft' : 'New invoice'}
      subtitle="Number given on issue"
      footer={
        <>
          <KeyValue label="Taxable value" value={money(preview.taxable, { paise: true })} />
          <KeyValue label="GST (split shown after saving)" value={money(preview.tax, { paise: true })} />
          <View style={{ height: 1, backgroundColor: colors.divider }} />
          <KeyValue label="Total" value={money(preview.total)} strong />
          <View style={{ flexDirection: 'row', gap: 10 }}>
            <Button label="Save draft" kind="soft" style={{ flex: 1 }} disabled={!ready || save.isPending} onPress={() => submit(false)} />
            <Button label="Save & issue" icon="send" style={{ flex: 2 }} loading={save.isPending} disabled={!ready} onPress={() => submit(true)} />
          </View>
        </>
      }
    >
      {said ? (
        <Card style={{ backgroundColor: colors.tealTint }}>
          <AppText variant="small" color={colors.textBody}>
            Filled from what you said: “{said.heard}” Check it before you save.
          </AppText>
          {said.notes.map((n) => (
            <AppText key={n} variant="small" color={colors.amberText}>{n}</AppText>
          ))}
        </Card>
      ) : !editing && !held && !items.length ? (
        <Button label="Speak the bill" icon="mic-outline" kind="soft" size="md" onPress={() => router.replace(`/invoices/speak${startWith ? `?customer=${startWith.id}` : ''}` as Href)} />
      ) : null}

      <PartyPicker value={customer} onChange={setCustomer} error={errors.customer_id} heard={said?.party} />

      <DateField label="Invoice date" value={invoiceDate} onChange={setInvoiceDate} error={errors.invoice_date} />

      <AppText variant="label" color={colors.textBody} style={{ marginTop: 4 }}>
        Payment due{due === 'usual' || due === 'none' ? '' : ` ${date(addDays(invoiceDate, Number(due)))}`}
      </AppText>
      <Chips value={due} options={dueOptions} onChange={setDue} />
      {errors.due_date ? <AppText variant="small" color={colors.redText}>{errors.due_date}</AppText> : null}

      <LineItemsEditor items={items} onChange={setItems} error={itemsError ?? (items.length && !linesReady(items) ? 'Every item needs a name and a quantity.' : undefined)} />

      <Pressable accessibilityRole="button" accessibilityState={{ expanded: more }} onPress={() => setMore((m) => !m)} style={{ height: 52, borderRadius: 16, borderWidth: 1.5, borderStyle: 'dashed', borderColor: colors.tealLight, flexDirection: 'row', alignItems: 'center', paddingHorizontal: 16, gap: 8 }}>
        <AppText style={{ flex: 1, fontFamily: fonts.semibold, fontSize: 14 }} color={colors.tealDark}>
          More details: terms, notes, transport, e-way bill
        </AppText>
        <Icon name={more ? 'chevron-up' : 'chevron-down'} color={colors.tealDark} size={18} />
      </Pressable>
      {more ? (
        <Card>
          <TextField label="Terms & conditions" value={extra.terms} onChangeText={set('terms')} multiline placeholder="Payment within 15 days." error={errors.terms} />
          <TextField label="Notes (printed below the terms)" value={extra.notes} onChangeText={set('notes')} multiline error={errors.notes} />
          <TextField label="Transporter name" value={extra.transporter_name} onChangeText={set('transporter_name')} error={errors.transporter_name} />
          <TextField label="Vehicle number" value={extra.vehicle_number} onChangeText={set('vehicle_number')} autoCapitalize="characters" error={errors.vehicle_number} />
          <TextField label="E-way bill number" value={extra.eway_bill_number} onChangeText={set('eway_bill_number')} keyboardType="number-pad" error={errors.eway_bill_number} />
          <AppText variant="small" color={colors.textMuted}>
            Ship-to address, reverse charge, export/SEZ and PDF style are set on the website. A draft keeps them when you save it here.
          </AppText>
        </Card>
      ) : null}

      {save.error ? (
        <AppText variant="small" color={colors.redText}>{(save.error as Error).message}</AppText>
      ) : null}
    </Screen>
  );
}
