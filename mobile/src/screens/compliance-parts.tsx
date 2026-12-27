/** Shared by the e-way bill and e-invoice screens. */
import { View } from 'react-native';

import { AppText } from '@/components/app-text';
import { Note } from '@/screens/purchases/parts';
import { colors } from '@/theme';

/** The server's own list of what to fix or check. */
export function Points({ title, points, tone }: { title: string; points: string[]; tone: 'warn' | 'danger' }) {
  if (!points.length) return null;
  return <Note tone={tone}>{[title, ...points.map((p) => `• ${p}`)].join('\n')}</Note>;
}

/** Numbered steps on a government site. */
export function Steps({ steps }: { steps: string[] }) {
  return (
    <View style={{ gap: 8 }}>
      {steps.map((s, i) => (
        <View key={s} style={{ flexDirection: 'row', gap: 8 }}>
          <AppText variant="small" color={colors.tealDark} style={{ width: 16 }}>{i + 1}.</AppText>
          <AppText variant="small" color={colors.textBody} style={{ flex: 1, lineHeight: 19 }}>{s}</AppText>
        </View>
      ))}
    </View>
  );
}
