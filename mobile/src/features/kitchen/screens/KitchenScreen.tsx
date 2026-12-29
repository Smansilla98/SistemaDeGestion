import { activateKeepAwakeAsync, deactivateKeepAwake } from 'expo-keep-awake';
import { useEffect, useMemo, useState } from 'react';
import { RefreshControl, ScrollView, Switch, View } from 'react-native';

import { minutesSince, parseApiDate } from '@/core/format/dates';
import { usePermission } from '@/features/access/useCapabilities';
import { ordersApi } from '@/features/orders/api';
import { qk } from '@/services/query/keys';
import { useApiMutation } from '@/services/query/useApiMutation';
import { ChipGroup, EmptyState, QueryView, Text, useIsTablet, useTheme, Surface } from '@/ui';

import { KITCHEN_COLUMN_LABEL, KITCHEN_COLUMNS, type KitchenColumn, type KitchenOrder } from '../api';
import { KitchenTicket } from '../components/KitchenTicket';
import { useItemStatus, useKitchenBoard, useNewOrderAlert, useServerClock } from '../hooks';

const KEEP_AWAKE_TAG = 'kitchen-board';

export function KitchenScreen() {
  const t = useTheme();
  const isTablet = useIsTablet();
  const board = useKitchenBoard();
  const items = useItemStatus();
  const canDeliver = usePermission('orders.write');
  const deliver = useApiMutation((id: number) => ordersApi.transition(id, 'ENTREGADO'), { invalidate: [qk.kitchen, qk.orders, qk.tables], success: 'Pedido entregado' });
  const [column, setColumn] = useState<KitchenColumn>('ENVIADO');
  const [sector, setSector] = useState<string | null>(null);
  const [awake, setAwake] = useState(true);
  const [alerts, setAlerts] = useState(true);
  useNewOrderAlert(board.data, alerts);
  const now = useServerClock(board.data?.server_time, board.dataUpdatedAt);

  useEffect(() => {
    if (!awake) return;
    void activateKeepAwakeAsync(KEEP_AWAKE_TAG);
    return () => void deactivateKeepAwake(KEEP_AWAKE_TAG);
  }, [awake]);

  const sectors = useMemo(() => [...new Set((board.data?.orders ?? []).map((o) => o.sector).filter((s): s is string => !!s))], [board.data]);
  const orders = (board.data?.orders ?? []).filter((o) => sector == null || o.sector === sector);
  const byColumn = (c: KitchenColumn) =>
    orders.filter((o) => o.status === c).sort((a, b) => (parseApiDate(a.sentAt)?.getTime() ?? 0) - (parseApiDate(b.sentAt)?.getTime() ?? 0));

  const ticket = (o: KitchenOrder) => (
    <KitchenTicket
      key={o.id}
      order={o}
      minutes={minutesSince(o.sentAt, now)}
      canDeliver={canDeliver}
      busy={items.isPending || deliver.isPending}
      onItem={(i, next) => items.mutate([{ itemId: i.id, status: next }])}
      onTake={() => items.mutate(o.items.filter((i) => i.status !== 'LISTO' && i.status !== 'ENTREGADO').slice(0, 1).map((i) => ({ itemId: i.id, status: 'EN_PREPARACION' as const })))}
      onAllReady={() => items.mutate(o.items.filter((i) => i.status !== 'LISTO' && i.status !== 'ENTREGADO').map((i) => ({ itemId: i.id, status: 'LISTO' as const })))}
      onDeliver={() => deliver.mutate(o.id)}
    />
  );

  const controls = (
    <View style={{ gap: t.spacing.sm }}>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: t.spacing.lg, alignItems: 'center' }}>
        <Toggle label="Pantalla siempre encendida" value={awake} onChange={setAwake} />
        <Toggle label="Aviso de comandas nuevas" value={alerts} onChange={setAlerts} />
      </View>
      {sectors.length > 1 ? <ChipGroup value={sector} onChange={setSector} options={[{ value: null, label: 'Todos los sectores' }, ...sectors.map((s) => ({ value: s as string | null, label: s }))]} /> : null}
      {!isTablet ? (
        <ChipGroup
          testIDPrefix="kitchen-col"
          value={column}
          onChange={setColumn}
          options={KITCHEN_COLUMNS.map((c) => ({ value: c, label: KITCHEN_COLUMN_LABEL[c], count: byColumn(c).length }))}
        />
      ) : null}
    </View>
  );

  return (
    <QueryView query={board} loadingLabel="Cargando comandas…">
      {() =>
        isTablet ? (
          <View style={{ flex: 1, backgroundColor: t.colors.screen, padding: t.spacing.lg, gap: t.spacing.md }}>
            {controls}
            <View style={{ flex: 1, flexDirection: 'row', gap: t.spacing.md }}>
              {KITCHEN_COLUMNS.map((c) => (
                <View key={c} style={{ flex: 1, backgroundColor: t.colors.surfaceAlt, borderRadius: t.radius.lg, padding: t.spacing.sm }}>
                  <Surface>
                  <Text variant="subtitle" style={{ padding: t.spacing.xs }}>
                    {KITCHEN_COLUMN_LABEL[c]} · {byColumn(c).length}
                  </Text>
                  <ScrollView contentContainerStyle={{ gap: t.spacing.sm, paddingBottom: t.spacing.xl }} refreshControl={<RefreshControl refreshing={board.isRefetching} onRefresh={() => void board.refetch()} />}>
                    {byColumn(c).map(ticket)}
                    {byColumn(c).length === 0 ? <Text tone="muted" style={{ padding: t.spacing.sm }}>Sin comandas.</Text> : null}
                  </ScrollView>
                  </Surface>
                </View>
              ))}
            </View>
          </View>
        ) : (
          <ScrollView
            style={{ backgroundColor: t.colors.screen }}
            contentContainerStyle={{ padding: t.spacing.md, gap: t.spacing.md }}
            refreshControl={<RefreshControl refreshing={board.isRefetching} onRefresh={() => void board.refetch()} />}
          >
            {controls}
            {byColumn(column).map(ticket)}
            {byColumn(column).length === 0 ? <EmptyState title="Sin comandas" message={`No hay pedidos en "${KITCHEN_COLUMN_LABEL[column]}".`} icon="flame-outline" /> : null}
          </ScrollView>
        )
      }
    </QueryView>
  );
}

function Toggle({ label, value, onChange }: { label: string; value: boolean; onChange: (v: boolean) => void }) {
  const t = useTheme();
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
      <Switch value={value} onValueChange={onChange} accessibilityLabel={label} trackColor={{ true: t.colors.primary, false: t.colors.border }} />
      <Text variant="label">{label}</Text>
    </View>
  );
}
