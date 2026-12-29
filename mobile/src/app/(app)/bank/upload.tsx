import { router } from 'expo-router';
import { useState } from 'react';
import { Alert } from 'react-native';

import { ApiError } from '@/api/client';
import type { PickedFile } from '@/api/purchases';
import { AppText } from '@/components/app-text';
import { Card, Chips, Row, SectionTitle } from '@/components/blocks';
import { Button } from '@/components/button';
import { Screen } from '@/components/screen';
import { TextField } from '@/components/text-field';
import { useBankAction, useBankLines, useBankUpload } from '@/hooks/compliance';
import { Note } from '@/screens/purchases/parts';
import { colors } from '@/theme';
import { date } from '@/utils/format';
import { pickFile } from '@/utils/pick-file';

/** A statement as the bank gives it. */
export default function BankUpload() {
  const head = useBankLines('unmatched', '').data?.pages[0];
  const known = head?.accounts ?? [];
  const statements = head?.statements ?? [];
  const act = useBankAction();
  const save = useBankUpload();
  const [typed, setTyped] = useState<string | null>(null);
  const [file, setFile] = useState<PickedFile | null>(null);
  const [password, setPassword] = useState('');
  const account = typed ?? known[0] ?? '';
  const errors = save.error instanceof ApiError ? save.error.fieldErrors : {};

  return (
    <Screen
      nav="close"
      title="Upload statement"
      footer={
        <Button
          label="Upload and match"
          loading={save.isPending}
          disabled={!file || !account.trim()}
          onPress={() =>
            file &&
            save.mutate(
              { account: account.trim(), file, password },
              {
                onSuccess: (r) => {
                  Alert.alert('Statement read', r.message);
                  router.back();
                },
              },
            )
          }
        />
      }
    >
      <Note>Download the statement from your bank’s net banking as PDF, Excel or CSV, and upload it as it is.</Note>
      <TextField label="Account name" value={account} onChangeText={setTyped} placeholder="HDFC Current" error={errors.account_name} />
      {known.length ? <Chips value={account} options={known.map((k) => ({ value: k, label: k }))} onChange={setTyped} /> : null}
      <Button
        label={file ? file.name : 'Choose the file'}
        icon="document-attach-outline"
        kind="outline"
        onPress={async () => {
          const f = await pickFile();
          if (!f) return;
          setFile(f);
          setPassword('');
          save.reset();
        }}
      />
      {file && (/\.pdf$/i.test(file.name) || file.type === 'application/pdf') ? (
        <TextField
          label="PDF password, if it has one"
          value={password}
          onChangeText={setPassword}
          secureTextEntry
          autoCapitalize="none"
          autoCorrect={false}
          autoComplete="off"
          hint="The one that opens the file, not your net banking password. It is not saved."
          error={errors.statement_password}
        />
      ) : null}
      {save.error ? <AppText variant="small" color={colors.redText}>{errors.file ?? save.error.message}</AppText> : null}

      {statements.length ? (
        <>
          <SectionTitle title="Uploaded before" />
          <Card style={{ paddingVertical: 2, gap: 0 }}>
            {statements.map((s, i) => (
              <Row
                key={s.id}
                divider={i < statements.length - 1}
                title={s.account_name}
                subtitle={`${date(s.period_from, true)} to ${date(s.period_to, true)} · ${s.lines_count} lines`}
                trailing={
                  <Button
                    label="Remove"
                    kind="danger"
                    size="sm"
                    disabled={act.isPending}
                    accessibilityLabel={`Remove the ${s.account_name} statement`}
                    onPress={() =>
                      Alert.alert('Remove this statement?', 'Its lines are removed. Payments and expenses already recorded stay in your books.', [
                        { text: 'Keep', style: 'cancel' },
                        { text: 'Remove', style: 'destructive', onPress: () => act.mutate({ type: 'remove', statement: s.id }, { onError: (e) => Alert.alert('Could not remove', e.message) }) },
                      ])
                    }
                  />
                }
              />
            ))}
          </Card>
        </>
      ) : null}
    </Screen>
  );
}
