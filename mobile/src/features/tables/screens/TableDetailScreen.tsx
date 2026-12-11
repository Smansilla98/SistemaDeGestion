import { useQuery } from '@tanstack/react-query';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { RefreshControl, ScrollView, View } from 'react-native';

import { formatDateTime } from '@/core/format/dates';
import { useBackendFeature, useFeature, usePermission } from '@/features/access/useCapabilities';
import { orderIsClosed } from '@/features/orders/api';
import { OrderCard } from '@/features/orders/components/OrderCard';
import { BottomSheet, Button, Card, ConfirmDialog, EmptyState, ListRow, PriceDisplay, QueryView, StatusIndicator, Text, useIsTablet, useTheme } from '@/ui';

import { TABLE_STATUS_LABEL, tablesApi } from '../api';
import { CuentaView } from '../components/CuentaView';
import { useTableActions, useTableDetail, useTables } from '../hooks';
import { TABLE_TONE } from '../status';

export function TableDetailScreen() {
  const t = useTheme();
  const router = useRouter();
  const isTablet = useIsTablet();
  const id = Number(useLocalSearchParams<{ id: string }>().id);
  const detail = useTableDetail(id);
  const actions = useTableActions();
  const canWrite = usePermission('tables.write');
  const canOrder = usePermission('orders.write');
  const canPayPerm = usePermission('tables.pay');
  const cashEnabled = useFeature('cash');
  const canPrint = useBackendFeature('print');
  const canPay = canPayPerm && cashEnabled;
  const [sheet, setSheet] = useState<'transfer' | 'cuenta' | 'cierre' | null>(null);
  const [confirmFree, setConfirmFree] = useState(false);
  const free = useTables(null, 'number');

  return (
    <>
      <Stack.Screen options={{ title: detail.data ? `Mesa ${detail.data.table.number}` : 'Mesa' }} />
      <ScrollView
        style={{ backgroundColor: t.colors.background }}
        contentContainerStyle={{ padding: isTablet ? t.spacing.xl : t.spacing.lg, gap: t.spacing.lg, maxWidth: 900, width: '100%', alignSelf: 'center' }}
        refreshControl={<RefreshControl refreshing={detail.isRefetching} onRefresh={() => void detail.refetch()} />}
      >
        <QueryView query={detail} loadingLabel="Cargando mesa…">
          {({ table, orders }) => {
            const active = orders.filter((o) => !orderIsClosed(o.status));
            const total = active.reduce((s, o) => s + o.total, 0);
            const busy = table.status === 'OCUPADA';
            return (
              <>
                <Card>
                  <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
                    <View style={{ gap: 4 }}>
                      <Text variant="title">Mesa {table.number}</Text>
                      <Text variant="caption" tone="muted">
                        {[table.sector, table.capacity ? `${table.capacity} lugares` : null, table.waiter ? `Atiende ${table.waiter}` : null].filter(Boolean).join(' · ')}
                      </Text>
                    </View>
                    <StatusIndicator label={TABLE_STATUS_LABEL[table.status]} tone={TABLE_TONE[table.status]} />
                  </View>
                  {busy ? (
                    <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
                      <Text variant="label" tone="muted">
                        Consumo actual
                      </Text>
                      <PriceDisplay cents={total} variant="title" />
                    </View>
                  ) : null}
                </Card>

                <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: t.spacing.sm }}>
                  {canOrder && table.status !== 'CERRADA' ? (
                    <Button
                      testID="table-new-order"
                      label="Nuevo pedido"
                      icon="add-circle-outline"
                      onPress={() => router.push({ pathname: '/orders/new', params: { tableId: String(table.id) } })}
                    />
                  ) : null}
                  {canWrite && (table.status === 'LIBRE' || table.status === 'RESERVADA') ? (
                    <Button testID="table-occupy" label="Ocupar" icon="enter-outline" variant="secondary" loading={actions.occupy.isPending} onPress={() => actions.occupy.mutate(table.id)} />
                  ) : null}
                  {busy && canPay ? (
                    <Button testID="table-pay" label="Cobrar" icon="cash-outline" onPress={() => router.push({ pathname: '/cash/pay/[tableId]', params: { tableId: String(table.id) } })} />
                  ) : null}
                  {busy ? <Button testID="table-cuenta" label="Ver cuenta" icon="document-text-outline" variant="secondary" onPress={() => setSheet('cuenta')} /> : null}
                  {busy && canWrite ? <Button testID="table-transfer" label="Transferir" icon="swap-horizontal-outline" variant="secondary" onPress={() => setSheet('transfer')} /> : null}
                  {canWrite && table.status === 'LIBRE' ? (
                    <Button label="Reservar" icon="bookmark-outline" variant="secondary" onPress={() => router.push({ pathname: '/tables/[id]/reserve', params: { id: String(table.id) } })} />
                  ) : null}
                  {canWrite && (busy || table.status === 'RESERVADA') ? (
                    <Button testID="table-free" label="Liberar" icon="exit-outline" variant="secondary" onPress={() => setConfirmFree(true)} />
                  ) : null}
                  <Button testID="table-cierre" label="Cierre de mesa" icon="receipt-outline" variant="ghost" onPress={() => setSheet('cierre')} />
                  {canWrite ? (
                    <Button label="Editar mesa" icon="create-outline" variant="ghost" onPress={() => router.push({ pathname: '/tables/[id]/edit', params: { id: String(table.id) } })} />
                  ) : null}
                </View>

                <Text variant="subtitle">Pedidos de la mesa</Text>
                {orders.length === 0 ? (
                  <EmptyState title="Sin pedidos" message={busy ? 'Cargá el primer pedido de la mesa.' : 'La mesa está libre.'} icon="receipt-outline" />
                ) : (
                  orders.map((o) => <OrderCard key={o.id} order={o} onPress={() => router.push({ pathname: '/orders/[id]', params: { id: String(o.id) } })} />)
                )}

                <ConfirmDialog
                  visible={confirmFree}
                  title={`Liberar mesa ${table.number}`}
                  message={active.length ? 'La mesa tiene pedidos sin cobrar. Si la liberás, quedan fuera de la mesa. ¿Seguro?' : '¿Liberar la mesa?'}
                  confirmLabel="Liberar"
                  destructive={active.length > 0}
                  loading={actions.free.isPending}
                  onCancel={() => setConfirmFree(false)}
                  onConfirm={() => actions.free.mutate(table.id, { onSettled: () => setConfirmFree(false) })}
                />
                <BottomSheet visible={sheet === 'transfer'} onClose={() => setSheet(null)} title={`Transferir mesa ${table.number} a…`}>
                  {(free.data ?? [])
                    .filter((x) => x.status === 'LIBRE' && x.id !== table.id)
                    .map((x) => (
                      <ListRow
                        key={x.id}
                        testID={`transfer-to-${x.id}`}
                        title={`Mesa ${x.number}`}
                        subtitle={[x.sector, x.capacity ? `${x.capacity} lugares` : null].filter(Boolean).join(' · ')}
                        onPress={() => actions.transfer.mutate({ id: table.id, target: x.id }, { onSuccess: () => setSheet(null) })}
                      />
                    ))}
                  {(free.data ?? []).every((x) => x.status !== 'LIBRE' || x.id === table.id) ? <Text tone="muted">No hay mesas libres.</Text> : null}
                </BottomSheet>
                <BottomSheet visible={sheet === 'cierre'} onClose={() => setSheet(null)} title={`Cierre · Mesa ${table.number}`}>
                  {sheet === 'cierre' ? <CierreView tableId={table.id} /> : null}
                </BottomSheet>
                <BottomSheet visible={sheet === 'cuenta'} onClose={() => setSheet(null)} title={`Cuenta · Mesa ${table.number}`}>
                  <CuentaView tableId={table.id} onPrint={canPrint ? () => actions.printCuenta.mutate(table.id) : undefined} printing={actions.printCuenta.isPending} />
                </BottomSheet>
              </>
            );
          }}
        </QueryView>
      </ScrollView>
    </>
  );
}

/** Últimos pedidos cerrados de la mesa con su total (paridad con la app vieja y la web). */
function CierreView({ tableId }: { tableId: number }) {
  const q = useQuery({ queryKey: ['tables', 'cierre', tableId], queryFn: () => tablesApi.cierre(tableId) });
  return (
    <QueryView query={q}>
      {(c) =>
        c.orders.length === 0 ? (
          <Text tone="muted">Todavía no hay pedidos cerrados en esta mesa.</Text>
        ) : (
          <View>
            {c.orders.map((o) => (
              <ListRow key={o.id} title={`${o.number} · ${o.items_count} ítems`} subtitle={o.closed_at ? formatDateTime(o.closed_at) : null} right={<PriceDisplay cents={o.total} />} />
            ))}
            <ListRow title="Total" right={<PriceDisplay cents={c.total} variant="subtitle" />} />
          </View>
        )
      }
    </QueryView>
  );
}
