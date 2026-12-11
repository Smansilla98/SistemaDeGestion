import { useInfiniteQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { FlatList, RefreshControl, View } from 'react-native';

import { usePermission } from '@/features/access/useCapabilities';
import { Badge, Button, Card, ChipGroup, EmptyState, Loader, QueryView, SearchBar, Text, useTheme } from '@/ui';

import { CONTACT_KINDS, contactsApi } from '../api';

export function ContactsScreen() {
  const t = useTheme();
  const router = useRouter();
  const canWrite = usePermission('contacts.write');
  const [q, setQ] = useState('');
  const [kind, setKind] = useState<string | null>(null);
  const query = useInfiniteQuery({
    queryKey: ['contacts', 'list', q.trim(), kind],
    queryFn: ({ pageParam }) => contactsApi.list({ q: q.trim(), kind, page: pageParam }),
    initialPageParam: 1,
    getNextPageParam: (last) => (last.meta && last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined),
  });
  const rows = query.data?.pages.flatMap((p) => p.data) ?? [];

  return (
    <View style={{ flex: 1, backgroundColor: t.colors.background, padding: t.spacing.md }}>
      <FlatList
        data={rows}
        keyExtractor={(c) => String(c.id)}
        contentContainerStyle={{ gap: t.spacing.sm, paddingBottom: 96, maxWidth: 900, width: '100%', alignSelf: 'center' }}
        onEndReached={() => query.hasNextPage && !query.isFetchingNextPage && void query.fetchNextPage()}
        refreshControl={<RefreshControl refreshing={query.isRefetching} onRefresh={() => void query.refetch()} />}
        ListHeaderComponent={
          <View style={{ gap: t.spacing.sm }}>
            <SearchBar value={q} onChangeText={setQ} placeholder="Buscar por nombre, email o teléfono" accessibilityLabel="Buscar contactos" />
            <ChipGroup value={kind} onChange={setKind} options={[{ value: null, label: 'Todos' }, ...Object.entries(CONTACT_KINDS).map(([value, label]) => ({ value: value as string | null, label }))]} />
            <View style={{ flexDirection: 'row', gap: t.spacing.sm }}>
              <Button label="Formularios" icon="document-attach-outline" variant="secondary" onPress={() => router.push('/forms')} />
              <Text tone="muted" style={{ alignSelf: 'center' }}>
                {query.data?.pages[0]?.meta?.total ?? rows.length} contactos
              </Text>
            </View>
          </View>
        }
        ListEmptyComponent={
          <QueryView query={query}>{() => <EmptyState title="Sin contactos" message={q ? 'Probá con otra búsqueda.' : undefined} icon="people-outline" />}</QueryView>
        }
        ListFooterComponent={query.isFetchingNextPage ? <Loader /> : null}
        renderItem={({ item }) => (
          <Card testID={`contact-${item.id}`} onPress={() => router.push({ pathname: '/contacts/[id]', params: { id: String(item.id) } })} accessibilityLabel={`${item.name}, ${item.kind_label ?? item.kind}`}>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
              <Text variant="subtitle" style={{ flex: 1 }}>
                {item.name}
              </Text>
              <Badge label={item.kind_label ?? CONTACT_KINDS[item.kind] ?? item.kind} tone="info" />
            </View>
            <Text variant="caption" tone="muted">
              {[item.phone, item.email].filter(Boolean).join(' · ') || 'Sin datos de contacto'}
            </Text>
            {item.tags.length ? <Text variant="caption">{item.tags.map((x) => `#${x.name}`).join(' ')}</Text> : null}
          </Card>
        )}
      />
      {canWrite ? (
        <View style={{ position: 'absolute', right: t.spacing.lg, bottom: t.spacing.lg }}>
          <Button label="Nuevo contacto" icon="person-add-outline" onPress={() => router.push({ pathname: '/contacts/[id]', params: { id: 'new' } })} testID="contact-new" />
        </View>
      ) : null}
    </View>
  );
}
