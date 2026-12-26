import { type Href, router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Linking, StyleSheet, View } from 'react-native';

import { ApiError } from '@/api/client';
import type { SpokenAs, SpokenReading } from '@/api/compliance';
import { AppText } from '@/components/app-text';
import { Card, Segmented } from '@/components/blocks';
import { Button } from '@/components/button';
import { Icon } from '@/components/icon';
import { PressableScale } from '@/components/pressable-scale';
import { Screen } from '@/components/screen';
import { TextField } from '@/components/text-field';
import { useReadSpoken } from '@/hooks/compliance';
import { keepSpoken } from '@/screens/invoices/spoken';
import { Note } from '@/screens/purchases/parts';
import { colors, fonts } from '@/theme';
import { money } from '@/utils/format';
import { useListening } from '@/utils/speech';

/** Same limit as App\Services\SpokenBill::MAX_LENGTH. */
const MAX = 400;
const EXAMPLE = 'Sold 3 computers to Dheeraj Raj Singh for 230000 rupees with GST 18%';

/**
 * Speak the bill: one sentence, spoken or typed, opens the invoice form
 * filled in. The phone turns speech into words; the server reads the words.
 * Nothing is saved until the form is saved.
 */
export default function SpeakBill() {
  const { customer } = useLocalSearchParams<{ customer?: string }>();
  const [text, setText] = useState('');
  /** What was in the box before this listening: the new words are added to it. */
  const [base, setBase] = useState('');
  const [reading, setReading] = useState<SpokenReading | null>(null);
  const [as, setAs] = useState<SpokenAs>({});
  const [unclear, setUnclear] = useState('');
  const read = useReadSpoken();

  const understand = (sentence: string, guesses: string[] = [], how: SpokenAs = {}) => {
    setUnclear('');
    setAs(how);
    read.mutate(
      { text: sentence, guesses, as: how },
      {
        onSuccess: (r) => {
          setReading(r.ok ? r : null);
          if (r.ok) setText(r.heard);
          else setUnclear('That did not sound like a bill. Say what was sold, how many and the price.');
        },
      },
    );
  };

  const join = (words: string) => `${base}${words}`.slice(0, MAX);
  const mic = useListening({
    onWords: (words) => setText(join(words)),
    onDone: (words, guesses) => {
      setText(join(words));
      understand(join(words), guesses.map(join));
    },
  });

  const listen = () => {
    if (mic.listening) return mic.stop();
    // After a sentence that was understood, what is said next is added to it ("to Dheeraj Raj Singh").
    setBase(reading && text.trim() ? `${text.trim()} ` : '');
    if (!reading) setText('');
    setReading(null);
    setUnclear('');
    read.reset();
    void mic.start();
  };

  const typed = (t: string) => {
    setText(t);
    setReading(null);
    setUnclear('');
    mic.clearError();
    read.reset();
  };

  const s = reading?.summary;
  const problem = mic.error || unclear || (read.error instanceof ApiError ? read.error.message : '');
  const status = read.isPending ? 'Reading what you said…' : mic.listening ? 'Listening. Tap when you are done.' : reading && !s?.complete ? 'Tap and say what is missing' : 'Tap and speak';

  const open = () => {
    if (!reading) return;
    const key = keepSpoken(reading);
    router.replace(`/invoices/new?spoken=${key}${customer && !reading.customer.name ? `&customer=${customer}` : ''}` as Href);
  };

  return (
    <Screen
      nav="close"
      title="Speak the bill"
      subtitle="Who bought, what and the price"
      footer={
        reading ? (
          <Button label="Make the bill" icon="document-text-outline" disabled={read.isPending || mic.listening} onPress={open} />
        ) : (
          <Button label="Read the sentence" loading={read.isPending} disabled={!text.trim() || mic.listening} onPress={() => understand(text.trim())} />
        )
      }
    >
      {mic.canListen ? (
        <View style={styles.mic}>
          <PressableScale
            accessibilityRole="button"
            accessibilityLabel={mic.listening ? 'Stop listening' : 'Start listening'}
            accessibilityState={{ busy: read.isPending, selected: mic.listening }}
            disabled={read.isPending}
            onPress={listen}
            style={[styles.button, { backgroundColor: mic.listening ? colors.red : colors.teal, borderColor: mic.listening ? colors.redTint : colors.tealSoft, opacity: read.isPending ? 0.6 : 1 }]}
          >
            <Icon name={mic.listening ? 'stop' : 'mic'} size={44} color={colors.onDark} />
          </PressableScale>
          <AppText align="center" accessibilityLiveRegion="polite" style={{ fontFamily: fonts.semibold, fontSize: 15 }}>
            {status}
          </AppText>
        </View>
      ) : (
        <Note>This phone cannot listen inside the app. Type the sentence, or use the microphone on your keyboard.</Note>
      )}

      <TextField
        label={mic.canListen ? 'What was heard' : 'The sentence'}
        value={text}
        onChangeText={typed}
        editable={!mic.listening}
        multiline
        maxLength={MAX}
        placeholder={EXAMPLE}
        hint="English, or Hindi in English letters. You can correct the words here."
        style={{ minHeight: 84, textAlignVertical: 'top' }}
      />

      {problem ? <Note tone="danger">{problem}</Note> : null}
      {mic.blocked ? <Button label="Open phone settings" icon="settings-outline" kind="soft" size="md" onPress={() => Linking.openSettings()} /> : null}

      {reading && s ? (
        <Card>
          <AppText variant="h3" accessibilityRole="header">Understood</AppText>
          <Line label="Customer" value={s.customer ? `${s.customer}${s.customer_is_new ? ', new customer' : ''}` : 'Not heard'} warn={!s.customer} />
          {s.lines.map((l, i) => (
            <Line key={`${i}-${l}`} label={i === 0 ? 'Items' : ''} value={l} />
          ))}
          {s.gst ? <Line label="GST" value={s.gst} /> : null}
          {!s.complete && s.missing.length ? (
            <AppText variant="small" color={colors.amberText}>
              Not heard: {s.missing.join(' and ')}. {mic.canListen ? 'Tap the microphone and say it, or' : 'Add it to the sentence, or'} make the bill and fill it in there.
            </AppText>
          ) : null}
          {reading.amount.can_switch && reading.amount.said !== null ? (
            <View style={{ gap: 6 }}>
              <AppText variant="label" color={colors.textBody}>{money(reading.amount.said)} is the price</AppText>
              <Segmented
                value={reading.amount.is ?? 'total'}
                options={[
                  { value: 'each', label: 'For each' },
                  { value: 'total', label: 'For all' },
                ]}
                onChange={(amount) => understand(reading.heard, [], { ...as, amount })}
              />
            </View>
          ) : null}
          {reading.amount.can_switch_gst ? (
            <View style={{ gap: 6 }}>
              <AppText variant="label" color={colors.textBody}>GST is</AppText>
              <Segmented
                value={reading.gst.included ? 'included' : 'extra'}
                options={[
                  { value: 'extra', label: 'Added on top' },
                  { value: 'included', label: 'In the price' },
                ]}
                onChange={(gst) => understand(reading.heard, [], { ...as, gst })}
              />
            </View>
          ) : null}
        </Card>
      ) : null}
    </Screen>
  );
}

function Line({ label, value, warn }: { label: string; value: string; warn?: boolean }) {
  return (
    <View style={{ flexDirection: 'row', gap: 10 }}>
      <AppText color={colors.textMuted} style={{ width: 76, fontSize: 14 }}>{label}</AppText>
      <AppText color={warn ? colors.amberText : colors.text} style={{ flex: 1, fontFamily: fonts.medium, fontSize: 14 }}>{value}</AppText>
    </View>
  );
}

const styles = StyleSheet.create({
  mic: { alignItems: 'center', gap: 14, paddingVertical: 14 },
  button: { width: 112, height: 112, borderRadius: 56, borderWidth: 8, alignItems: 'center', justifyContent: 'center' },
});
