import { useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Alert } from 'react-native';

import { ApiError } from '@/api/client';
import { EInvoice, einvoiceApi } from '@/api/compliance';
import { AppText } from '@/components/app-text';
import { Card, ErrorState, KeyValue, Loading } from '@/components/blocks';
import { Button } from '@/components/button';
import { Screen } from '@/components/screen';
import { TextField } from '@/components/text-field';
import { useEInvoice, useSaveEInvoice } from '@/hooks/compliance';
import { Points, Steps } from '@/screens/compliance-parts';
import { Note } from '@/screens/purchases/parts';
import { colors } from '@/theme';
import { date } from '@/utils/format';
import { pickFile } from '@/utils/pick-file';
import { downloadAndShare } from '@/utils/share';

/** E-invoice for one invoice: the file for the IRP and the IRN that comes back. */
export default function EInvoiceScreen() {
  const id = Number(useLocalSearchParams<{ id: string }>().id);
  const q = useEInvoice(id);
  return (
    <Screen nav="back" title="E-invoice" subtitle="File for einvoice1.gst.gov.in" onRefresh={() => q.refetch()} refreshing={q.isRefetching}>
      {q.isLoading ? <Loading /> : !q.data ? <ErrorState message={(q.error as Error)?.message ?? 'Not found'} onRetry={() => q.refetch()} /> : <Body id={id} d={q.data} />}
    </Screen>
  );
}

function Body({ id, d }: { id: number; d: EInvoice }) {
  const save = useSaveEInvoice(id);
  const [irn, setIrn] = useState('');
  const [ack, setAck] = useState('');
  const [qr, setQr] = useState('');
  const [busy, setBusy] = useState(false);
  const errors = save.error instanceof ApiError ? save.error.fieldErrors : {};
  const said = (r: { message?: string }) => Alert.alert('Saved', r.message ?? 'The IRN is on the invoice.');

  const file = async () => {
    setBusy(true);
    await downloadAndShare(einvoiceApi.filePath(id), d.file_name, 'application/json');
    setBusy(false);
  };
  const result = async () => {
    const picked = await pickFile();
    if (picked) save.mutate({ type: 'file', file: picked }, { onSuccess: said });
  };
  const remove = () =>
    Alert.alert('Remove this IRN?', 'It comes off the invoice here. Cancel it on the e-invoice portal yourself, within 24 hours of making it.', [
      { text: 'Keep', style: 'cancel' },
      { text: 'Remove', style: 'destructive', onPress: () => save.mutate({ type: 'remove' }, { onError: (e) => Alert.alert('Could not remove', e.message) }) },
    ]);

  if (d.irn)
    return (
      <>
        <Card>
          <AppText variant="h3">This invoice has its IRN</AppText>
          <AppText variant="small" selectable color={colors.textBody}>{d.irn}</AppText>
          {d.irn_ack_number ? <KeyValue label="Ack no." value={d.irn_ack_number} /> : null}
          {d.irn_ack_date ? <KeyValue label="Ack date" value={date(d.irn_ack_date.slice(0, 10))} /> : null}
          <KeyValue label="Signed QR code" value={d.has_signed_qr ? 'Printed on the bill' : 'Not added'} />
        </Card>
        {!d.has_signed_qr ? <Note tone="warn">The printed e-invoice must carry the signed QR code. Upload the result file from the portal to add it.</Note> : null}
        {!d.has_signed_qr && d.writable ? <Button label="Upload result file" icon="cloud-upload-outline" kind="soft" size="md" loading={save.isPending} onPress={result} /> : null}
        {save.error ? <AppText variant="small" color={colors.redText}>{errors.result_file ?? save.error.message}</AppText> : null}
        {d.can_remove ? <Button label="Remove IRN" kind="danger" size="md" disabled={save.isPending} onPress={remove} /> : null}
      </>
    );

  return (
    <>
      {d.locked ? <Note tone="warn">{d.locked}</Note> : null}
      <Points title="Fix these first" points={d.errors} tone="danger" />
      <Points title="Check these" points={d.warnings} tone="warn" />

      <Card>
        <AppText variant="h3" accessibilityRole="header">1. File for the portal</AppText>
        <Steps
          steps={[
            'Save this file on a computer: share it to your email or WhatsApp.',
            'Log in on einvoice1.gst.gov.in, open E-Invoice, then Bulk Upload, and upload it.',
            'Download the result there and bring it back below.',
          ]}
        />
        <Button label="Share e-invoice file" icon="share-outline" kind="accent" size="md" disabled={!d.ready} loading={busy} onPress={file} />
      </Card>

      <Card>
        <AppText variant="h3" accessibilityRole="header">2. IRN from the portal</AppText>
        <Button label="Upload result file" icon="cloud-upload-outline" kind="soft" size="md" disabled={!d.writable} loading={save.isPending && save.variables?.type === 'file'} onPress={result} />
        {errors.result_file ? <AppText variant="small" color={colors.redText}>{errors.result_file}</AppText> : null}
        <AppText variant="small" color={colors.textMuted}>Or enter it yourself:</AppText>
        <TextField label="IRN" value={irn} onChangeText={setIrn} placeholder="64 letters and numbers" autoCapitalize="none" autoCorrect={false} multiline error={errors.irn} />
        <TextField label="Ack no. (optional)" value={ack} onChangeText={setAck} keyboardType="number-pad" error={errors.irn_ack_number} />
        <TextField label="Signed QR text (optional)" value={qr} onChangeText={setQr} autoCapitalize="none" autoCorrect={false} multiline hint="Long text that starts with eyJ. It prints as the QR code." error={errors.irn_signed_qr} />
        {save.error && !Object.keys(errors).length ? <AppText variant="small" color={colors.redText}>{save.error.message}</AppText> : null}
        <Button
          label="Save IRN"
          size="md"
          disabled={!d.writable || !(irn.trim() || qr.trim())}
          loading={save.isPending && save.variables?.type === 'save'}
          onPress={() => save.mutate({ type: 'save', input: { irn: irn.trim() || undefined, irn_ack_number: ack.trim() || undefined, irn_signed_qr: qr.trim() || undefined } }, { onSuccess: said })}
        />
      </Card>
    </>
  );
}
