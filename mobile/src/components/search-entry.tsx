import { Href, router } from 'expo-router';
import { StyleSheet } from 'react-native';

import { colors } from '@/theme';

import { AppText } from './app-text';
import { Icon } from './icon';
import { PressableScale } from './pressable-scale';

/** Looks like a search box and opens the search screen: on Home and More. */
export function SearchEntry() {
  return (
    <PressableScale accessibilityRole="search" accessibilityLabel="Search bills, customers, items or any feature" onPress={() => router.push('/search' as Href)} style={styles.box}>
      <Icon name="search" size={18} color={colors.textMuted} />
      <AppText color={colors.textMuted} numberOfLines={1} style={{ flex: 1 }}>
        Search bills, customers, features
      </AppText>
    </PressableScale>
  );
}

const styles = StyleSheet.create({
  box: { height: 48, borderRadius: 16, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border, flexDirection: 'row', alignItems: 'center', paddingHorizontal: 14, gap: 10 },
});
