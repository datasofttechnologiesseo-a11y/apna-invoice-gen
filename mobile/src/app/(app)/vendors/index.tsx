import { useState } from 'react';

import { Screen } from '@/components/screen';
import { SearchBar } from '@/components/search-bar';
import { VendorList } from '@/components/vendor-list';

export default function Vendors() {
  const [search, setSearch] = useState('');

  return (
    <Screen scroll={false} nav="back" title="Vendors" headerExtra={<SearchBar placeholder="Name, phone or GSTIN" onSearch={setSearch} />}>
      <VendorList search={search} tabBar={false} />
    </Screen>
  );
}
