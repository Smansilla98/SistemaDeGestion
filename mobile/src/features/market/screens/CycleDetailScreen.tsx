import { useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Alert, Linking, RefreshControl, ScrollView, View } from 'react-native';

import { formatDateTime } from '@/core/format/dates';
import { centsToInput, formatCents } from '@/core/format/money';
import { FeatureScreen } from '@/features/access/NoAccess';
import { isApiError } from '@/services/api/errors';
import { useIdempotencyKey } from '@/services/api/idempotency';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Badge, BottomSheet, Button, Card, ChipGroup, EmptyState, Input, ListRow, PriceDisplay, QueryView, Select, Text, useTheme } from '@/ui';

import { CYCLE_STATUSES, type CycleDetail, type CycleOrder, type CycleOrderInput, type CycleStatus, fmtDate, fmtQty, marketApi, parseQty, priceForApi } from '../api';
import { mk, useCycle } from '../hooks';
import { CYCLE_TONE } from './CyclesScreen';

const ORDER_TONE = { PENDIENTE: 'warning', ENTREGADO: 'success', CANCELADO: 'neutral' } as const;

/** Ciclo de pedidos: estado, pedidos (alta, entrega con cobro, cancelación) y consolidado por producto. */
export function CycleDetailScreen() {
  return (
    <FeatureScreen feature="market">
      <Detail />
    </FeatureScreen>
  );
}

function Detail() {
  const t = useTheme();
  const id = Number(useLocalSearchParams<{ id: string }>().id);
  const query = useCycle(id);
  const [tab, setTab] = useState<'orders' | 'consolidated'>('orders');
  const [ordering, setOrdering] = useState(false);
  const [delivering, setDelivering] = useState<CycleOrder | null>(null);
  const status = useApiMutation((s: CycleStatus) => marketApi.cycleStatus(id, s), { invalidate: [mk.all], success: (r) => r.message ?? 'Estado actualizado' });
  const cancel = useApiMutation((orderId: number) => marketApi.cancelOrder(id, orderId), { invalidate: [mk.all], success: 'Pedido cancelado' });

  const changeStatus = (c: CycleDetail, s: CycleStatus) => {
    if (s === c.status) return;
    Alert.alert('Cambiar estado', `¿Pasar el ciclo a «${CYCLE_STATUSES[s]}»?${s !== 'ABIERTO' ? ' Deja de tomar pedidos.' : ''}`, [
      { text: 'Cancelar', style: 'cancel' },
      { text: 'Cambiar', onPress: () => status.mutate(s) },
    ]);
  };

  return (
    <ScrollView
      style={{ backgroundColor: t.colors.background }}
      contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.md, maxWidth: 900, width: '100%', alignSelf: 'center' }}
      refreshControl={<RefreshControl refreshing={query.isRefetching} onRefresh={() => void query.refetch()} />}
    >
      <QueryView query={query} loadingLabel="Cargando ciclo…">
        {(c) => {
          const active = c.orders.filter((o) => o.status !== 'CANCELADO');
          const total = active.reduce((s, o) => s + o.total_cents, 0);
          return (
            <>
              <View style={{ gap: t.spacing.xs }}>
                <Text variant="title">{c.name}</Text>
                <Badge label={c.status_label ?? c.status} tone={CYCLE_TONE[c.status] ?? 'neutral'} />
                <Text tone="muted">
                  Pedidos del {formatDateTime(c.opens_at)} al {formatDateTime(c.closes_at)} · entrega {fmtDate(c.delivery_on)}
                </Text>
                {c.notes ? <Text>{c.notes}</Text> : null}
                <Text>
                  {active.length} pedidos · {formatCents(total)}
                </Text>
              </View>
              {c.can.manage ? (
                <>
                  <Text variant="label">Estado del ciclo</Text>
                  <ChipGroup
                    testIDPrefix="cycle-status"
                    value={c.status as CycleStatus}
                    onChange={(s) => changeStatus(c, s)}
                    options={(Object.keys(CYCLE_STATUSES) as CycleStatus[]).map((s) => ({ value: s, label: CYCLE_STATUSES[s] }))}
                  />
                  {c.accepts_orders ? <Button label="Nuevo pedido" icon="add" onPress={() => setOrdering(true)} testID="cycle-order-new" /> : null}
                </>
              ) : null}
              {!c.accepts_orders && c.status === 'ABIERTO' ? <Text tone="muted">El ciclo está fuera del horario de pedidos.</Text> : null}

              <ChipGroup
                value={tab}
                onChange={setTab}
                options={[
                  { value: 'orders', label: 'Pedidos', count: c.orders.length },
                  { value: 'consolidated', label: 'Consolidado' },
                ]}
              />
              {tab === 'orders' ? (
                c.orders.length ? (
                  c.orders.map((o) => (
                    <OrderCard
                      key={o.id}
                      o={o}
                      canManage={c.can.manage}
                      onDeliver={() => setDelivering(o)}
                      onCancel={() =>
                        Alert.alert('Cancelar pedido', `¿Cancelar el pedido de ${o.contact?.name ?? 'este contacto'}?`, [
                          { text: 'Volver', style: 'cancel' },
                          { text: 'Cancelar pedido', style: 'destructive', onPress: () => cancel.mutate(o.id) },
                        ])
                      }
                    />
                  ))
                ) : (
                  <EmptyState icon="receipt-outline" title="Sin pedidos" message={c.accepts_orders && c.can.manage ? 'Cargá el primero con "Nuevo pedido".' : undefined} />
                )
              ) : c.consolidated.length ? (
                <Card>
                  {c.consolidated.map((r) => (
                    <ListRow
                      key={r.product.id}
                      title={`${r.product.name}: ${fmtQty(r.quantity)} ${r.product.unit}`}
                      subtitle={`${formatCents(r.total_cents)} · stock ${fmtQty(r.stock)}${r.stock < r.quantity ? ' · falta stock' : ''}`}
                      right={r.stock < r.quantity ? <Badge label="Falta" tone="danger" /> : null}
                    />
                  ))}
                </Card>
              ) : (
                <EmptyState icon="list-outline" title="Nada para consolidar" message="El consolidado suma los pedidos pendientes por producto." />
              )}

              {ordering ? <NewOrderSheet c={c} onClose={() => setOrdering(false)} /> : null}
              {delivering ? <DeliverSheet cycleId={c.id} order={delivering} onClose={() => setDelivering(null)} /> : null}
            </>
          );
        }}
      </QueryView>
    </ScrollView>
  );
}

function OrderCard({ o, canManage, onDeliver, onCancel }: { o: CycleOrder; canManage: boolean; onDeliver: () => void; onCancel: () => void }) {
  const t = useTheme();
  return (
    <Card testID={`cycle-order-${o.id}`}>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
        <Text variant="subtitle" style={{ flex: 1 }}>
          {o.contact?.name ?? `Pedido #${o.id}`}
        </Text>
        <Badge label={o.status_label ?? o.status} tone={ORDER_TONE[o.status as keyof typeof ORDER_TONE] ?? 'neutral'} />
      </View>
      {o.items.map((i) => (
        <Text key={i.id} variant="caption">
          {fmtQty(i.quantity)} {i.unit ?? ''} {i.name ?? ''} · {formatCents(i.line_cents)}
        </Text>
      ))}
      <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
        <Text tone="muted">Total</Text>
        <PriceDisplay cents={o.total_cents} />
      </View>
      {o.status === 'ENTREGADO' ? (
        <Text variant="caption" tone="muted">
          Entregado {formatDateTime(o.delivered_at)} · cobrado {formatCents(o.paid_cents ?? o.total_cents)}
        </Text>
      ) : null}
      {o.note ? <Text variant="caption">{o.note}</Text> : null}
      <View style={{ flexDirection: 'row', gap: t.spacing.sm, flexWrap: 'wrap' }}>
        {o.contact?.phone ? (
          <Button label="WhatsApp" icon="logo-whatsapp" variant="secondary" onPress={() => void Linking.openURL(`https://wa.me/${o.contact!.phone!.replace(/\D/g, '')}`)} />
        ) : null}
        {canManage && o.status === 'PENDIENTE' ? (
          <>
            <Button label="Entregar" icon="checkmark-done-outline" onPress={onDeliver} testID={`cycle-order-deliver-${o.id}`} />
            <Button label="Cancelar" variant="ghost" onPress={onCancel} testID={`cycle-order-cancel-${o.id}`} />
          </>
        ) : null}
      </View>
    </Card>
  );
}

function DeliverSheet({ cycleId, order, onClose }: { cycleId: number; order: CycleOrder; onClose: () => void }) {
  const keys = useIdempotencyKey();
  const [paid, setPaid] = useState(centsToInput(order.total_cents));
  const invalid = paid.trim() && priceForApi(paid) === null ? 'Importe inválido.' : undefined;
  const save = useApiMutation((v: { paid: string }) => marketApi.deliver(cycleId, order.id, v.paid, keys.keyFor({ o: order.id, ...v })), {
    invalidate: [mk.all],
    success: 'Pedido entregado y stock descontado',
    onSuccess: () => {
      keys.reset();
      onClose();
    },
  });
  return (
    <BottomSheet visible onClose={onClose} title={`Entregar a ${order.contact?.name ?? 'cliente'}`}>
      <View style={{ gap: 12 }}>
        <Text>Total del pedido: {formatCents(order.total_cents)}</Text>
        <Input label="Cobrado ($)" value={paid} onChangeText={setPaid} keyboardType="decimal-pad" error={invalid} hint="Vacío = se cobra el total." testID="deliver-paid" />
        <Button
          label="Confirmar entrega"
          fullWidth
          disabled={!!invalid}
          loading={save.isPending}
          testID="deliver-save"
          onPress={() =>
            Alert.alert('Confirmar entrega', 'Se descuenta el stock de los productos y se registra el cobro.', [
              { text: 'Cancelar', style: 'cancel' },
              { text: 'Entregar', onPress: () => save.mutate({ paid }) },
            ])
          }
        />
      </View>
    </BottomSheet>
  );
}

function NewOrderSheet({ c, onClose }: { c: CycleDetail; onClose: () => void }) {
  const t = useTheme();
  const keys = useIdempotencyKey();
  const [contactId, setContactId] = useState<number>(0);
  const [newName, setNewName] = useState('');
  const [newPhone, setNewPhone] = useState('');
  const [note, setNote] = useState('');
  const [qty, setQty] = useState<Record<number, string>>({});
  const parsed: Record<number, number> = {};
  let badQty = false;
  for (const [pid, v] of Object.entries(qty)) {
    if (!v.trim()) continue;
    const n = parseQty(v);
    if (n === null) badQty = true;
    else if (n > 0) parsed[Number(pid)] = n;
  }
  const total = c.products.reduce((s, p) => s + Math.round((parsed[p.id] ?? 0) * p.price_cents), 0);
  const who = contactId ? undefined : newName.trim() ? undefined : 'Elegí un contacto o escribí el nombre.';
  const valid = !who && !badQty && Object.keys(parsed).length > 0;
  const save = useApiMutation((input: CycleOrderInput) => marketApi.placeOrder(c.id, input, keys.keyFor(input)), {
    invalidate: [mk.all],
    success: (r) => r.message ?? 'Pedido cargado',
    onSuccess: () => {
      keys.reset();
      onClose();
    },
  });
  const fe = isApiError(save.error) ? (save.error.fieldError('items') ?? save.error.fieldError('cycle') ?? save.error.fieldError('new_name')) : undefined;
  return (
    <BottomSheet visible onClose={onClose} title="Nuevo pedido">
      <View style={{ gap: 12 }}>
        <Select
          label="Contacto"
          value={contactId}
          options={[{ value: 0, label: 'Contacto nuevo' }, ...c.contacts.map((x) => ({ value: x.id, label: x.name }))]}
          onChange={setContactId}
        />
        {contactId === 0 ? (
          <>
            <Input label="Nombre" value={newName} onChangeText={setNewName} maxLength={255} testID="order-new-name" />
            <Input label="Teléfono (opcional)" value={newPhone} onChangeText={setNewPhone} keyboardType="phone-pad" maxLength={40} />
          </>
        ) : null}
        {c.products.length === 0 ? <Text tone="muted">No hay productos activos para pedir.</Text> : null}
        {c.products.map((p) => (
          <View key={p.id} style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
            <View style={{ flex: 2 }}>
              <Text style={{ fontWeight: '600' }}>{p.name}</Text>
              <Text variant="caption" tone="muted">
                {formatCents(p.price_cents)} / {p.unit} · stock {fmtQty(p.stock_quantity)}
              </Text>
            </View>
            <View style={{ flex: 1 }}>
              <Input
                label="Cantidad"
                value={qty[p.id] ?? ''}
                onChangeText={(v) => setQty((q) => ({ ...q, [p.id]: v }))}
                keyboardType="decimal-pad"
                placeholder="0"
                testID={`order-qty-${p.id}`}
              />
            </View>
          </View>
        ))}
        <Input label="Nota (opcional)" value={note} onChangeText={setNote} maxLength={255} />
        <Text variant="subtitle">Total: {formatCents(total)}</Text>
        {badQty ? <Text tone="danger">Hay una cantidad inválida.</Text> : null}
        {fe ? <Text tone="danger">{fe}</Text> : null}
        <Button
          label="Cargar pedido"
          fullWidth
          disabled={!valid}
          loading={save.isPending}
          testID="order-save"
          onPress={() => save.mutate({ contact_id: contactId || null, new_name: newName, new_phone: newPhone, qty: parsed, note })}
        />
      </View>
    </BottomSheet>
  );
}
