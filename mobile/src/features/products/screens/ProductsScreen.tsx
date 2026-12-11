import { useInfiniteQuery, useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { FlatList, RefreshControl, Switch, View } from 'react-native';

import { catalogApi } from '@/features/catalog/api';
import { useFeatureContext, usePermission } from '@/features/access/useCapabilities';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Badge, Button, Card, ChipGroup, EmptyState, Loader, PriceDisplay, QueryView, SearchBar, Text, useTheme } from '@/ui';

import { productsApi } from '../api';

export function ProductsScreen() {
  const t = useTheme();
  const router = useRouter();
  const canWrite = usePermission('products.write');
  const role = useFeatureContext()?.user.role;
  const canPricing = role === 'ADMIN' || role === 'SUPERADMIN';
  const [search, setSearch] = useState('');
  const [type, setType] = useState<string | null>('PRODUCT');
  const [categoryId, setCategoryId] = useState<number | null>(null);
  const categories = useQuery({ queryKey: ['catalog', 'categories'], queryFn: catalogApi.categories });
  const list = useInfiniteQuery({
    queryKey: ['products', 'admin', search.trim(), type, categoryId],
    queryFn: ({ pageParam }) => productsApi.list({ search: search.trim(), type, categoryId, page: pageParam }),
    initialPageParam: 1,
    getNextPageParam: (last) => (last.meta && last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined),
  });
  const toggle = useApiMutation((v: { id: number; active: boolean }) => productsApi.setActive(v.id, v.active), { invalidate: [['products'], ['catalog']] });
  const rows = list.data?.pages.flatMap((p) => p.data) ?? [];

  return (
    <View style={{ flex: 1, backgroundColor: t.colors.background }}>
      <FlatList
        data={rows}
        keyExtractor={(p) => String(p.id)}
        contentContainerStyle={{ padding: t.spacing.md, gap: t.spacing.sm, paddingBottom: 96, maxWidth: 900, width: '100%', alignSelf: 'center' }}
        onEndReached={() => list.hasNextPage && !list.isFetchingNextPage && void list.fetchNextPage()}
        refreshControl={<RefreshControl refreshing={list.isRefetching} onRefresh={() => void list.refetch()} />}
        ListHeaderComponent={
          <View style={{ gap: t.spacing.sm }}>
            <SearchBar value={search} onChangeText={setSearch} placeholder="Buscar producto" />
            <ChipGroup value={type} onChange={setType} options={[{ value: 'PRODUCT', label: 'A la venta' }, { value: 'INSUMO', label: 'Insumos' }, { value: null, label: 'Todos' }]} />
            {categories.data?.length ? (
              <ChipGroup value={categoryId} onChange={setCategoryId} options={[{ value: null, label: 'Todas' }, ...categories.data.map((c) => ({ value: c.id as number | null, label: c.name }))]} />
            ) : null}
            {canPricing ? <Button label="Precios masivos" icon="calculator-outline" variant="secondary" onPress={() => router.push('/products/pricing')} /> : null}
          </View>
        }
        ListEmptyComponent={<QueryView query={list}>{() => <EmptyState title="Sin productos" icon="pricetags-outline" />}</QueryView>}
        ListFooterComponent={list.isFetchingNextPage ? <Loader /> : null}
        renderItem={({ item }) => (
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
            <View style={{ flex: 1 }}>
              <Card onPress={() => router.push({ pathname: '/products/[id]', params: { id: String(item.id) } })} accessibilityLabel={`${item.name}${item.isActive ? '' : ', inactivo'}`}>
                <Text variant="subtitle" tone={item.isActive ? undefined : 'muted'}>
                  {item.name}
                </Text>
                <View style={{ flexDirection: 'row', gap: t.spacing.xs, flexWrap: 'wrap' }}>
                  {item.type === 'INSUMO' ? <Badge label={`Insumo${item.unit ? ` · ${item.unit}` : ''}`} /> : <PriceDisplay cents={item.price} />}
                  {item.variants.length ? <Badge label={`${item.variants.length} variantes/extras`} tone="info" /> : null}
                  {!item.isActive ? <Badge label="Inactivo" tone="warning" /> : null}
                </View>
              </Card>
            </View>
            {canWrite ? <Switch value={item.isActive} onValueChange={(v) => toggle.mutate({ id: item.id, active: v })} accessibilityLabel={`${item.name} activo`} /> : null}
          </View>
        )}
      />
      {canWrite ? (
        <View style={{ position: 'absolute', right: t.spacing.lg, bottom: t.spacing.lg }}>
          <Button label="Nuevo producto" icon="add" onPress={() => router.push({ pathname: '/products/[id]', params: { id: 'new' } })} testID="product-new" />
        </View>
      ) : null}
    </View>
  );
}
