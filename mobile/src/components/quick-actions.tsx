import { type Href, router } from 'expo-router';
import { StyleSheet, View } from 'react-native';

import { useCan } from '@/hooks/role';
import { colors, fonts, shadow } from '@/theme';

import { AppText } from './app-text';
import { IconTile } from './blocks';
import type { IconName } from './icon';
import { PressableScale } from './pressable-scale';

type Quick = { label: string; name: string; icon: IconName; href: string; bg: string; fg: string };

const QUICK: Quick[] = [
  { label: 'Invoice', name: 'New invoice', icon: 'document-text', href: '/invoices/new', bg: colors.teal, fg: colors.onDark },
  { label: 'Speak', name: 'Speak the bill', icon: 'mic', href: '/invoices/speak', bg: colors.tealTint, fg: colors.teal },
  { label: 'Quote', name: 'New quotation', icon: 'chatbox-ellipses', href: '/quotations/new', bg: colors.tealTint, fg: colors.teal },
  { label: 'Payment', name: 'Receive a payment', icon: 'wallet', href: '/invoices?status=outstanding', bg: colors.tealTint, fg: colors.teal },
];
const PURCHASE: Quick = { label: 'Purchase', name: 'New purchase bill', icon: 'cart', href: '/purchases/new', bg: colors.tealTint, fg: colors.teal };

/** What a business does all day, one tap from Home. Billing staff do not see purchases. */
export function QuickActions() {
  const can = useCan();
  const actions = can.purchases ? [...QUICK, PURCHASE] : QUICK;
  return (
    <View style={[styles.row, shadow.soft]}>
      {actions.map((a) => (
        <PressableScale key={a.label} accessibilityRole="button" accessibilityLabel={a.name} onPress={() => router.push((a.href.includes('?') ? `${a.href}&at=${Date.now()}` : a.href) as Href)} style={styles.item}>
          <IconTile icon={a.icon} bg={a.bg} fg={a.fg} size={46} />
          <AppText style={{ fontFamily: fonts.semibold, fontSize: 12 }} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.8}>
            {a.label}
          </AppText>
        </PressableScale>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', backgroundColor: colors.surface, borderRadius: 20, paddingVertical: 12, paddingHorizontal: 4 },
  item: { flex: 1, alignItems: 'center', gap: 6 },
});
