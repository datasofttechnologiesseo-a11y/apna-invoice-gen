import { useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Alert } from 'react-native';

import { ApiError } from '@/api/client';
import { EwayBill, ewayApi } from '@/api/compliance';
import { AppText } from '@/components/app-text';
import { Card, Chips, ErrorState, KeyValue, Loading } from '@/components/blocks';
import { Button } from '@/components/button';
import { DateField } from '@/components/date-field';
import { Screen } from '@/components/screen';
import { TextField } from '@/components/text-field';
import { useEwayBill, useSaveEwayBill } from '@/hooks/compliance';
import { Points, Steps } from '@/screens/compliance-parts';
import { Note } from '@/screens/purchases/parts';
import { colors } from '@/theme';
import { today } from '@/utils/format';
import { downloadAndShare } from '@/utils/share';
import { useFresh } from '@/hooks/queries';

/** E-way bill for one invoice: transport details, the upload file, and the number that comes back. */
export default function EwayBillScreen() {
  const id = Number(useLocalSearchParams<{ id: string }>().id);
  const q = useFresh(useEwayBill(id));
  return (
    <Screen nav="back" title="E-way bill" subtitle="File for ewaybillgst.gov.in" onRefresh={() => q.refetch()} refreshing={q.isRefetching}>
      {q.isLoading ? <Loading /> : !q.data ? <ErrorState message={(q.error as Error)?.message ?? 'Not found'} onRetry={() => q.refetch()} /> : <Body id={id} d={q.data} />}
    </Screen>
  );
}

function Body({ id, d }: { id: number; d: EwayBill }) {
  const transport = useSaveEwayBill(id);
  const number = useSaveEwayBill(id);
  const [mode, setMode] = useState(d.transport_mode || d.modes[0]);
  const [km, setKm] = useState(d.transport_distance_km ? String(d.transport_distance_km) : '');
  const [vehicle, setVehicle] = useState(d.vehicle_number ?? '');
  const [carrier, setCarrier] = useState(d.transporter_name ?? '');
  const [carrierId, setCarrierId] = useState(d.transporter_id ?? '');
  const [doc, setDoc] = useState(d.transport_doc_number ?? '');
  const [docDate, setDocDate] = useState(d.transport_doc_date ?? '');
  const [no, setNo] = useState(d.eway_bill_number ?? '');
  const [on, setOn] = useState(d.eway_bill_date ?? today());
  const [until, setUntil] = useState(d.eway_bill_valid_until ?? '');
  const [busy, setBusy] = useState(false);
  const te = transport.error instanceof ApiError ? transport.error.fieldErrors : {};
  const ne = number.error instanceof ApiError ? number.error.fieldErrors : {};

  const saveTransport = () =>
    transport.mutate({
      type: 'transport',
      input: {
        transport_mode: mode,
        transport_distance_km: km ? Number(km) : null,
        vehicle_number: vehicle.trim() || null,
        transporter_name: carrier.trim() || null,
        transporter_id: carrierId.trim() || null,
        transport_doc_number: doc.trim() || null,
        transport_doc_date: docDate || null,
      },
    });
  const file = async () => {
    setBusy(true);
    await downloadAndShare(ewayApi.filePath(id), d.file_name, 'application/json');
    setBusy(false);
  };

  return (
    <>
      {d.locked ? <Note tone="warn">{d.locked}</Note> : null}
      {d.eway_bill_number ? <Note>E-way bill {d.eway_bill_number} is recorded on this invoice.</Note> : null}
      <Card>
        <KeyValue label="From" value={d.from.place} />
        <KeyValue label="To" value={d.to.place} />
      </Card>
      <Points title="Fix these first" points={d.errors} tone="danger" />
      <Points title="Check these" points={d.warnings} tone="warn" />

      <Card>
        <AppText variant="h3" accessibilityRole="header">1. Transport</AppText>
        <Chips value={mode} options={d.modes.map((m) => ({ value: m, label: m }))} onChange={setMode} />
        <TextField label="Distance in km" value={km} onChangeText={(t) => setKm(t.replace(/\D/g, ''))} keyboardType="number-pad" maxLength={4} error={te.transport_distance_km} />
        <TextField label="Vehicle number" value={vehicle} onChangeText={setVehicle} placeholder="MH12AB1234" autoCapitalize="characters" autoCorrect={false} error={te.vehicle_number} />
        <TextField label="Transporter name (optional)" value={carrier} onChangeText={setCarrier} error={te.transporter_name} />
        <TextField label="Transporter ID (optional)" value={carrierId} onChangeText={setCarrierId} hint="The transporter's GSTIN or enrolment number" autoCapitalize="characters" autoCorrect={false} error={te.transporter_id} />
        <TextField label="LR, RR or airway bill no. (optional)" value={doc} onChangeText={setDoc} autoCapitalize="characters" autoCorrect={false} error={te.transport_doc_number} />
        <DateField label="Date of that document" optional value={docDate} onChange={setDocDate} error={te.transport_doc_date} />
        <Points title="Still needed" points={d.transport_errors} tone="warn" />
        {transport.error ? <AppText variant="small" color={colors.redText}>{transport.error.message}</AppText> : null}
        {transport.isSuccess ? <AppText variant="small" color={colors.greenText}>Transport details saved.</AppText> : null}
        <Button label="Save transport" size="md" disabled={!d.writable || !!d.locked} loading={transport.isPending} onPress={saveTransport} />
      </Card>

      <Card>
        <AppText variant="h3" accessibilityRole="header">2. File for the portal</AppText>
        <Steps
          steps={[
            'Save this file on a computer: share it to your email or WhatsApp.',
            'Log in on ewaybillgst.gov.in, open E-Waybill, then Generate Bulk, and upload it.',
            'Copy the e-way bill number it gives into the box below.',
          ]}
        />
        <Button label="Share e-way bill file" icon="share-outline" kind="accent" size="md" disabled={!d.ready} loading={busy} onPress={file} />
        {!d.ready ? <AppText variant="small" color={colors.textMuted}>The file is ready once the points above are filled and saved.</AppText> : null}
      </Card>

      <Card>
        <AppText variant="h3" accessibilityRole="header">3. E-way bill number</AppText>
        <TextField label="E-way bill number, 14 or 12 digits" value={no} onChangeText={setNo} keyboardType="number-pad" maxLength={20} error={ne.eway_bill_number} />
        <DateField label="Made on" value={on} onChange={setOn} max={today()} error={ne.eway_bill_date} />
        <DateField label="Valid until" optional value={until} onChange={setUntil} min={on || undefined} error={ne.eway_bill_valid_until} />
        {number.error ? <AppText variant="small" color={colors.redText}>{number.error.message}</AppText> : null}
        <Button
          label="Save number"
          size="md"
          disabled={!d.writable || !no.trim()}
          loading={number.isPending}
          onPress={() =>
            number.mutate(
              { type: 'number', input: { eway_bill_number: no.trim(), eway_bill_date: on || null, eway_bill_valid_until: until || null } },
              { onSuccess: (r) => Alert.alert('Saved', r.message ?? 'The e-way bill number is on the invoice.') },
            )
          }
        />
      </Card>
    </>
  );
}
