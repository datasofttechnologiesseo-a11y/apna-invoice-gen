import { type Href, router } from 'expo-router';
import { View } from 'react-native';

import { AppText } from '@/components/app-text';
import { Avatar, EmptyState, Row } from '@/components/blocks';
import { Button } from '@/components/button';
import { PagedList } from '@/components/paged-list';
import { Screen } from '@/components/screen';
import { Pill } from '@/components/status-pill';
import { useAdvances } from '@/hooks/compliance';
import { colors } from '@/theme';
import { date, money } from '@/utils/format';

/** Money customers paid before their invoice, newest first. */
export default function Advances() {
  const q = useAdvances();
  const open = q.data?.pages[0]?.open_total ?? 0;
  const add = () => router.push('/advances/new' as Href);
  return (
    <Screen
      scroll={false}
      nav="back"
      title="Advances"
      subtitle={open > 0 ? `${money(open)} not yet used` : 'Money received before the invoice'}
      headerExtra={<Button label="Record an advance" icon="add" kind="soft" size="md" onPress={add} />}
    >
      <PagedList
        query={q}
        tabBar={false}
        renderItem={(a) => (
          <View style={{ backgroundColor: colors.surface, borderRadius: 18, paddingHorizontal: 14 }}>
            <Row
              divider={false}
              onPress={() => router.push(`/advances/${a.id}` as Href)}
              leading={<Avatar name={a.customer ?? 'A'} />}
              title={a.customer ?? 'Customer'}
              subtitle={`${a.voucher_number} · ${date(a.received_on, true)}`}
              trailing={
                <View style={{ alignItems: 'flex-end', gap: 5 }}>
                  <AppText variant="money">{money(a.amount)}</AppText>
                  <Pill end label={a.remaining > 0 ? `${money(a.remaining)} left` : 'Used'} tone={a.remaining > 0 ? 'due' : 'paid'} />
                </View>
              }
            />
          </View>
        )}
        empty={<EmptyState icon="cash-outline" title="No advances yet" body="Record money a customer pays before the invoice. A receipt voucher is made for it." action="Record an advance" onAction={add} />}
      />
    </Screen>
  );
}
