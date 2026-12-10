import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { FlatList, RefreshControl, View } from 'react-native';

import { formatDateTime } from '@/core/format/dates';
import { normalizeSearch } from '@/features/catalog/api';
import { usePermission } from '@/features/access/useCapabilities';
import { Badge, Button, Card, ChipGroup, EmptyState, QueryView, SearchBar, Text, useTheme } from '@/ui';

import { MovementSheet } from '../components/MovementSheet';
import { MozoInsumoSheet } from '../components/MozoInsumoSheet';
import { MOVEMENT_TYPES, type StockRow, stockApi } from '../api';

type Tab = 'stock' | 'movements' | 'insumos';

export function StockScreen() {
  const t = useTheme();
  const router = useRouter();
  const canRead = usePermission('stock.read');
  const canWrite = usePermission('stock.write');
  const canReset = usePermission('stock.reset');
  const canMozo = usePermission('stock_mozo.create');
  const [tab, setTab] = useState<Tab>(canRead ? 'stock' : 'insumos');
  const [search, setSearch] = useState('');
  const [filter, setFilter] = useState<'all' | 'low' | 'PRODUCT' | 'INSUMO'>('all');
  const [moving, setMoving] = useState<StockRow | 'new' | null>(null);
  const [mozoOpen, setMozoOpen] = useState(false);
  const stock = useQuery({ queryKey: ['stock', 'list'], queryFn: () => stockApi.list(), enabled: canRead });
  const movements = useQuery({ queryKey: ['stock', 'movements'], queryFn: () => stockApi.movements(), enabled: canRead && tab === 'movements' });
  const insumos = useQuery({ queryKey: ['stock', 'mozo-insumos'], queryFn: stockApi.mozoInsumos, enabled: tab === 'insumos' && (canMozo || canWrite) });

  const needle = normalizeSearch(search);
  const rows = (stock.data ?? []).filter(
    (r) => (!needle || normalizeSearch(r.name).includes(needle)) && (filter === 'all' || (filter === 'low' ? r.is_low_stock || r.current_stock <= 0 : r.type === filter)),
  );
  const lowCount = (stock.data ?? []).filter((r) => r.is_low_stock || r.current_stock <= 0).length;

  return (
    <View style={{ flex: 1, backgroundColor: t.colors.background }}>
      <View style={{ padding: t.spacing.md, gap: t.spacing.sm, maxWidth: 900, width: '100%', alignSelf: 'center' }}>
        <ChipGroup
          value={tab}
          onChange={setTab}
          options={[
            ...(canRead ? [{ value: 'stock' as Tab, label: 'Existencias' }, { value: 'movements' as Tab, label: 'Movimientos' }] : []),
            ...(canMozo || canWrite ? [{ value: 'insumos' as Tab, label: 'Insumos' }] : []),
          ]}
        />
        {tab === 'stock' ? (
          <>
            <SearchBar value={search} onChangeText={setSearch} placeholder="Buscar producto" />
            <ChipGroup
              value={filter}
              onChange={setFilter}
              options={[
                { value: 'all', label: 'Todos' },
                { value: 'low', label: 'Bajo mínimo', count: lowCount },
                { value: 'PRODUCT', label: 'Productos' },
                { value: 'INSUMO', label: 'Insumos' },
              ]}
            />
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: t.spacing.sm }}>
              {canWrite ? <Button label="Movimiento" icon="swap-vertical-outline" onPress={() => setMoving('new')} testID="stock-move" /> : null}
              {canWrite ? <Button label="Conteo" icon="clipboard-outline" variant="secondary" onPress={() => router.push('/stock/conteo')} /> : null}
              {canReset ? <Button label="Puesta a punto" icon="refresh-circle-outline" variant="ghost" onPress={() => router.push('/stock/reset')} /> : null}
            </View>
          </>
        ) : null}
      </View>
      {tab === 'stock' ? (
        <QueryView query={stock}>
          {() => (
            <FlatList
              data={rows}
              keyExtractor={(r) => String(r.id)}
              contentContainerStyle={{ paddingHorizontal: t.spacing.md, paddingBottom: t.spacing.xl, gap: t.spacing.sm, maxWidth: 900, width: '100%', alignSelf: 'center' }}
              refreshControl={<RefreshControl refreshing={stock.isRefetching} onRefresh={() => void stock.refetch()} />}
              ListEmptyComponent={<EmptyState title="Sin productos con control de stock" icon="cube-outline" />}
              renderItem={({ item }) => {
                const low = item.is_low_stock || item.current_stock <= 0;
                return (
                  <Card onPress={canWrite ? () => setMoving(item) : undefined} accessibilityLabel={`${item.name}: ${item.current_stock}${low ? ', bajo mínimo' : ''}`}>
                    <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
                      <View style={{ flex: 1 }}>
                        <Text variant="subtitle">{item.name}</Text>
                        <Text variant="caption" tone="muted">
                          {item.type === 'INSUMO' ? 'Insumo' : 'Producto'} · mínimo {item.stock_minimum}
                          {item.unit ? ` ${item.unit}` : ''}
                        </Text>
                      </View>
                      <Text variant="title" tone={low ? 'danger' : undefined}>
                        {item.current_stock}
                      </Text>
                      {low ? <Badge label={item.current_stock <= 0 ? 'Sin stock' : 'Bajo'} tone="danger" /> : null}
                    </View>
                  </Card>
                );
              }}
            />
          )}
        </QueryView>
      ) : tab === 'movements' ? (
        <QueryView query={movements}>
          {(list) => (
            <FlatList
              data={list}
              keyExtractor={(m) => String(m.id)}
              contentContainerStyle={{ paddingHorizontal: t.spacing.md, paddingBottom: t.spacing.xl, gap: t.spacing.sm, maxWidth: 900, width: '100%', alignSelf: 'center' }}
              refreshControl={<RefreshControl refreshing={movements.isRefetching} onRefresh={() => void movements.refetch()} />}
              ListEmptyComponent={<EmptyState title="Sin movimientos" icon="swap-vertical-outline" />}
              renderItem={({ item }) => (
                <Card>
                  <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
                    <Text variant="subtitle" style={{ flex: 1 }}>
                      {item.product}
                    </Text>
                    <Badge label={`${MOVEMENT_TYPES[item.type]?.split(' ')[0] ?? item.type} ${item.type === 'SALIDA' ? '−' : item.type === 'ENTRADA' ? '+' : ''}${item.quantity}`} tone={item.type === 'ENTRADA' ? 'success' : item.type === 'SALIDA' ? 'danger' : 'info'} />
                  </View>
                  <Text variant="caption" tone="muted">
                    {item.previous_stock ?? '?'} → {item.new_stock ?? '?'} · {item.user ?? ''} · {formatDateTime(item.created_at)}
                  </Text>
                  {item.reason ? <Text variant="caption">{item.reason}</Text> : null}
                  {item.purchase?.supplier ? <Text variant="caption">Proveedor: {item.purchase.supplier}{item.purchase.invoice_number ? ` · Fact. ${item.purchase.invoice_number}` : ''}</Text> : null}
                </Card>
              )}
            />
          )}
        </QueryView>
      ) : (
        <QueryView query={insumos}>
          {(list) => (
            <FlatList
              data={list}
              keyExtractor={(m) => String(m.id)}
              contentContainerStyle={{ paddingHorizontal: t.spacing.md, paddingBottom: t.spacing.xl, gap: t.spacing.sm, maxWidth: 900, width: '100%', alignSelf: 'center' }}
              ListHeaderComponent={<Button label="Registrar ingreso de insumo" icon="add" onPress={() => setMozoOpen(true)} testID="mozo-insumo" />}
              ListEmptyComponent={<EmptyState title="Sin insumos con control de stock" icon="cube-outline" />}
              renderItem={({ item }) => (
                <Card>
                  <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                    <Text variant="subtitle">{item.name}</Text>
                    <Text variant="subtitle">
                      {item.current_stock} {item.unit ?? ''}
                    </Text>
                  </View>
                </Card>
              )}
            />
          )}
        </QueryView>
      )}
      {moving ? <MovementSheet products={stock.data ?? []} initial={moving === 'new' ? null : moving} onClose={() => setMoving(null)} /> : null}
      {mozoOpen ? <MozoInsumoSheet insumos={insumos.data ?? []} onClose={() => setMozoOpen(false)} /> : null}
    </View>
  );
}
