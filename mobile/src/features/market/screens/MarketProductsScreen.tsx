import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { FlatList, RefreshControl, View } from 'react-native';

import { FeatureScreen } from '@/features/access/NoAccess';
import { usePermission } from '@/features/access/useCapabilities';
import { Badge, Button, Card, Chip, EmptyState, Loader, PriceDisplay, QueryView, SearchBar, Select, Text, useTheme } from '@/ui';

import { fmtQty } from '../api';
import { useEntrepreneurs, useMarketProducts } from '../hooks';

/** Productos del mercado con stock, búsqueda, filtro por emprendedor y "stock bajo". */
export function MarketProductsScreen() {
  return (
    <FeatureScreen feature="market">
      <Products />
    </FeatureScreen>
  );
}

function Products() {
  const t = useTheme();
  const router = useRouter();
  const params = useLocalSearchParams<{ low?: string; entrepreneur?: string }>();
  const canCreate = usePermission('market.create');
  const [q, setQ] = useState('');
  const [low, setLow] = useState(params.low === '1');
  const [entId, setEntId] = useState<number | null>(params.entrepreneur ? Number(params.entrepreneur) : null);
  const ents = useEntrepreneurs();
  const query = useMarketProducts(q.trim(), low, entId);
  const rows = query.data?.pages.flatMap((p) => p.data) ?? [];
  const showEntFilter = (ents.data?.entrepreneurs.length ?? 0) > 1;

  return (
    <View style={{ flex: 1, backgroundColor: t.colors.background, padding: t.spacing.md }}>
      <FlatList
        data={rows}
        keyExtractor={(p) => String(p.id)}
        contentContainerStyle={{ gap: t.spacing.sm, paddingBottom: 96, maxWidth: 900, width: '100%', alignSelf: 'center' }}
        onEndReached={() => query.hasNextPage && !query.isFetchingNextPage && void query.fetchNextPage()}
        refreshControl={<RefreshControl refreshing={query.isRefetching} onRefresh={() => void query.refetch()} />}
        ListHeaderComponent={
          <View style={{ gap: t.spacing.sm }}>
            <SearchBar value={q} onChangeText={setQ} placeholder="Buscar producto" accessibilityLabel="Buscar productos del mercado" />
            {showEntFilter ? (
              <Select
                label="Emprendedor"
                value={entId ?? 0}
                options={[{ value: 0, label: 'Todos' }, ...(ents.data?.entrepreneurs ?? []).map((e) => ({ value: e.id, label: e.business_name }))]}
                onChange={(v) => setEntId(v === 0 ? null : v)}
              />
            ) : null}
            <View style={{ flexDirection: 'row' }}>
              <Chip label="Stock bajo" icon="alert-circle-outline" selected={low} onPress={() => setLow((v) => !v)} testID="products-low" />
            </View>
          </View>
        }
        ListEmptyComponent={
          <QueryView query={query}>
            {() => (
              <EmptyState
                icon="cube-outline"
                title={low ? 'Ningún producto con stock bajo' : 'Sin productos'}
                message={q ? 'Probá con otra búsqueda.' : canCreate && !low ? 'Cargá el primero con "Nuevo producto".' : undefined}
              />
            )}
          </QueryView>
        }
        ListFooterComponent={query.isFetchingNextPage ? <Loader /> : null}
        renderItem={({ item }) => (
          <Card
            testID={`market-product-${item.id}`}
            onPress={() => router.push({ pathname: '/market/products/[id]', params: { id: String(item.id) } })}
            accessibilityLabel={`${item.name}, stock ${fmtQty(item.stock_quantity)} ${item.unit}`}
          >
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
              <Text variant="subtitle" style={{ flex: 1 }}>
                {item.name}
              </Text>
              <PriceDisplay cents={item.price_cents} />
            </View>
            <Text variant="caption" tone="muted">
              {[item.entrepreneur?.business_name, item.category].filter(Boolean).join(' · ') || 'Sin emprendedor'}
            </Text>
            <View style={{ flexDirection: 'row', gap: t.spacing.sm, alignItems: 'center' }}>
              <Text>
                Stock: {fmtQty(item.stock_quantity)} {item.unit}
              </Text>
              {item.is_low ? <Badge label="Stock bajo" tone="warning" /> : null}
              {!item.is_active ? <Badge label="Inactivo" /> : null}
            </View>
          </Card>
        )}
      />
      {canCreate ? (
        <View style={{ position: 'absolute', right: t.spacing.lg, bottom: t.spacing.lg }}>
          <Button label="Nuevo producto" icon="add" onPress={() => router.push({ pathname: '/market/products/[id]', params: { id: 'new' } })} testID="market-product-new" />
        </View>
      ) : null}
    </View>
  );
}
