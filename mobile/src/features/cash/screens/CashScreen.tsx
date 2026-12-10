import { useRouter } from 'expo-router';
import { useState } from 'react';
import { RefreshControl, ScrollView, View } from 'react-native';

import { formatDateTime } from '@/core/format/dates';
import type { Cents } from '@/core/format/money';
import { useFeature, usePermission } from '@/features/access/useCapabilities';
import { useTables } from '@/features/tables/hooks';
import { useIdempotencyKey } from '@/services/api/idempotency';
import { qk } from '@/services/query/keys';
import { useApiMutation } from '@/services/query/useApiMutation';
import { BottomSheet, Button, Card, ChipGroup, Input, ListRow, PriceDisplay, QueryView, Select, Text, useIsTablet, useTheme } from '@/ui';

import { cashApi, paymentLabel } from '../api';
import { MoneyInput } from '../components/MoneyInput';
import { useCashSummary, usePaymentMethods, useRegisters } from '../hooks';

export function CashScreen() {
  const t = useTheme();
  const router = useRouter();
  const isTablet = useIsTablet();
  const canWrite = usePermission('cash.write');
  const canPayTables = usePermission('tables.pay');
  const quickSale = useFeature('quickSale');
  const [sessionId, setSessionId] = useState<number | null>(null);
  const summary = useCashSummary(sessionId);
  const tables = useTables(null, 'oldest');
  const [sheet, setSheet] = useState(false);

  return (
    <ScrollView
      style={{ backgroundColor: t.colors.background }}
      contentContainerStyle={{ padding: isTablet ? t.spacing.xl : t.spacing.lg, gap: t.spacing.lg, maxWidth: 1000, width: '100%', alignSelf: 'center' }}
      refreshControl={<RefreshControl refreshing={summary.isRefetching} onRefresh={() => void summary.refetch()} />}
    >
      <QueryView query={summary} loadingLabel="Cargando caja…">
        {(s) => {
          const session = s.session;
          const toCharge = (tables.data ?? []).filter((x) => x.status === 'OCUPADA');
          return (
            <>
              {s.open_sessions.length > 1 ? (
                <ChipGroup value={sessionId ?? session?.id ?? null} onChange={setSessionId} options={s.open_sessions.map((o) => ({ value: o.id as number | null, label: `${o.register}${o.user ? ` · ${o.user}` : ''}` }))} />
              ) : null}
              {!session ? (
                canWrite ? <OpenCash /> : <Card><Text variant="subtitle">Caja cerrada</Text><Text tone="muted">Pedile a quien tenga permiso que abra la caja.</Text></Card>
              ) : (
                <>
                  <Card>
                    <View style={{ flexDirection: 'row', justifyContent: 'space-between', flexWrap: 'wrap', gap: t.spacing.sm }}>
                      <View>
                        <Text variant="title">{session.register}</Text>
                        <Text variant="caption" tone="muted">
                          Abierta {formatDateTime(session.openedAt)}
                          {session.user ? ` por ${session.user}` : ''}
                        </Text>
                      </View>
                      <View style={{ alignItems: 'flex-end' }}>
                        <Text variant="caption" tone="muted">Fondo inicial</Text>
                        <PriceDisplay cents={session.initialAmount} variant="subtitle" />
                      </View>
                    </View>
                  </Card>
                  <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: t.spacing.sm }}>
                    <Kpi label="Ventas" cents={s.sales_total} />
                    <Kpi label="Efectivo esperado" cents={s.expected_by_method?.EFECTIVO ?? s.expected_amount} />
                    <Kpi label="Cobros" value={String(s.payments_count)} />
                  </View>
                  {s.payment_breakdown && Object.keys(s.payment_breakdown).length ? (
                    <Card>
                      <Text variant="subtitle">Por medio de pago</Text>
                      {Object.entries(s.payment_breakdown).map(([m, v]) => (
                        <View key={m} style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                          <Text>{paymentLabel(m)}</Text>
                          <PriceDisplay cents={v} />
                        </View>
                      ))}
                    </Card>
                  ) : null}
                  <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: t.spacing.sm }}>
                    {canWrite && quickSale ? <Button label="Venta rápida" icon="flash-outline" onPress={() => router.push('/quick-sale')} testID="cash-quick-sale" /> : null}
                    {canWrite ? <Button label="Ingreso / egreso" icon="swap-vertical-outline" variant="secondary" onPress={() => setSheet(true)} testID="cash-movement" /> : null}
                    {canWrite ? (
                      <Button label="Cerrar caja" icon="lock-closed-outline" variant="secondary" onPress={() => router.push({ pathname: '/cash/close', params: { sessionId: String(session.id) } })} testID="cash-close" />
                    ) : null}
                    <Button label="Ver movimientos" icon="list-outline" variant="ghost" onPress={() => router.push({ pathname: '/cash/sessions/[id]', params: { id: String(session.id) } })} />
                  </View>
                  {canPayTables && toCharge.length ? (
                    <Card>
                      <Text variant="subtitle">Mesas por cobrar</Text>
                      {toCharge.map((x) => (
                        <ListRow
                          key={x.id}
                          testID={`charge-table-${x.id}`}
                          title={`Mesa ${x.number}`}
                          subtitle={[x.sector, x.waiter].filter(Boolean).join(' · ')}
                          onPress={() => router.push({ pathname: '/cash/pay/[tableId]', params: { tableId: String(x.id) } })}
                          right={<Text tone="primary">Cobrar</Text>}
                        />
                      ))}
                    </Card>
                  ) : null}
                  <MovementSheet visible={sheet} onClose={() => setSheet(false)} sessionId={session.id} />
                </>
              )}
              <Button label="Historial de cajas" icon="time-outline" variant="ghost" onPress={() => router.push('/cash/sessions')} />
            </>
          );
        }}
      </QueryView>
    </ScrollView>
  );
}

function Kpi({ label, cents, value }: { label: string; cents?: Cents; value?: string }) {
  const t = useTheme();
  return (
    <Card style={{ flexGrow: 1, minWidth: 150 }}>
      <Text variant="caption" tone="muted">
        {label}
      </Text>
      {cents != null ? <PriceDisplay cents={cents} variant="title" /> : <Text variant="title">{value}</Text>}
      <View style={{ height: t.spacing.xxs }} />
    </Card>
  );
}

function OpenCash() {
  const t = useTheme();
  const registers = useRegisters();
  const [registerId, setRegisterId] = useState<number | null>(null);
  const [initial, setInitial] = useState<Cents | null>(0);
  const key = useIdempotencyKey();
  const reg = registerId ?? registers.data?.find((r) => r.is_active !== false)?.id ?? null;
  const open = useApiMutation(() => cashApi.open(reg ?? 0, initial ?? 0, key.keyFor({ reg, initial })), {
    invalidate: [qk.cash],
    success: 'Caja abierta',
    onSuccess: () => key.reset(),
  });
  return (
    <Card>
      <Text variant="title">Caja cerrada</Text>
      <Text tone="muted">Elegí la caja y contá el fondo inicial.</Text>
      <Select label="Caja" value={reg} options={(registers.data ?? []).filter((r) => r.is_active !== false).map((r) => ({ value: r.id, label: r.name }))} onChange={setRegisterId} />
      <MoneyInput label="Fondo inicial" value={initial} onChange={setInitial} testID="cash-initial" />
      <View style={{ height: t.spacing.xs }} />
      <Button label="Abrir caja" icon="lock-open-outline" fullWidth disabled={reg == null || initial == null} loading={open.isPending} onPress={() => open.mutate(undefined)} testID="cash-open" />
    </Card>
  );
}

function MovementSheet({ visible, onClose, sessionId }: { visible: boolean; onClose: () => void; sessionId: number }) {
  const methods = usePaymentMethods();
  const [type, setType] = useState<'INGRESO' | 'EGRESO'>('EGRESO');
  const [method, setMethod] = useState('EFECTIVO');
  const [amount, setAmount] = useState<Cents | null>(null);
  const [description, setDescription] = useState('');
  const key = useIdempotencyKey();
  const save = useApiMutation(
    () => {
      const body = { type, amount: amount ?? 0, description, method, sessionId };
      return cashApi.movement(body, key.keyFor(body));
    },
    {
      invalidate: [qk.cash],
      success: 'Movimiento registrado',
      onSuccess: () => {
        key.reset();
        setAmount(null);
        setDescription('');
        onClose();
      },
    },
  );
  return (
    <BottomSheet visible={visible} onClose={onClose} title="Ingreso o egreso de caja">
      <ChipGroup value={type} onChange={setType} options={[{ value: 'EGRESO', label: 'Egreso (sale plata)' }, { value: 'INGRESO', label: 'Ingreso (entra plata)' }]} />
      <ChipGroup value={method} onChange={setMethod} options={(methods.data ?? [{ type: 'EFECTIVO', label: 'Efectivo' }]).map((m) => ({ value: m.type, label: m.label }))} />
      <MoneyInput label="Importe" value={amount} onChange={setAmount} testID="movement-amount" />
      <Input label="Detalle" value={description} onChangeText={setDescription} maxLength={255} placeholder="Hielo, cambio, proveedor…" testID="movement-description" />
      <Button label="Registrar" fullWidth disabled={!amount || !description.trim()} loading={save.isPending} onPress={() => save.mutate(undefined)} testID="movement-save" />
    </BottomSheet>
  );
}
