import { useQuery } from '@tanstack/react-query';
import { LinearGradient } from 'expo-linear-gradient';
import { Platform, View } from 'react-native';

import { planApi } from '@/api/workspace';
import { AppText } from '@/components/app-text';
import { Card, ErrorState, Loading } from '@/components/blocks';
import { Icon } from '@/components/icon';
import { Screen } from '@/components/screen';
import { colors, fonts, gradient, radius } from '@/theme';
import { planLines } from '@/utils/plan';

const COVERS = [
  'As many GST invoices and quotations as you need',
  'All your businesses and your team',
  'GST returns, e-invoice and e-way bill files',
  'Stock, purchases, expenses and bank matching',
  'The website and this app, with one login',
];

function Meter({ label, used, all }: { label: string; used: number; all: number }) {
  const shown = Math.min(used, all);
  return (
    <View style={{ gap: 6 }} accessible accessibilityLabel={`${label}, ${shown} of ${all} used`}>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
        <AppText style={{ fontFamily: fonts.semibold, fontSize: 14 }}>{label}</AppText>
        <AppText variant="small" color={colors.textBody} style={{ fontSize: 14 }}>
          {shown} of {all} used
        </AppText>
      </View>
      <View style={{ height: 8, borderRadius: 4, backgroundColor: colors.tealTint, overflow: 'hidden' }}>
        <View style={{ height: 8, borderRadius: 4, width: `${all ? (shown / all) * 100 : 0}%`, backgroundColor: shown >= all ? colors.amber : colors.teal }} />
      </View>
    </View>
  );
}

/** How the subscription stands. Status only: see utils/plan.ts. */
export default function Subscription() {
  const q = useQuery({ queryKey: ['plan'], queryFn: planApi.status, refetchOnWindowFocus: 'always', refetchOnMount: 'always' });
  const p = q.data;
  const lines = planLines(p) ?? { badge: 'Active', title: 'All features are open', detail: 'Make as many invoices and quotations as you need.' };

  return (
    <Screen nav="back" title="Subscription" onRefresh={() => q.refetch()}>
      {q.isLoading ? (
        <Loading />
      ) : !p ? (
        <ErrorState message={(q.error as Error)?.message ?? 'Please try again.'} onRetry={() => q.refetch()} />
      ) : (
        <View style={{ gap: 14 }}>
          <LinearGradient colors={gradient.hero} locations={gradient.heroLocations} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={{ borderRadius: radius.xl, padding: 20, gap: 8 }}>
            <View style={{ alignSelf: 'flex-start', borderRadius: 999, paddingHorizontal: 12, paddingVertical: 4, backgroundColor: colors.amber }}>
              <AppText style={{ fontFamily: fonts.bold, fontSize: 13 }} color={colors.navy}>
                {lines.badge}
              </AppText>
            </View>
            <AppText variant="h1" color={colors.onDark}>
              {lines.title}
            </AppText>
            <AppText color={colors.onDarkMuted} style={{ fontSize: 15, lineHeight: 22 }}>
              {lines.detail}
            </AppText>
          </LinearGradient>

          {p.state === 'included' || (p.state === 'needed' && !p.early && !p.ends_on) ? (
            <Card style={{ gap: 14 }}>
              <Meter label="Invoices" used={p.issued} all={p.included} />
              <Meter label="Quotations" used={p.quotes} all={p.quotes_included} />
            </Card>
          ) : null}

          <Card style={{ gap: 12 }}>
            <AppText variant="h3">What a subscription covers</AppText>
            {COVERS.map((c) => (
              <View key={c} style={{ flexDirection: 'row', gap: 10 }}>
                <Icon name="checkmark-circle" size={20} color={colors.teal} />
                <AppText style={{ flex: 1, fontSize: 15, lineHeight: 21 }}>{c}</AppText>
              </View>
            ))}
          </Card>

          <AppText variant="small" color={colors.textMuted} style={{ paddingHorizontal: 4, fontSize: 14, lineHeight: 20 }}>
            {/* Words only. Google Play lets an app that sells nothing say this, but not link to it or show a price. */}
            {Platform.OS === 'android' && (p.ending_soon || ['notice', 'included', 'needed'].includes(p.state))
              ? 'Subscriptions are not sold in this app. To subscribe, go to our website and sign in with the same email. Once you have paid there, it is active here at once.'
              : 'Subscriptions are not sold in this app. One subscription belongs to your account, so once it is active it works here at once.'}
          </AppText>
        </View>
      )}
    </Screen>
  );
}
