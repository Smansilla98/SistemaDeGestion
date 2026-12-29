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

import { cashApi, paymentLabel } from '../api';
import { MoneyInput } from '../components/MoneyInput';
import { useCashSessionDetail, useCashSummary, usePaymentMethods, useRegisters } from '../hooks';

type MovementType = 'INGRESO' | 'EGRESO';

const MOVEMENTS_PREVIEW = 5;

/** Pastilla de estado a la derecha del título. */
function CashStatus({ open }: { open: boolean }) {
  const t = useTheme();
  return (
    <View style={{ borderRadius: t.radius.pill, paddingHorizontal: 12, paddingVertical: 5, backgroundColor: open ? t.colors.success : 'rgba(15,23,42,0.45)' }}>
      <Text style={{ color: '#ffffff', fontSize: 12, fontWeight: '700' }}>{open ? '• Caja abierta' : 'Caja cerrada'}</Text>
    </View>
  );
}

/** Cifra principal centrada y bloques grises con el resto de los montos. */
function CashSummaryCard({ headline, stats }: { headline: { label: string; cents: Cents; note: string }; stats: { label: string; cents: Cents }[] }) {
  const t = useTheme();
  return (
    <Card style={{ padding: 20, gap: t.spacing.lg }} testID="cash-summary">
      <View style={{ alignItems: 'center', gap: 4, paddingBottom: t.spacing.md, borderBottomWidth: 1, borderBottomColor: t.colors.divider }}>
        <Text variant="overline" tone="muted" style={{ fontSize: 12 }}>
          {headline.label}
        </Text>
        <PriceDisplay cents={headline.cents} variant="display" />
        <Text variant="label" tone="success" align="center">
          {headline.note}
        </Text>
      </View>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 12 }}>
        {stats.map((x) => (
          <View key={x.label} style={{ flexGrow: 1, flexBasis: '44%', alignItems: 'center', gap: 4, padding: 12, borderRadius: t.radius.lg, backgroundColor: t.colors.surfaceAlt }}>
            <Text variant="overline" tone="muted" align="center">
              {x.label}
            </Text>
            <PriceDisplay cents={x.cents} variant="title" />
          </View>
        ))}
      </View>
    </Card>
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
      style={{ backgroundColor: t.colors.screen }}
      contentContainerStyle={{ padding: isTablet ? t.spacing.xl : t.spacing.lg, gap: t.spacing.lg, maxWidth: 1000, width: '100%', alignSelf: 'center' }}
      refreshControl={<RefreshControl refreshing={summary.isRefetching} onRefresh={() => void summary.refetch()} />}
    >
      <PageHeader
        title="Caja"
        subtitle={summary.data ? (session ? `${session.register} · desde las ${formatTime(session.openedAt)}${session.user ? ` · ${session.user}` : ''}` : 'Sin sesión abierta') : undefined}
        action={summary.data ? <CashStatus open={!!session} /> : undefined}
      />
      <QueryView query={summary} loadingLabel="Cargando caja…">
        {(s) => {
          // Primero las que pidieron la cuenta.
          const toCharge = (tables.data ?? []).filter((x) => x.status === 'OCUPADA').sort((a, b) => Number(b.billRequestedAt !== null) - Number(a.billRequestedAt !== null));
          const day = dashboard.data?.management ? { total: dashboard.data.management.ventas_hoy, orders: dashboard.data.management.pedidos_cobrados_hoy, average: dashboard.data.management.ticket_promedio_hoy } : null;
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
                  <CashSummaryCard
                    headline={
                      day
                        ? { label: 'Vendido hoy', cents: day.total, note: `${day.orders} pedido${day.orders === 1 ? '' : 's'} cobrado${day.orders === 1 ? '' : 's'} hasta las ${formatTime(new Date(dashboard.dataUpdatedAt))}` }
                        : { label: 'Ventas de esta sesión', cents: s.sales_total, note: `${s.payments_count} cobro${s.payments_count === 1 ? '' : 's'}` }
                    }
                    stats={[
                      ...(day
                        ? [
                            { label: 'Ventas de sesión', cents: s.sales_total },
                            { label: 'Ticket promedio', cents: day.average },
                          ]
                        : []),
                      { label: 'Fondo inicial', cents: s.session.initialAmount },
                      { label: 'Efectivo esperado', cents: s.expected_by_method?.EFECTIVO ?? s.expected_amount },
                    ]}
                  />

                  {canWrite ? (
                    <View style={{ gap: 10 }}>
                      <View style={{ flexDirection: 'row', gap: 10 }}>
                        <Button label="Ingreso" icon="arrow-down-outline" variant="secondary" size="lg" style={{ flex: 1 }} onPress={() => setSheet('INGRESO')} testID="cash-movement-in" />
                        <Button label="Egreso" icon="arrow-up-outline" variant="secondary" size="lg" style={{ flex: 1 }} onPress={() => setSheet('EGRESO')} testID="cash-movement" />
                      </View>
                      {quickSale ? <Button label="Venta rápida" icon="flash-outline" variant="secondary" size="lg" fullWidth onPress={() => router.push('/quick-sale')} testID="cash-quick-sale" /> : null}
                      <Button
                        label="Hacer arqueo y cerrar caja"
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
