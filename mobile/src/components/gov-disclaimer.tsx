import * as WebBrowser from 'expo-web-browser';
import { View } from 'react-native';

import { AppText } from '@/components/app-text';
import { Card, IconTile, Overline, Row } from '@/components/blocks';
import { Icon } from '@/components/icon';
import { GOV_DISCLAIMER, GOV_SOURCES } from '@/config';
import { colors } from '@/theme';

/** "Not a government app" notice plus links to the official GST sources (Play Misleading Claims policy). */
export function GovDisclaimer({ title = 'Official GST sources' }: { title?: string }) {
  return (
    <View style={{ gap: 8 }}>
      <Overline>{title}</Overline>
      <Card style={{ paddingVertical: 2 }}>
        <AppText variant="small" color={colors.textMuted} style={{ paddingVertical: 12 }}>
          {GOV_DISCLAIMER}
        </AppText>
        {GOV_SOURCES.map((s, i) => (
          <Row
            key={s.url}
            divider={i < GOV_SOURCES.length - 1}
            onPress={() => WebBrowser.openBrowserAsync(s.url)}
            leading={<IconTile icon="globe-outline" bg={colors.slateTint} fg={colors.navy} size={34} />}
            title={s.label}
            subtitle={s.sub}
            trailing={<Icon name="open-outline" size={18} color={colors.textMuted} />}
          />
        ))}
      </Card>
    </View>
  );
}
