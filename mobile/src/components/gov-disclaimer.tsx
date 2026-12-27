import * as WebBrowser from 'expo-web-browser';
import { Pressable, View } from 'react-native';

import { AppText } from '@/components/app-text';
import { Card, IconTile, Overline, Row } from '@/components/blocks';
import { Icon } from '@/components/icon';
import { GOV_DISCLAIMER, GOV_DISCLAIMER_SHORT, GOV_SOURCES } from '@/config';
import { colors, fonts, radius } from '@/theme';

/** "Not a government app" notice plus links to the official GST sources (Play Misleading Claims policy). */
export function GovDisclaimer({ title = 'Official GST sources' }: { title?: string }) {
  return (
    <View style={{ gap: 8 }}>
      <Overline>{title}</Overline>
      <Card style={{ paddingVertical: 2 }}>
        <View style={{ flexDirection: 'row', gap: 10, marginVertical: 12, padding: 12, borderRadius: radius.md, backgroundColor: colors.amberTint }}>
          <Icon name="information-circle" size={20} color={colors.amberText} />
          <View style={{ flex: 1, gap: 4 }}>
            <AppText variant="h3" color={colors.amberText}>
              Not a government app
            </AppText>
            <AppText style={{ fontSize: 14, lineHeight: 20 }} color={colors.text}>
              {GOV_DISCLAIMER}
            </AppText>
          </View>
        </View>
        {GOV_SOURCES.map((s, i) => (
          <Row
            key={s.url}
            divider={i < GOV_SOURCES.length - 1}
            onPress={() => WebBrowser.openBrowserAsync(s.url)}
            leading={<IconTile icon="globe-outline" bg={colors.slateTint} fg={colors.navy} size={34} />}
            title={s.label}
            subtitle={s.sub}
            subtitleLines={2}
            trailing={<Icon name="open-outline" size={18} color={colors.textMuted} />}
          />
        ))}
      </Card>
    </View>
  );
}

/** Short notice for the welcome, log in and sign-up screens, with the official GST portal link. */
export function GovNotice() {
  return (
    <View style={{ gap: 4, padding: 12, borderRadius: radius.md, backgroundColor: colors.amberTint }}>
      <AppText style={{ fontSize: 13, lineHeight: 18 }} color={colors.amberText}>
        {GOV_DISCLAIMER_SHORT}
      </AppText>
      <Pressable accessibilityRole="link" onPress={() => WebBrowser.openBrowserAsync(GOV_SOURCES[0].url)} hitSlop={8}>
        <AppText style={{ fontFamily: fonts.bold, fontSize: 13, lineHeight: 18 }} color={colors.tealDark}>
          Official GST source: www.gst.gov.in
        </AppText>
      </Pressable>
    </View>
  );
}
