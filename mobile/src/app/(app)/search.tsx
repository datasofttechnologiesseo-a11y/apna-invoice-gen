import { Href, router } from 'expo-router';
import { useMemo, useState } from 'react';
import { ActivityIndicator, View } from 'react-native';

import type { SearchItem } from '@/api/workspace';
import { AppText } from '@/components/app-text';
import { Avatar, Card, EmptyState, IconTile, Row, SectionTitle } from '@/components/blocks';
import { Icon, IconName } from '@/components/icon';
import { Screen } from '@/components/screen';
import { SearchBar } from '@/components/search-bar';
import { Pill } from '@/components/status-pill';
import { useCan } from '@/hooks/role';
import { useSearch } from '@/hooks/workspace';
import { Destination, DESTINATIONS } from '@/navigation/destinations';
import { colors } from '@/theme';
import { find } from '@/utils/find';

/** Server tones (SearchSuggestions::statusTone) → app pill tones. */
const TONE = { paid: 'paid', danger: 'late', muted: 'draft', due: 'due' } as const;

const OPENS: Record<SearchItem['type'], { path: string; icon: IconName }> = {
  invoice: { path: '/invoices', icon: 'document-text-outline' },
  customer: { path: '/parties', icon: 'person-outline' },
  quotation: { path: '/quotations', icon: 'chatbox-ellipses-outline' },
  item: { path: '/items', icon: 'cube-outline' },
  vendor: { path: '/vendors', icon: 'storefront-outline' },
  purchase: { path: '/purchases', icon: 'cart-outline' },
};

/** One search for everything: screens and settings (answered on the phone, also without internet) and records from the server. */
export default function Search() {
  const [q, setQ] = useState('');
  const can = useCan();
  const places = useMemo(() => DESTINATIONS.filter((p) => !p.area || can[p.area]), [can]);
  const matches = useMemo(() => find(places, q), [places, q]);
  const res = useSearch(q.length > 1 ? q : '', 'all');
  const groups = q.length > 1 ? (res.data?.groups ?? []).filter((g) => g.items.length) : [];
  // A name or a number is about a record; a question or a feature is about a screen.
  const recordsFirst = groups.length > 0 && (/\d/.test(q) || !matches.length);
  const searching = q.length > 1 && res.isFetching;

  const screens = matches.length ? <Places title="Screens" items={matches} /> : null;

  return (
    <Screen nav="back" title="Search" headerExtra={<SearchBar autoFocus placeholder="Bill, customer, item or feature" onSearch={setQ} />}>
      {!q ? (
        <Places title="Often used" items={places.filter((p) => p.quick)} />
      ) : (
        <>
          {recordsFirst ? null : screens}
          {groups.map((g) => (
            <View key={g.label} style={{ gap: 8 }}>
              <SectionTitle title={g.label} />
              <Card style={{ paddingVertical: 2 }}>
                {g.items.map((it, i) => (
                  <Record key={`${it.type}${it.id}`} it={it} divider={i < g.items.length - 1} />
                ))}
              </Card>
            </View>
          ))}
          {recordsFirst ? screens : null}
          {searching && !groups.length ? <ActivityIndicator color={colors.teal} style={{ marginTop: 16 }} accessibilityLabel="Searching" /> : null}
          {res.error && !searching && q.length > 1 ? (
            <AppText variant="small" color={colors.textMuted} align="center">
              Bills and customers could not be searched. Check your internet and try again.
            </AppText>
          ) : null}
          {!matches.length && !groups.length && !searching && !res.error ? (
            <EmptyState icon="search-outline" title="Nothing found" body={`Nothing matches “${q}”. Try part of a name, a bill number, an amount, or a word like stock or GSTR-1.`} />
          ) : null}
        </>
      )}
    </Screen>
  );
}

function Places({ title, items }: { title: string; items: Destination[] }) {
  return (
    <View style={{ gap: 8 }}>
      <SectionTitle title={title} />
      <Card style={{ paddingVertical: 2 }}>
        {items.map((p, i) => (
          <Row
            key={p.label}
            divider={i < items.length - 1}
            onPress={() => router.push(p.href)}
            leading={<IconTile icon={p.icon} size={38} />}
            title={p.label}
            subtitle={p.hint}
            trailing={<Icon name="chevron-forward" size={18} color={colors.textMuted} />}
          />
        ))}
      </Card>
    </View>
  );
}

function Record({ it, divider }: { it: SearchItem; divider: boolean }) {
  const to = OPENS[it.type] ?? OPENS.customer;
  const money = it.type !== 'customer' && it.type !== 'vendor';
  return (
    <Row
      divider={divider}
      onPress={() => router.push(`${to.path}/${it.id}` as Href)}
      leading={it.type === 'customer' || it.type === 'vendor' ? <Avatar name={it.title} size={38} /> : <IconTile icon={to.icon} size={38} />}
      title={it.title}
      subtitle={it.subtitle || undefined}
      trailing={
        <View style={{ alignItems: 'flex-end', gap: 4 }}>
          {it.meta ? (
            <AppText variant={money ? 'money' : 'small'} color={money ? colors.text : colors.textMuted}>
              {it.meta}
            </AppText>
          ) : null}
          {it.badge ? <Pill label={it.badge} tone={TONE[(it.tone ?? 'due') as keyof typeof TONE] ?? 'due'} /> : null}
        </View>
      }
    />
  );
}
