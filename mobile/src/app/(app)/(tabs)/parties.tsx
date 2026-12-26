import { router } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';

import { Avatar, EmptyState, Row, Segmented } from '@/components/blocks';
import { Icon } from '@/components/icon';
import { PagedList } from '@/components/paged-list';
import { Screen } from '@/components/screen';
import { SearchBar } from '@/components/search-bar';
import { VendorList } from '@/components/vendor-list';
import { useCustomers } from '@/hooks/queries';
import { colors } from '@/theme';

export default function Parties() {
  const [tab, setTab] = useState<'customers' | 'vendors'>('customers');
  const [search, setSearch] = useState('');
  const q = useCustomers(search);

  return (
    <Screen
      scroll={false}
      title="Parties"
      headerExtra={
        <Segmented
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
                leading={<Avatar name={c.name} tone="dark" />}
                title={c.name}
                subtitle={[c.state?.name, c.phone, c.gstin].filter(Boolean).join(' · ')}
                trailing={<Icon name="chevron-forward" size={18} color={colors.textMuted} />}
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
