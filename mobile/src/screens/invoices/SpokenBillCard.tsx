import React, { useState } from 'react';
import {
  ActivityIndicator,
  Modal,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { createCustomer, getStates, readSpokenBill } from '../../api/endpoints';
import { apiErrorMessage } from '../../api/client';
import { Button, Card } from '../../components/ui';
import { colors, formatINR } from '../../theme';
import type { SpokenBillDraft, SpokenBillOptions } from '../../api/types';

/**
 * "Speak the bill" on the phone.
 *
 * The user taps the microphone key on the phone's own keyboard and says one
 * sentence ("Sold 3 computers to Dheeraj Raj Singh for 230000 rupees with GST
 * 18%"), or types it. The server reads it into customer, items, price and
 * GST, and the invoice screen below is filled in for checking. Nothing is
 * saved until the user saves the invoice.
 */
export default function SpokenBillCard({
  onDraft,
  onCustomer,
}: {
  /** The sentence was read: fill the invoice with it. */
  onDraft: (draft: SpokenBillDraft) => void;
  /** A customer was chosen or added from this card. */
  onCustomer: (id: number) => void;
}) {
  const qc = useQueryClient();
  const [text, setText] = useState('');
  const [draft, setDraft] = useState<SpokenBillDraft | null>(null);
  const [options, setOptions] = useState<SpokenBillOptions>({});
  const [error, setError] = useState('');
  const [customerDone, setCustomerDone] = useState(false);
  const [newName, setNewName] = useState('');
  const [stateId, setStateId] = useState<number | null>(null);
  const [stateModal, setStateModal] = useState(false);

  const isNewCustomer = !!draft && draft.customer.is_new && !customerDone;
  const statesQ = useQuery({ queryKey: ['states'], queryFn: getStates, enabled: isNewCustomer });
  const stateName = statesQ.data?.find((s) => s.id === stateId)?.name;

  const readMut = useMutation({
    mutationFn: (opts: SpokenBillOptions) => readSpokenBill(text.trim(), opts),
    onSuccess: (d, opts) => {
      if (!d.ok) {
        setDraft(null);
        setError('That did not sound like a bill. Say what was sold, how many and the price.');
        return;
      }
      setError('');
      setOptions(opts);
      setDraft(d);
      setCustomerDone(false);
      setNewName(d.customer.name ?? '');
      setStateId(d.customer.state_id);
      onDraft(d);
    },
    onError: (e) => setError(apiErrorMessage(e)),
  });

  const addMut = useMutation({
    mutationFn: () => createCustomer({ name: newName.trim(), state_id: stateId, country: 'India' }),
    onSuccess: (c) => {
      qc.invalidateQueries({ queryKey: ['customers'] });
      setCustomerDone(true);
      setError('');
      onCustomer(c.id);
    },
    onError: (e) => setError(apiErrorMessage(e)),
  });

  function read(opts: SpokenBillOptions = {}) {
    if (!text.trim()) {
      setError('Speak or type the sentence first.');
      return;
    }
    readMut.mutate(opts);
  }

  const priced = draft?.lines.find((l) => l.amount_said !== null && Number(l.quantity) !== 1);

  return (
    <Card style={{ marginBottom: 16 }}>
      <Text style={styles.title}>Speak the bill</Text>
      <Text style={styles.hint}>
        Tap the microphone on your keyboard and say who bought, what, how many and the price. You can also type it.
      </Text>
      <TextInput
        value={text}
        onChangeText={(v) => {
          setText(v);
          if (error) setError('');
        }}
        multiline
        maxLength={400}
        placeholder="Sold 3 computers to Dheeraj Raj Singh for 230000 rupees with GST 18%"
        placeholderTextColor={colors.muted}
        style={styles.input}
        accessibilityLabel="The sentence for the bill"
      />
      {error ? <Text style={styles.error}>{error}</Text> : null}
      <Button
        title={draft ? 'Fill the bill again' : 'Fill the bill'}
        onPress={() => read()}
        loading={readMut.isPending}
        disabled={!text.trim()}
        style={{ marginTop: 12 }}
      />

      {draft ? (
        <View style={styles.result}>
          <Text style={styles.resultTitle}>Bill filled below. Check it, then save.</Text>

          {isNewCustomer ? (
            <View style={styles.box}>
              <Text style={styles.boxTitle}>{draft.customer.name} is not in your customers yet.</Text>
              <TextInput
                value={newName}
                onChangeText={setNewName}
                style={[styles.input, { minHeight: 0, marginTop: 10 }]}
                accessibilityLabel="Customer name"
              />
              <Pressable style={styles.statePick} onPress={() => setStateModal(true)}>
                <Text style={styles.statePickText}>State: {stateName ?? (statesQ.isLoading ? 'Loading' : 'Select a state')}</Text>
                <Text style={styles.link}>Change</Text>
              </Pressable>
              <Button
                title="Add customer"
                onPress={() => addMut.mutate()}
                loading={addMut.isPending}
                disabled={!newName.trim() || !stateId}
                style={{ marginTop: 10 }}
              />
              {draft.customer.suggestions.map((s) => (
                <Pressable
                  key={s.id}
                  style={styles.linkRow}
                  onPress={() => {
                    setCustomerDone(true);
                    onCustomer(s.id);
                  }}
                >
                  <Text style={styles.link}>Use {s.name}</Text>
                </Pressable>
              ))}
            </View>
          ) : null}

          {draft.amount.can_switch && priced ? (
            <View style={styles.switchRow}>
              <Text style={styles.switchText}>
                {formatINR(priced.amount_said ?? 0)} is taken as the price of{' '}
                {priced.amount_is === 'each' ? 'each' : `all ${Number(priced.quantity)}`}.
              </Text>
              <Pressable
                style={styles.linkRow}
                onPress={() => read({ ...options, amount: priced.amount_is === 'each' ? 'total' : 'each' })}
              >
                <Text style={styles.link}>
                  {priced.amount_is === 'each' ? `It is the price of all ${Number(priced.quantity)}` : 'It is the price of each'}
                </Text>
              </Pressable>
            </View>
          ) : null}

          {draft.amount.can_switch_gst ? (
            <View style={styles.switchRow}>
              <Text style={styles.switchText}>
                {draft.gst.included ? 'The price is taken as including GST.' : 'GST is added on top of the price.'}
              </Text>
              <Pressable
                style={styles.linkRow}
                onPress={() => read({ ...options, gst: draft.gst.included ? 'extra' : 'included' })}
              >
                <Text style={styles.link}>
                  {draft.gst.included ? 'Add GST on top' : 'The price already includes GST'}
                </Text>
              </Pressable>
            </View>
          ) : null}

          {draft.notes.map((n) => (
            <Text key={n} style={styles.note}>
              {'•'} {n}
            </Text>
          ))}
        </View>
      ) : null}

      <Modal visible={stateModal} animationType="slide" transparent onRequestClose={() => setStateModal(false)}>
        <View style={styles.modalBackdrop}>
          <View style={styles.modalSheet}>
            <View style={styles.modalHeader}>
              <Text style={styles.modalTitle}>Customer's state</Text>
              <Text style={styles.link} onPress={() => setStateModal(false)}>
                Close
              </Text>
            </View>
            {statesQ.isLoading ? (
              <ActivityIndicator color={colors.primary} style={{ marginVertical: 24 }} />
            ) : (
              <ScrollView style={{ maxHeight: 400 }}>
                {(statesQ.data ?? []).map((s) => (
                  <Pressable
                    key={s.id}
                    style={styles.modalItem}
                    onPress={() => {
                      setStateId(s.id);
                      setStateModal(false);
                    }}
                  >
                    <Text style={styles.modalItemLabel}>{s.name}</Text>
                  </Pressable>
                ))}
              </ScrollView>
            )}
          </View>
        </View>
      </Modal>
    </Card>
  );
}

const styles = StyleSheet.create({
  title: { fontSize: 16, fontWeight: '700', color: colors.text },
  hint: { fontSize: 13, color: colors.muted, marginTop: 4, marginBottom: 10, lineHeight: 18 },
  input: {
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 10,
    paddingHorizontal: 14,
    paddingVertical: 12,
    fontSize: 16,
    color: colors.text,
    backgroundColor: colors.card,
    minHeight: 84,
    textAlignVertical: 'top',
  },
  error: { color: colors.danger, fontSize: 13, marginTop: 8 },
  result: { marginTop: 14, paddingTop: 14, borderTopWidth: 1, borderTopColor: colors.border },
  resultTitle: { fontSize: 14, fontWeight: '700', color: colors.text },
  box: {
    marginTop: 12,
    padding: 12,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 10,
    backgroundColor: colors.bg,
  },
  boxTitle: { fontSize: 14, fontWeight: '600', color: colors.text },
  statePick: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    minHeight: 44,
    marginTop: 6,
  },
  statePickText: { fontSize: 14, color: colors.text, flexShrink: 1 },
  switchRow: { marginTop: 12 },
  switchText: { fontSize: 14, color: colors.text, lineHeight: 20 },
  linkRow: { minHeight: 44, justifyContent: 'center' },
  link: { fontSize: 14, color: colors.primary, fontWeight: '600' },
  note: { fontSize: 13, color: colors.muted, marginTop: 8, lineHeight: 18 },
  modalBackdrop: { flex: 1, backgroundColor: '#00000066', justifyContent: 'flex-end' },
  modalSheet: {
    backgroundColor: colors.card,
    borderTopLeftRadius: 20,
    borderTopRightRadius: 20,
    padding: 20,
    paddingBottom: 36,
  },
  modalHeader: { flexDirection: 'row', justifyContent: 'space-between', marginBottom: 16 },
  modalTitle: { fontSize: 18, fontWeight: '700', color: colors.text },
  modalItem: { paddingVertical: 14, borderBottomWidth: 1, borderBottomColor: colors.border },
  modalItemLabel: { fontSize: 16, color: colors.text, fontWeight: '500' },
});
