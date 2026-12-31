import Constants from 'expo-constants';
import { Href, router } from 'expo-router';
import * as Updates from 'expo-updates';
import * as WebBrowser from 'expo-web-browser';
import { Alert, StyleSheet, View } from 'react-native';

import type { Can } from '@/api/types';
import { useAuth } from '@/auth/auth-context';
import { AppText } from '@/components/app-text';
import { Avatar, Card, IconTile, Overline, Row } from '@/components/blocks';
import { GovDisclaimer } from '@/components/gov-disclaimer';
import { Icon, IconName } from '@/components/icon';
import { PressableScale } from '@/components/pressable-scale';
import { Screen } from '@/components/screen';
import { SearchEntry } from '@/components/search-entry';
import { LINKS } from '@/config';
import { useCan } from '@/hooks/role';
import { useOutbox } from '@/offline/outbox';
import { colors, fonts, shadow } from '@/theme';

type HubItem = {
  icon: IconName;
  label: string;
  sub: string;
  href: Href;
  bg: string;
  fg: string;
  area?: keyof Can;
};

/** Every module in one place — mirrors the web sidebar. */
const HUB: { title: string; items: HubItem[] }[] = [
  {
    title: 'Sell',
    items: [
      {
        icon: 'cube',
        label: 'Items & stock',
        sub: 'Products, services',
        href: '/items' as Href,
        bg: colors.tealTint,
        fg: colors.teal,
      },
      {
        icon: 'chatbox-ellipses',
        label: 'Quotations',
        sub: 'Estimates',
        href: '/quotations',
        bg: colors.tealTint,
        fg: colors.teal,
      },
      {
        icon: 'repeat',
        label: 'Recurring',
        sub: 'Repeat an invoice',
        href: '/recurring' as Href,
        bg: colors.tealTint,
        fg: colors.teal,
        area: 'recurring',
      },
      {
        icon: 'cash',
        label: 'Advances',
        sub: 'Before the bill',
        href: '/advances' as Href,
        bg: colors.tealTint,
        fg: colors.teal,
        area: 'advances',
      },
    ],
  },
  {
    title: 'Buy & spend',
    items: [
      {
        icon: 'cart',
        label: 'Purchases',
        sub: 'Bills from vendors',
        href: '/purchases' as Href,
        bg: colors.tealTint,
        fg: colors.teal,
        area: 'purchases',
      },
      {
        icon: 'storefront',
        label: 'Vendors',
        sub: 'Suppliers',
        href: '/vendors' as Href,
        bg: colors.tealTint,
        fg: colors.teal,
        area: 'vendors',
      },
      {
        icon: 'wallet',
        label: 'Expenses',
        sub: 'Rent, salary, fuel',
        href: '/expenses' as Href,
        bg: colors.tealTint,
        fg: colors.teal,
        area: 'expenses',
      },
      {
        icon: 'receipt',
        label: 'Cash memos',
        sub: 'Small purchases',
        href: '/cash-memos' as Href,
        bg: colors.tealTint,
        fg: colors.teal,
        area: 'cash_memos',
      },
    ],
  },
  {
    title: 'GST & reports',
    items: [
      {
        icon: 'document-attach',
        label: 'GST returns',
        sub: 'GSTR-1, 2B, 3B',
        href: '/gst' as Href,
        bg: colors.tealTint,
        fg: colors.teal,
        area: 'gst',
      },
      {
        icon: 'swap-horizontal',
        label: 'Bank matching',
        sub: 'Match statement',
        href: '/bank' as Href,
        bg: colors.tealTint,
        fg: colors.teal,
        area: 'bank',
      },
      {
        icon: 'bar-chart',
        label: 'Reports',
        sub: 'P&L, ageing, registers',
        href: '/reports' as Href,
        bg: colors.tealTint,
        fg: colors.teal,
        area: 'reports',
      },
    ],
  },
  {
    title: 'Business',
    items: [
      {
        icon: 'business',
        label: 'Company',
        sub: 'Profile, bank, logo',
        href: '/settings' as Href,
        bg: colors.tealTint,
        fg: colors.teal,
        area: 'company_settings',
      },
      {
        icon: 'people',
        label: 'Team',
        sub: 'Staff & roles',
        href: '/settings/team' as Href,
        bg: colors.tealTint,
        fg: colors.teal,
        area: 'team',
      },
      {
        icon: 'options',
        label: 'Invoice settings',
        sub: 'Numbering, terms',
        href: '/settings/invoice' as Href,
        bg: colors.tealTint,
        fg: colors.teal,
        area: 'company_settings',
      },
      {
        icon: 'notifications',
        label: 'Notifications',
        sub: 'Alerts & reminders',
        href: '/notifications' as Href,
        bg: colors.tealTint,
        fg: colors.teal,
      },
      {
        icon: 'ribbon',
        label: 'Subscription',
        sub: 'Status & usage',
        href: '/subscription' as Href,
        bg: colors.tealTint,
        fg: colors.teal,
        area: 'team',
      },
      {
        icon: 'gift',
        label: 'Refer a friend',
        sub: 'Your code & friends',
        href: '/refer' as Href,
        bg: colors.tealTint,
        fg: colors.teal,
        area: 'team',
      },
    ],
  },
];

type Item = {
  icon: IconName;
  label: string;
  sub?: string;
  onPress: () => void;
  tone?: 'amber' | 'slate' | 'red';
};

function Group({ title, items }: { title: string; items: Item[] }) {
  return (
    <View style={{ gap: 8 }}>
      <Overline>{title}</Overline>
      <Card style={{ paddingVertical: 2 }}>
        {items.map((it, i) => {
          const tone =
            it.tone === 'amber'
              ? [colors.tealTint, colors.teal]
              : it.tone === 'slate'
                ? [colors.tealTint, colors.teal]
                : it.tone === 'red'
                  ? [colors.redTint, colors.redText]
                  : [colors.tealTint, colors.teal];
          return (
            <Row
              key={it.label}
              divider={i < items.length - 1}
              onPress={it.onPress}
              leading={<IconTile icon={it.icon} bg={tone[0]} fg={tone[1]} size={34} />}
              title={it.label}
              subtitle={it.sub}
              trailing={<Icon name="chevron-forward" size={18} color={colors.textMuted} />}
            />
          );
        })}
      </Card>
    </View>
  );
}

export default function More() {
  const { user, company, signOut } = useAuth();
  const can = useCan();
  const { entries } = useOutbox();
  const version = Constants.expoConfig?.version ?? '1.0.0';

  const confirmSignOut = () =>
    Alert.alert('Log out?', entries.length
      ? `${entries.length} ${entries.length === 1 ? 'entry has' : 'entries have'} not been sent yet. They stay on this phone and are sent when you log in here again.`
      : 'You can log back in any time with your email and password.', [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Log out',
        style: 'destructive',
        onPress: () => signOut(),
      },
    ]);

  const checkUpdates = async () => {
    if (!Updates.isEnabled) return Alert.alert('Updates', 'Updates are turned off in development builds.');
    try {
      const r = await Updates.checkForUpdateAsync();
      if (!r.isAvailable) Alert.alert('You are up to date', `Apna Invoice ${version} is the latest version.`);
      else {
        await Updates.fetchUpdateAsync();
        await Updates.reloadAsync();
      }
    } catch {
      Alert.alert('Could not check', 'Check your internet connection and try again.');
    }
  };

  return (
    <Screen tabBar title="More" headerExtra={<SearchEntry />}>
      <PressableScale onPress={() => router.push('/account')} style={[styles.profile, shadow.soft]} accessibilityRole="button" accessibilityLabel="Profile and account">
        <Avatar name={user?.name ?? 'A'} tone="amber" size={48} />
        <View style={{ flex: 1 }}>
          <AppText variant="h3" numberOfLines={1}>
            {user?.name}
          </AppText>
          <AppText variant="small" color={colors.textMuted} numberOfLines={1}>
            {company?.name ?? user?.email}
          </AppText>
        </View>
        <Icon name="chevron-forward" size={18} color={colors.textMuted} />
      </PressableScale>

      {HUB.map((h) => ({
        ...h,
        items: h.items.filter((it) => !it.area || can[it.area]),
      }))
        .filter((h) => h.items.length)
        .map((section) => (
          <View key={section.title} style={{ gap: 10 }}>
            <Overline>{section.title}</Overline>
            <View style={styles.grid}>
              {section.items.map((it) => (
                <PressableScale key={it.label} accessibilityRole="button" accessibilityLabel={it.label} onPress={() => router.push(it.href)} style={[styles.tile, shadow.soft]}>
                  <IconTile icon={it.icon} bg={it.bg} fg={it.fg} size={40} />
                  <AppText
                    style={{
                      fontFamily: fonts.semibold,
                      fontSize: 14,
                    }}
                    numberOfLines={1}
                  >
                    {it.label}
                  </AppText>
                  <AppText variant="small" color={colors.textMuted} numberOfLines={1}>
                    {it.sub}
                  </AppText>
                </PressableScale>
              ))}
            </View>
          </View>
        ))}

      <Group
        title="Account"
        items={[
          {
            icon: 'person-circle-outline',
            label: 'Profile & account',
            sub: user?.email,
            onPress: () => router.push('/account'),
          },
          {
            icon: 'cloud-download-outline',
            label: 'Check for app updates',
            sub: `Version ${version}`,
            onPress: checkUpdates,
            tone: 'slate',
          },
        ]}
      />

      <Group
        title="Help & legal"
        items={[
          {
            icon: 'play-circle-outline',
            label: 'Watch the tutorial',
            sub: 'How to use Apna Invoice, in Hindi',
            onPress: () => WebBrowser.openBrowserAsync(LINKS.tutorial),
          },
          {
            icon: 'help-buoy-outline',
            label: 'Help & support',
            sub: 'Contact the Apna Invoice team',
            onPress: () => WebBrowser.openBrowserAsync(LINKS.contact),
          },
          {
            icon: 'shield-checkmark-outline',
            label: 'Privacy policy',
            onPress: () => WebBrowser.openBrowserAsync(LINKS.privacy),
            tone: 'slate',
          },
          {
            icon: 'document-outline',
            label: 'Terms of service',
            onPress: () => WebBrowser.openBrowserAsync(LINKS.terms),
            tone: 'slate',
          },
          {
            icon: 'log-out-outline',
            label: 'Log out',
            onPress: confirmSignOut,
            tone: 'red',
          },
        ]}
      />
      <GovDisclaimer />

      <AppText variant="small" color={colors.textMuted} align="center" style={{ marginTop: 8 }}>
        Apna Invoice {version} · {Updates.updateId ? `update ${Updates.updateId.slice(0, 8)}` : 'built-in'} · Made in India
      </AppText>
    </Screen>
  );
}

const styles = StyleSheet.create({
  profile: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    padding: 14,
    borderRadius: 22,
    backgroundColor: colors.surface,
  },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
  tile: {
    flexBasis: '47%',
    flexGrow: 1,
    backgroundColor: colors.surface,
    borderRadius: 20,
    padding: 14,
    gap: 4,
  },
});
