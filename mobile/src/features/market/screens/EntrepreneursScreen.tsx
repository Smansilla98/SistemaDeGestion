import { useRouter } from 'expo-router';
import { useState } from 'react';
import { FlatList, RefreshControl, View } from 'react-native';

import { FeatureScreen } from '@/features/access/NoAccess';
import { Badge, Button, Card, ChipGroup, EmptyState, QueryView, Text, useTheme } from '@/ui';

import { useEntrepreneurs } from '../hooks';

/** Emprendedores del mercado (el rol EMPRENDEDOR sólo ve su ficha), con filtro por grupo. */
export function EntrepreneursScreen() {
  return (
    <FeatureScreen feature="market">
      <Entrepreneurs />
    </FeatureScreen>
  );
}

function Entrepreneurs() {
  const t = useTheme();
  const router = useRouter();
  const [group, setGroup] = useState<number | null>(null);
  const query = useEntrepreneurs(group);
  const rows = query.data?.entrepreneurs ?? [];
  const groups = query.data?.groups ?? [];

  return (
    <View style={{ flex: 1, backgroundColor: t.colors.background, padding: t.spacing.md }}>
      <FlatList
        data={rows}
        keyExtractor={(e) => String(e.id)}
        contentContainerStyle={{ gap: t.spacing.sm, paddingBottom: 96, maxWidth: 900, width: '100%', alignSelf: 'center' }}
        refreshControl={<RefreshControl refreshing={query.isRefetching} onRefresh={() => void query.refetch()} />}
        ListHeaderComponent={
          groups.length ? (
            <ChipGroup value={group} onChange={setGroup} options={[{ value: null as number | null, label: 'Todos' }, ...groups.map((g) => ({ value: g.id as number | null, label: g.name }))]} />
          ) : null
        }
        ListEmptyComponent={
          <QueryView query={query}>
            {(d) => (
              <EmptyState
                icon="storefront-outline"
                title="Sin emprendedores"
                message={group ? 'No hay emprendedores en este grupo.' : d.can.create ? 'Sumá el primero con "Nuevo emprendedor".' : undefined}
              />
            )}
          </QueryView>
        }
        renderItem={({ item }) => (
          <Card testID={`entrepreneur-${item.id}`} onPress={() => router.push({ pathname: '/market/entrepreneurs/[id]', params: { id: String(item.id) } })} accessibilityLabel={item.business_name}>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
              <Text variant="subtitle" style={{ flex: 1 }}>
                {item.business_name}
              </Text>
              {!item.is_active ? <Badge label="Inactivo" /> : null}
            </View>
            {item.description ? (
              <Text variant="caption" tone="muted" numberOfLines={2}>
                {item.description}
              </Text>
            ) : null}
            <Text variant="caption">
              {item.products_count ?? 0} productos{item.groups.length ? ` · ${item.groups.map((g) => g.name).join(', ')}` : ''}
            </Text>
          </Card>
        )}
      />
      {query.data?.can.create ? (
        <View style={{ position: 'absolute', right: t.spacing.lg, bottom: t.spacing.lg }}>
          <Button label="Nuevo emprendedor" icon="add" onPress={() => router.push({ pathname: '/market/entrepreneurs/[id]/edit', params: { id: 'new' } })} testID="entrepreneur-new" />
        </View>
      ) : null}
    </View>
  );
}
