import { useQuery } from '@tanstack/react-query';
import { LinearGradient } from 'expo-linear-gradient';
import { View } from 'react-native';

import { referralApi } from '@/api/workspace';
import { AppText } from '@/components/app-text';
import { Card, EmptyState, ErrorState, Loading, Overline, Row } from '@/components/blocks';
import { Button } from '@/components/button';
import { Screen } from '@/components/screen';
import { Pill } from '@/components/status-pill';
import { colors, gradient, radius } from '@/theme';
import { date } from '@/utils/format';
import { shareText } from '@/utils/share';

const STATUS = {
  pending: { label: 'Waiting for first invoice', tone: 'due' },
  rewarded: { label: 'Counted', tone: 'info' },
  disqualified: { label: 'Not eligible', tone: 'due' },
} as const;

/** Refer a friend: the code, the offer and who has counted. The offer's words come from the server. */
export default function Refer() {
  const q = useQuery({ queryKey: ['referrals'], queryFn: referralApi.index });
  const r = q.data;

  return (
    <Screen nav="back" title="Refer a friend">
      {q.isLoading ? <Loading /> : !r ? <ErrorState message={(q.error as Error)?.message ?? 'Please try again.'} onRetry={() => q.refetch()} /> : (
        <View style={{ gap: 14 }}>
          <LinearGradient colors={gradient.hero} locations={gradient.heroLocations} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={{ borderRadius: radius.xl, padding: 20, gap: 12 }}>
            <AppText variant="small" color={colors.onDarkMuted}>
              Your referral code
            </AppText>
            <AppText variant="hero" color={colors.onDark} selectable numberOfLines={1} adjustsFontSizeToFit>
              {r.code}
            </AppText>
            <AppText color={colors.onDark}>{r.lifetime_free ? 'Your account has no subscription fee, for life. Thank you for telling your friends.' : r.offer}</AppText>
            <Button label="Share your code" kind="accent" icon="share-social-outline" onPress={() => shareText(r.share_text)} />
          </LinearGradient>

          {!r.lifetime_free && r.friends_needed ? (
            <Card>
              <AppText variant="h3">
                {r.friends_counted ?? 0} of {r.friends_needed} friends
              </AppText>
              <View style={{ height: 8, borderRadius: 4, backgroundColor: colors.slateTint, overflow: 'hidden' }}>
                <View style={{ height: 8, borderRadius: 4, backgroundColor: colors.amber, width: `${Math.min(100, Math.round(((r.friends_counted ?? 0) / r.friends_needed) * 100))}%` }} />
              </View>
              <AppText variant="small" color={colors.textBody}>
                {r.months_left ? `You have ${r.months_left} ${r.months_left === 1 ? 'month' : 'months'} to use.` : 'Counted towards your next month.'}
              </AppText>
            </Card>
          ) : null}

          <Overline>Friends</Overline>
          {r.referrals.length ? (
            <Card style={{ paddingVertical: 2 }}>
              {r.referrals.map((f, i) => {
                const s = STATUS[f.reward_status] ?? STATUS.pending;
                return <Row key={i} divider={i < r.referrals.length - 1} title={f.name ?? 'Account closed'} subtitle={`Joined ${date(f.signed_up_at)}`} trailing={<Pill label={s.label} tone={s.tone} />} />;
              })}
            </Card>
          ) : (
            <EmptyState icon="gift-outline" title="No referrals yet" body="Friends who sign up with your code are listed here." />
          )}
        </View>
      )}
    </Screen>
  );
}
