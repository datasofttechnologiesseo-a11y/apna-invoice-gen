import { BottomSheet, RNHostView } from '@expo/ui';
import * as Haptics from 'expo-haptics';
import { Href, router } from 'expo-router';
import { useState } from 'react';
import { StyleSheet, View } from 'react-native';
import Animated, { useAnimatedStyle, withSpring } from 'react-native-reanimated';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { useCan } from '@/hooks/role';
import { colors, fonts, shadow } from '@/theme';

import { AppText } from './app-text';
import { Icon, IconName } from './icon';
import { PressableScale } from './pressable-scale';

type Action = { label: string; hint: string; icon: IconName; href: Href; bg: string; fg: string; area?: 'purchases' | 'expenses' | 'cash_memos' | 'vendors' };

/** Everything the + button can create. `area`: shown only to a role that may save it. */
export const CREATE_ACTIONS: Action[] = [
  { label: 'Invoice', hint: 'GST bill', icon: 'document-text', href: '/invoices/new', bg: colors.tealTint, fg: colors.teal },
  { label: 'Quotation', hint: 'Estimate', icon: 'chatbox-ellipses', href: '/quotations/new' as Href, bg: colors.amberTint, fg: colors.amberText },
  { label: 'Customer', hint: 'Add a party', icon: 'person-add', href: '/parties/new' as Href, bg: colors.slateTint, fg: colors.navy },
  { label: 'Item', hint: 'For bills', icon: 'cube', href: '/items/new' as Href, bg: colors.greenTint, fg: colors.greenText },
  { label: 'Purchase bill', hint: 'From a vendor', icon: 'cart', href: '/purchases/new' as Href, bg: colors.tealTint, fg: colors.tealDark, area: 'purchases' },
  { label: 'Expense', hint: 'Rent, fuel…', icon: 'wallet', href: '/expenses/new' as Href, bg: colors.redTint, fg: colors.redText, area: 'expenses' },
  { label: 'Cash memo', hint: 'Small buys', icon: 'receipt', href: '/cash-memos/new' as Href, bg: colors.amberTint, fg: colors.amberText, area: 'cash_memos' },
  { label: 'Vendor', hint: 'Supplier', icon: 'storefront', href: '/vendors/new' as Href, bg: colors.slateTint, fg: colors.slateText, area: 'vendors' },
];

/** Floating + button above the tab bar; opens the native create sheet. */
export function CreateFab({ visible }: { visible: boolean }) {
  const [open, setOpen] = useState(false);
  const can = useCan();
  const insets = useSafeAreaInsets();
  const style = useAnimatedStyle(() => ({
    transform: [{ scale: withSpring(visible ? 1 : 0, { damping: 15, stiffness: 220 }) }],
  }));

  const go = (href: Href) => {
    setOpen(false);
    // let the sheet start closing before the next screen slides in
    setTimeout(() => router.push(href), 120);
  };

  return (
    <>
      <Animated.View pointerEvents={visible ? 'box-none' : 'none'} style={[styles.fabWrap, { bottom: Math.max(insets.bottom, 12) + 84 }, style]}>
        <PressableScale
          scaleTo={0.9}
          accessibilityRole="button"
          accessibilityLabel="Create new"
          onPress={() => {
            Haptics.impactAsync(Haptics.ImpactFeedbackStyle.Medium).catch(() => {});
            setOpen(true);
          }}
          style={[styles.fab, shadow.card]}
        >
          <Icon name="add" size={30} color={colors.navy} />
        </PressableScale>
      </Animated.View>
      <BottomSheet isPresented={open} onDismiss={() => setOpen(false)} containerColor={colors.surface} contentPadding={0}>
        <RNHostView matchContents={{ vertical: true }}>
          <View style={[styles.sheet, { paddingBottom: insets.bottom + 12 }]}>
            <AppText variant="h2">Create new</AppText>
            <PressableScale accessibilityRole="button" accessibilityLabel="Speak the bill" onPress={() => go('/invoices/speak' as Href)} style={styles.speak}>
              <Icon name="mic" size={24} color={colors.onDark} />
              <View style={{ flex: 1 }}>
                <AppText style={{ fontFamily: fonts.bold, fontSize: 15 }} color={colors.onDark}>
                  Speak the bill
                </AppText>
                <AppText variant="small" color={colors.onDarkMuted}>
                  Say who bought, what and the price
                </AppText>
              </View>
            </PressableScale>
            <View style={styles.grid}>
              {CREATE_ACTIONS.filter((a) => !a.area || can[a.area]).map((a) => (
                <PressableScale key={a.label} accessibilityRole="button" accessibilityLabel={`New ${a.label}`} onPress={() => go(a.href)} style={styles.tile}>
                  <View style={[styles.tileIcon, { backgroundColor: a.bg }]}>
                    <Icon name={a.icon} size={22} color={a.fg} />
                  </View>
                  <AppText style={{ fontFamily: fonts.semibold, fontSize: 13 }} numberOfLines={1}>
                    {a.label}
                  </AppText>
                  <AppText variant="small" color={colors.textMuted} numberOfLines={1} style={{ fontSize: 12 }}>
                    {a.hint}
                  </AppText>
                </PressableScale>
              ))}
            </View>
          </View>
        </RNHostView>
      </BottomSheet>
    </>
  );
}

const styles = StyleSheet.create({
  fabWrap: { position: 'absolute', right: 20 },
  fab: { width: 60, height: 60, borderRadius: 22, backgroundColor: colors.amber, alignItems: 'center', justifyContent: 'center', borderWidth: 3, borderColor: colors.surface },
  sheet: { paddingHorizontal: 20, paddingTop: 8, gap: 16 },
  speak: { flexDirection: 'row', alignItems: 'center', gap: 14, backgroundColor: colors.teal, borderRadius: 18, paddingHorizontal: 18, paddingVertical: 12 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', rowGap: 18 },
  tile: { width: '25%', alignItems: 'center', gap: 4, paddingHorizontal: 2 },
  tileIcon: { width: 54, height: 54, borderRadius: 18, alignItems: 'center', justifyContent: 'center', marginBottom: 2 },
});
