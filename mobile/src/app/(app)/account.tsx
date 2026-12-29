import { useQuery } from '@tanstack/react-query';
import { LinearGradient } from 'expo-linear-gradient';
import { useState } from 'react';
import { Alert, View } from 'react-native';

import { ApiError } from '@/api/client';
import { authApi } from '@/api/endpoints';
import { planApi, type PlanStatus } from '@/api/workspace';
import { useAuth } from '@/auth/auth-context';
import { AppText } from '@/components/app-text';
import { Card, KeyValue } from '@/components/blocks';
import { Button } from '@/components/button';
import { Screen } from '@/components/screen';
import { TextField } from '@/components/text-field';
import { date } from '@/utils/format';
import { forgetEntries } from '@/offline/outbox';
import { colors, gradient, radius } from '@/theme';

/** The plan in one or two lines, or null when there is nothing to say. */
function planLines(p?: PlanStatus): { title: string; detail: string } | null {
  switch (p?.state) {
    case 'lifetime':
      return { title: 'Lifetime access', detail: 'You earned this by referring a friend.' };
    case 'paid':
      return { title: p.ends_on ? `Active until ${date(p.ends_on)}` : 'Active', detail: 'Make as many invoices and quotations as you need.' };
    case 'checking':
      return { title: 'Payment being checked', detail: 'You can issue invoices and make quotations meanwhile.' };
    case 'notice':
      return { title: p.notice_until ? `Full access until ${date(p.notice_until)}` : 'Full access', detail: 'Make as many invoices and quotations as you need. After that a plan is needed for new ones.' };
    case 'included':
      return { title: `${p.left} of ${p.included} invoices and ${p.quotes_left} of ${p.quotes_included} quotations left`, detail: 'A plan is needed for more. Plans are not sold in the app.' };
    case 'needed':
      return { title: 'Plan needed to issue invoices', detail: (p.early && p.notice_until && !p.ends_on ? `Your early access ended on ${date(p.notice_until)}. ` : '') + 'Drafts, old invoices, payments and reports stay open. Plans are not sold in the app.' };
    default:
      return null;
  }
}

/**
 * Profile + in-app account deletion. Apple (5.1.1(v)) and Google Play both
 * require that an account created in the app can be deleted from the app.
 * Uses DELETE /api/profile — the same AccountErasureService as the web.
 */
export default function Account() {
  const { user, company, forget } = useAuth();
  const plan = planLines(useQuery({ queryKey: ['plan'], queryFn: planApi.status, retry: false }).data);
  const [deleting, setDeleting] = useState(false);
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string>();
  const [busy, setBusy] = useState(false);

  const erase = () =>
    Alert.alert(
      'Delete your account?',
      'Your profile and business data will be erased. GST invoice records are kept only as long as tax law requires, then deleted. This cannot be undone.',
      [
        { text: 'Cancel', style: 'cancel' },
        {
          text: 'Delete account',
          style: 'destructive',
          onPress: async () => {
            setBusy(true);
            setError(undefined);
            try {
              const res = await authApi.deleteAccount(password);
              if (user) await forgetEntries(user.id);
              await forget();
              Alert.alert('Account deleted', res.message);
            } catch (e) {
              const err = e as ApiError;
              setError(err.fieldErrors.password ?? err.message);
            } finally {
              setBusy(false);
            }
          },
        },
      ],
    );

  return (
    <Screen nav="back" title="Profile & account">
      <LinearGradient
        colors={gradient.hero}
        locations={gradient.heroLocations}
        start={{ x: 0, y: 0 }}
        end={{ x: 1, y: 1 }}
        style={{ borderRadius: radius.xl, padding: 20, flexDirection: 'row', alignItems: 'center', gap: 14 }}>
        <View style={{ width: 56, height: 56, borderRadius: radius.lg, backgroundColor: colors.amber, alignItems: 'center', justifyContent: 'center' }}>
          <AppText variant="h1" color={colors.navy}>
            {(user?.name ?? '').trim().charAt(0).toUpperCase()}
          </AppText>
        </View>
        <View style={{ flex: 1, gap: 2 }}>
          <AppText variant="h2" color={colors.onDark} numberOfLines={2}>
            {user?.name ?? ''}
          </AppText>
          <AppText variant="small" color={colors.onDarkMuted} numberOfLines={1} style={{ fontSize: 14 }}>
            {user?.email ?? ''}
          </AppText>
        </View>
      </LinearGradient>

      <Card style={{ marginTop: 12 }}>
        {user?.phone ? <KeyValue label="Mobile" value={user.phone} /> : null}
        {company ? <KeyValue label="Business" value={company.name} /> : null}
        {company?.gstin ? <KeyValue label="GSTIN" value={company.gstin} /> : null}
      </Card>
      <AppText variant="small" color={colors.textMuted} style={{ paddingHorizontal: 4 }}>
        To change your name, email or password, use Settings → Profile on apnainvoice.com.
      </AppText>

      {plan ? (
        <Card style={{ marginTop: 12, borderLeftWidth: 4, borderLeftColor: colors.teal }}>
          <AppText variant="small" color={colors.textMuted}>
            Subscription
          </AppText>
          <AppText variant="h3">{plan.title}</AppText>
          <AppText variant="small" color={colors.textBody} style={{ fontSize: 14, lineHeight: 20 }}>
            {plan.detail}
          </AppText>
        </Card>
      ) : null}

      <Card style={{ marginTop: 12 }}>
        <AppText variant="h3" color={colors.redText}>
          Delete account
        </AppText>
        <AppText variant="small" color={colors.textBody} style={{ fontSize: 14, lineHeight: 20 }}>
          Permanently erase your account and personal data. Download a backup first from the web if you need your records.
        </AppText>
        {deleting ? (
          <View style={{ gap: 12 }}>
            <TextField label="Confirm with your password" value={password} onChangeText={setPassword} secureTextEntry error={error} autoComplete="current-password" />
            <Button label="Delete my account" kind="danger" loading={busy} disabled={!password} onPress={erase} />
            <Button label="Cancel" kind="ghost" size="md" onPress={() => setDeleting(false)} />
          </View>
        ) : (
          <Button label="Delete my account" kind="danger" icon="trash-outline" onPress={() => setDeleting(true)} />
        )}
      </Card>
    </Screen>
  );
}
