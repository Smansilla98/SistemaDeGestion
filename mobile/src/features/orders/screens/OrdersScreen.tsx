import { useRouter } from 'expo-router';
import { useState } from 'react';
import { FlatList, RefreshControl, ScrollView, View } from 'react-native';

import { formatTime } from '@/core/format/dates';
import { usePermission } from '@/features/access/useCapabilities';
import { canTakeOrders } from '@/features/auth/roles';
import { useSessionStore } from '@/features/auth/store/sessionStore';
import { Button, Card, CardHeader, ChipGroup, EmptyState, ListRow, PageHeader, PriceDisplay, QueryView, Text, useIsTablet, useTheme } from '@/ui';

import type { Order, OrderStatus } from '../api';
import { OrderCard, orderPlace } from '../components/OrderCard';
import { OrderQuickActions } from '../components/OrderQuickActions';
import { useClosedToday, useOpenOrders, useOrders } from '../hooks';
import { openOrders } from '../selectors';

type Filter = 'today' | 'all' | OrderStatus;

const FILTERS: { value: Filter; label: string }[] = [
  { value: 'today', label: 'Hoy' },
  { value: 'all', label: 'Todos' },
  { value: 'ABIERTO', label: 'Abiertos' },
  { value: 'ENVIADO', label: 'Enviados' },
  { value: 'EN_PREPARACION', label: 'En preparación' },
  { value: 'LISTO', label: 'Listos' },
  { value: 'ENTREGADO', label: 'Entregados' },
  { value: 'CERRADO', label: 'Cerrados' },
  { value: 'CANCELADO', label: 'Anulados' },
];

const COLLAPSED_CLOSED = 5;

/**
 * Pedidos: por defecto "Hoy" (abiertos con acciones + cobrados del día), con filtros por estado
 * para buscar el resto. "Hoy" pide al servidor los abiertos y los cobrados del día por separado.
 */
export function OrdersScreen() {
  const t = useTheme();
  const router = useRouter();
  const isTablet = useIsTablet();
  const canWrite = usePermission('orders.write');
  const canTake = canTakeOrders(useSessionStore((s) => s.user?.role));
  const [filter, setFilter] = useState<Filter>('today');
  const status = filter === 'today' || filter === 'all' ? null : filter;
  const orders = useOrders(status, filter !== 'today');
  const openQ = useOpenOrders(filter === 'today');
  const closedQ = useClosedToday(filter === 'today');
  const pad = isTablet ? t.spacing.xl : t.spacing.lg;
  const open = (o: Order) => router.push({ pathname: '/orders/[id]', params: { id: String(o.id) } });

  const header = (summary?: string) => (
    <View style={{ gap: t.spacing.md, paddingBottom: t.spacing.sm }}>
      <PageHeader
        title="Pedidos"
        subtitle={summary}
        action={canWrite && canTake ? <Button testID="orders-new" label="Nuevo" icon="add" variant="positive" accessibilityHint="Nuevo pedido" onPress={() => router.push('/orders/new')} /> : undefined}
      />
      <ChipGroup testIDPrefix="orders-filter" value={filter} onChange={setFilter} options={FILTERS} />
    </View>
  );

  return (
    <View style={{ flex: 1, backgroundColor: t.colors.screen }}>
      {filter === 'today' ? (
        <ScrollView
          contentContainerStyle={{ padding: pad, gap: 16, maxWidth: 1000, width: '100%', alignSelf: 'center' }}
          refreshControl={<RefreshControl refreshing={openQ.isRefetching || closedQ.isRefetching} onRefresh={() => void Promise.all([openQ.refetch(), closedQ.refetch()])} />}
        >
          <QueryView query={openQ} loadingLabel="Cargando pedidos…">
            {({ data, meta }) => {
              const active = openOrders(data);
              const done = closedQ.data?.data ?? [];
              const doneTotal = closedQ.data?.meta?.total ?? done.length;
              const shown = done.slice(0, COLLAPSED_CLOSED);
              return (
                <>
                  {header(`${active.length} en curso · ${doneTotal} cobrado${doneTotal === 1 ? '' : 's'} hoy`)}
                  <Card style={{ gap: t.spacing.md }}>
                    <CardHeader icon="receipt-outline" tone="amber" title={`En curso ahora (${active.length})`} />
                    {active.length ? (
                      <View style={{ gap: t.spacing.md }}>
                        {active.map((o) => (
                          <OrderCard key={o.id} order={o} onPress={() => open(o)} footer={<OrderQuickActions order={o} comanda="print" />} />
                        ))}
                      </View>
                    ) : (
                      <EmptyState compact title="No hay pedidos abiertos" message="Los pedidos que se carguen aparecen acá." />
                    )}
                  </Card>
                  <Card style={{ gap: t.spacing.sm }}>
                    <CardHeader icon="checkmark-circle-outline" tone="emerald" title={`Cobrados hoy (${doneTotal})`} />
                    {done.length ? (
                      <View testID="orders-closed-today">
                        {shown.map((o, i) => (
                          <ListRow
                            key={o.id}
                            divider={i < shown.length - 1 || doneTotal > COLLAPSED_CLOSED}
                            title={orderPlace(o)}
                            subtitle={`${o.number} · ${formatTime(o.closedAt ?? o.createdAt)}`}
                            right={<PriceDisplay cents={o.total} variant="label" />}
                            onPress={() => open(o)}
                          />
                        ))}
                        {doneTotal > COLLAPSED_CLOSED ? (
                          <ListRow title={`Ver los ${doneTotal} cobrados`} onPress={() => setFilter('CERRADO')} testID="orders-see-closed" />
                        ) : null}
                      </View>
                    ) : (
                      <EmptyState compact title="Todavía no se cobró ningún pedido hoy" />
                    )}
                  </Card>
                  {meta && meta.total > data.length ? (
                    <Text variant="caption" tone="muted" align="center">
                      Se muestran {data.length} de {meta.total} pedidos abiertos. Usá los filtros para ver el resto.
                    </Text>
                  ) : null}
                </>
              );
            }}
          </QueryView>
        </ScrollView>
      ) : (
        <QueryView query={orders} loadingLabel="Cargando pedidos…">
          {({ data }) => (
            <FlatList
              key={isTablet ? 2 : 1}
              data={data}
              numColumns={isTablet ? 2 : 1}
              keyExtractor={(o) => String(o.id)}
              columnWrapperStyle={isTablet ? { gap: t.spacing.md } : undefined}
              contentContainerStyle={{ padding: pad, gap: t.spacing.md, paddingBottom: t.spacing.xxl }}
              refreshControl={<RefreshControl refreshing={orders.isRefetching} onRefresh={() => void orders.refetch()} />}
              ListHeaderComponent={header()}
              ListEmptyComponent={<EmptyState title="No hay pedidos" message={status ? 'Ninguno en este estado.' : 'Todavía no se cargaron pedidos.'} icon="receipt-outline" />}
              renderItem={({ item }) => (
                <View style={{ flex: 1 }}>
                  <OrderCard order={item} onPress={() => open(item)} footer={<OrderQuickActions order={item} comanda="print" />} />
                </View>
              )}
            />
          )}
        </QueryView>
      )}
    </View>
  );
}
