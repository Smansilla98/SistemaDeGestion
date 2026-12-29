import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { RefreshControl, ScrollView, View } from 'react-native';

import { formatTime } from '@/core/format/dates';
import { type Cents, formatCents } from '@/core/format/money';
import { useFeature, usePermission } from '@/features/access/useCapabilities';
import { dashboardApi } from '@/features/dashboard/api';
import { useTables } from '@/features/tables/hooks';
import { useIdempotencyKey } from '@/services/api/idempotency';
import { qk } from '@/services/query/keys';
import { useApiMutation } from '@/services/query/useApiMutation';
import {
  BottomSheet,
  Button,
  Card,
  ChipGroup,
  EmptyState,
  Input,
  ListCard,
  ListRow,
  PageHeader,
  PriceDisplay,
  QueryView,
  Section,
  Select,
  Text,
  useIsTablet,
  useTheme,
} from '@/ui';

import { cashApi, type CashSession, paymentLabel } from '../api';
import { MoneyInput } from '../components/MoneyInput';
import { useCashSessionDetail, useCashSummary, usePaymentMethods, useRegisters } from '../hooks';

type MovementType = 'INGRESO' | 'EGRESO';

const MOVEMENTS_PREVIEW = 5;

/** Estado de la caja con punto de color: "Abierta · Caja 1 · desde las 09:12". */
function CashStatus({ session }: { session: CashSession | null }) {
  const t = useTheme();
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}>
      <View style={{ width: 8, height: 8, borderRadius: 4, backgroundColor: session ? t.colors.primary : t.colors.textMuted }} />
      <Text tone="muted" style={{ fontSize: 15 }}>
        {session ? `Abierta · ${session.register} · desde las ${formatTime(session.openedAt)}${session.user ? ` · ${session.user}` : ''}` : 'Cerrada'}
      </Text>
    </View>
  );
}

export function CashScreen() {
  const t = useTheme();
  const router = useRouter();
  const isTablet = useIsTablet();
  const canWrite = usePermission('cash.write');
  const canPayTables = usePermission('tables.pay');
  const quickSale = useFeature('quickSale');
  const hasDashboard = useFeature('dashboard');
  const [sessionId, setSessionId] = useState<number | null>(null);
  const summary = useCashSummary(sessionId);
  const tables = useTables(null, 'oldest');
  // Mismo cache que Inicio: solo para la línea "El día lleva…" (ADMIN/GERENTE).
  const dashboard = useQuery({ queryKey: ['dashboard'], queryFn: dashboardApi.show, enabled: hasDashboard });
  const [sheet, setSheet] = useState<MovementType | null>(null);
  const session = summary.data?.session ?? null;

  return (
    <ScrollView
      style={{ backgroundColor: t.colors.background }}
      contentContainerStyle={{ padding: isTablet ? t.spacing.xl : t.spacing.lg, gap: t.spacing.lg, maxWidth: 1000, width: '100%', alignSelf: 'center' }}
      refreshControl={<RefreshControl refreshing={summary.isRefetching} onRefresh={() => void summary.refetch()} />}
    >
      <PageHeader title="Caja" subtitle={summary.data ? <CashStatus session={session} /> : undefined} />
      <QueryView query={summary} loadingLabel="Cargando caja…">
        {(s) => {
          // Primero las que pidieron la cuenta.
          const toCharge = (tables.data ?? []).filter((x) => x.status === 'OCUPADA').sort((a, b) => Number(b.billRequestedAt !== null) - Number(a.billRequestedAt !== null));
          const day = dashboard.data?.management ? { total: dashboard.data.management.ventas_hoy, orders: dashboard.data.management.pedidos_cobrados_hoy } : null;
          return (
            <>
              {s.open_sessions.length > 1 ? (
                <ChipGroup
                  value={sessionId ?? s.session?.id ?? null}
                  onChange={setSessionId}
                  options={s.open_sessions.map((o) => ({ value: o.id as number | null, label: `${o.register}${o.user ? ` · ${o.user}` : ''}` }))}
                />
              ) : null}
              {!s.session ? (
                canWrite ? (
                  <OpenCash />
                ) : (
                  <EmptyState compact title="La caja está cerrada" message="Pedile a quien tenga permiso que la abra." />
                )
              ) : (
                <>
                  <Card style={{ padding: 20, gap: 2 }} accessibilityLabel={`Ventas de esta sesión: ${formatCents(s.sales_total)}`}>
                    <Text variant="label" tone="muted" style={{ fontWeight: '400' }}>
                      Ventas de esta sesión
                    </Text>
                    <PriceDisplay cents={s.sales_total} variant="display" />
                    <Text variant="label" tone="muted" style={{ fontWeight: '400', marginTop: 6 }}>
                      {s.payments_count} cobro{s.payments_count === 1 ? '' : 's'} · fondo inicial {formatCents(s.session.initialAmount)} · efectivo esperado{' '}
                      {formatCents(s.expected_by_method?.EFECTIVO ?? s.expected_amount)}
                    </Text>
                    {day ? (
                      <Text variant="label" tone="muted" style={{ fontWeight: '400' }}>
                        El día lleva {formatCents(day.total)} en {day.orders} pedido{day.orders === 1 ? '' : 's'} cobrado{day.orders === 1 ? '' : 's'}.
                      </Text>
                    ) : null}
                  </Card>

                  {canWrite ? (
                    <View style={{ gap: 10 }}>
                      <View style={{ flexDirection: 'row', gap: 10 }}>
                        <Button label="Ingreso" icon="arrow-down-outline" variant="secondary" size="lg" style={{ flex: 1 }} onPress={() => setSheet('INGRESO')} testID="cash-movement-in" />
                        <Button label="Egreso" icon="arrow-up-outline" variant="secondary" size="lg" style={{ flex: 1 }} onPress={() => setSheet('EGRESO')} testID="cash-movement" />
                      </View>
                      {quickSale ? <Button label="Venta rápida" icon="flash-outline" variant="secondary" size="lg" fullWidth onPress={() => router.push('/quick-sale')} testID="cash-quick-sale" /> : null}
                      <Button
                        label="Hacer arqueo y cerrar caja"
                        variant="strong"
                        size="lg"
                        fullWidth
                        onPress={() => router.push({ pathname: '/cash/close', params: { sessionId: String(s.session!.id) } })}
                        testID="cash-close"
                      />
                    </View>
                  ) : null}

                  {canPayTables && toCharge.length ? (
                    <Section title="Mesas por cobrar">
                      <ListCard>
                        {toCharge.map((x, i) => (
                          <ListRow
                            key={x.id}
                            inset
                            divider={i < toCharge.length - 1}
                            testID={`charge-table-${x.id}`}
                            title={`Mesa ${x.number}`}
                            subtitle={[x.billRequestedAt ? 'Pide la cuenta' : null, x.sector, x.waiter].filter(Boolean).join(' · ')}
                            onPress={() => router.push({ pathname: '/cash/pay/[tableId]', params: { tableId: String(x.id) } })}
                            right={
                              <Text tone="primary" style={{ fontWeight: '700', fontVariant: ['tabular-nums'] }}>
                                {x.openTotal ? `Cobrar ${formatCents(x.openTotal)}` : 'Cobrar'}
                              </Text>
                            }
                          />
                        ))}
                      </ListCard>
                    </Section>
                  ) : null}

                  {s.payment_breakdown && Object.keys(s.payment_breakdown).length ? (
                    <Section title="Por medio de pago">
                      <ListCard>
                        {Object.entries(s.payment_breakdown).map(([m, v], i, arr) => (
                          <ListRow key={m} inset divider={i < arr.length - 1} title={paymentLabel(m)} right={<PriceDisplay cents={v} variant="label" />} />
                        ))}
                      </ListCard>
                    </Section>
                  ) : null}

                  <Movements sessionId={s.session.id} onSeeAll={() => router.push({ pathname: '/cash/sessions/[id]', params: { id: String(s.session!.id) } })} />
                  {sheet ? <MovementSheet key={sheet} initialType={sheet} visible onClose={() => setSheet(null)} sessionId={s.session.id} /> : null}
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

/** Ingresos y egresos de la sesión (`GET cash/sessions/{id}`), con estado vacío claro. */
function Movements({ sessionId, onSeeAll }: { sessionId: number; onSeeAll: () => void }) {
  const detail = useCashSessionDetail(sessionId);
  const movements = detail.data?.movements ?? [];
  return (
    <Section title="Movimientos" actionLabel={movements.length ? 'Ver todo' : undefined} onAction={onSeeAll}>
      {detail.isPending && !detail.data ? (
        <Text tone="muted">Cargando movimientos…</Text>
      ) : movements.length === 0 ? (
        <EmptyState compact title="Sin movimientos en esta sesión" message="Los ingresos y egresos que cargues aparecen acá." testID="cash-movements-empty" />
      ) : (
        <ListCard>
          {movements.slice(0, MOVEMENTS_PREVIEW).map((m, i, arr) => (
            <ListRow
              key={m.id}
              inset
              divider={i < arr.length - 1}
              title={`${m.type === 'INGRESO' ? 'Ingreso' : 'Egreso'} · ${m.description ?? ''}`}
              subtitle={[m.payment_method ? paymentLabel(m.payment_method) : null, formatTime(m.created_at)].filter(Boolean).join(' · ')}
              right={<PriceDisplay cents={m.type === 'EGRESO' ? -m.amount : m.amount} variant="label" />}
            />
          ))}
        </ListCard>
      )}
    </Section>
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
    <Card style={{ padding: 20, gap: t.spacing.md }}>
      <View style={{ gap: t.spacing.xs }}>
        <Text variant="title">Abrir caja</Text>
        <Text tone="muted">Elegí la caja y contá el fondo inicial.</Text>
      </View>
      <Select label="Caja" value={reg} options={(registers.data ?? []).filter((r) => r.is_active !== false).map((r) => ({ value: r.id, label: r.name }))} onChange={setRegisterId} />
      <MoneyInput label="Fondo inicial" value={initial} onChange={setInitial} testID="cash-initial" />
      <Button label="Abrir caja" icon="lock-open-outline" size="lg" fullWidth disabled={reg == null || initial == null} loading={open.isPending} onPress={() => open.mutate(undefined)} testID="cash-open" />
    </Card>
  );
}

function MovementSheet({ visible, onClose, sessionId, initialType }: { visible: boolean; onClose: () => void; sessionId: number; initialType: MovementType }) {
  const methods = usePaymentMethods();
  const [type, setType] = useState<MovementType>(initialType);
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
    <BottomSheet visible={visible} onClose={onClose} title={type === 'INGRESO' ? 'Ingreso de caja' : 'Egreso de caja'}>
      <ChipGroup
        value={type}
        onChange={setType}
        options={[
          { value: 'EGRESO', label: 'Egreso (sale plata)' },
          { value: 'INGRESO', label: 'Ingreso (entra plata)' },
        ]}
      />
      <ChipGroup value={method} onChange={setMethod} options={(methods.data ?? [{ type: 'EFECTIVO', label: 'Efectivo' }]).map((m) => ({ value: m.type, label: m.label }))} />
      <MoneyInput label="Importe" value={amount} onChange={setAmount} testID="movement-amount" />
      <Input label="Detalle" value={description} onChangeText={setDescription} maxLength={255} placeholder="Hielo, cambio, proveedor…" testID="movement-description" />
      <Button label="Registrar" fullWidth disabled={!amount || !description.trim()} loading={save.isPending} onPress={() => save.mutate(undefined)} testID="movement-save" />
    </BottomSheet>
  );
}
