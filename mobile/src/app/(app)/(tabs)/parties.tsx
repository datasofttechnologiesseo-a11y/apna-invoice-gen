import { router } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';

import { AppText } from '@/components/app-text';
import { Avatar, EmptyState, Row, Segmented } from '@/components/blocks';
import { Icon } from '@/components/icon';
import { PagedList } from '@/components/paged-list';
import { Screen } from '@/components/screen';
import { SearchBar } from '@/components/search-bar';
import { VendorList } from '@/components/vendor-list';
import { useCustomers } from '@/hooks/queries';
import { useCan } from '@/hooks/role';
import { colors } from '@/theme';
import { money } from '@/utils/format';

export default function Parties() {
  const [tab, setTab] = useState<'customers' | 'vendors'>('customers');
  const [search, setSearch] = useState('');
  const can = useCan();
  const q = useCustomers(search);

  return (
    <Screen
      scroll={false}
      title={can.vendors ? 'Parties' : 'Customers'}
      headerExtra={
        !can.vendors ? undefined : <Segmented
            value={tab}
            onChange={(t) => {
              setSearch('');
              setTab(t);
            }}
            options={[
              { value: 'customers', label: 'Customers' },
              { value: 'vendors', label: 'Vendors' },
          ]}
        />
      }
      collapsible={<SearchBar key={tab} placeholder="Name, phone or GSTIN" onSearch={setSearch} />}
    >
      {tab === 'customers' ? (
        <PagedList
          query={q}
          renderItem={(c) => (
            <View style={{ backgroundColor: colors.surface, borderRadius: 18, paddingHorizontal: 14 }}>
              <Row
                divider={false}
                onPress={() => router.push(`/parties/${c.id}`)}
                leading={<Avatar name={c.name} />}
                title={c.name}
                subtitle={[c.phone, c.state?.name, c.gstin].filter(Boolean).join(' · ')}
                accessibilityLabel={`${c.name}${c.outstanding ? `, ${money(c.outstanding)} to collect${c.overdue_days ? `, overdue ${c.overdue_days} days` : ''}` : ''}`}
                trailing={
                  c.outstanding ? (
                    <View style={{ alignItems: 'flex-end', gap: 2 }}>
                      <AppText variant="money">{money(c.outstanding)}</AppText>
                      <AppText variant="small" color={c.overdue_days ? colors.redText : colors.textMuted}>
                        {c.overdue_days ? `Overdue ${c.overdue_days} day${c.overdue_days === 1 ? '' : 's'}` : 'To collect'}
                      </AppText>
                    </View>
                  ) : (
                    <Icon name="chevron-forward" size={18} color={colors.textMuted} />
                  )
                }
              />
            </View>
          )}
          empty={<EmptyState icon="people-outline" title={search ? 'No customers match' : 'No customers yet'} body="Add a customer while making an invoice." />}
        />
      ) : (
        <VendorList search={search} />
      )}
    </Screen>
  );
}
