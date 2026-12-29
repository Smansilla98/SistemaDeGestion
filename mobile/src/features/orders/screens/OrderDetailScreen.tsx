import { Ionicons } from '@expo/vector-icons';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Pressable, RefreshControl, ScrollView, View } from 'react-native';

import { formatDateTime, formatTime } from '@/core/format/dates';
import { useBackendFeature, useFeature, usePermission } from '@/features/access/useCapabilities';
import { OrderPaySheet } from '@/features/cash/components/OrderPaySheet';
import { canCloseUnpaid, canManageFloor, canTakeOrders } from '@/features/auth/roles';
import { useSessionStore } from '@/features/auth/store/sessionStore';
import { useDiscountTypes } from '@/features/catalog/hooks';
import { ProductPicker } from '@/features/catalog/components/ProductPicker';
import { qk } from '@/services/query/keys';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Badge, BottomSheet, Button, Card, ConfirmDialog, Input, ListRow, PriceDisplay, QueryView, StatusIndicator, Text, useIsTablet, useTheme } from '@/ui';

import { ORDER_NEXT, ORDER_STATUS_LABEL, orderAllowsEditing, orderIsClosed, type OrderItem, ordersApi, type OrderStatus } from '../api';
import { useOrder, useOrderActions } from '../hooks';
import { ORDER_TONE } from '../status';

const ITEM_STATUS: Record<string, string> = { EN_PREPARACION: 'En preparación', LISTO: 'Listo', ENTREGADO: 'Entregado', PENDIENTE: 'Pendiente' };
const NEXT_LABEL: Partial<Record<OrderStatus, string>> = { EN_PREPARACION: 'En preparación', LISTO: 'Marcar listo', ENTREGADO: 'Marcar entregado' };

export function OrderDetailScreen() {
  const t = useTheme();
  const router = useRouter();
  const isTablet = useIsTablet();
  const id = Number(useLocalSearchParams<{ id: string }>().id);
  const order = useOrder(id);
  const a = useOrderActions(id);
  const canWrite = usePermission('orders.write');
  const canPrint = useBackendFeature('print');
  const canCash = usePermission('cash.write');
  const cashEnabled = useFeature('cash');
  const [payOpen, setPayOpen] = useState(false);
  const role = useSessionStore((s) => s.user?.role);
  const canDiscount = canManageFloor(role);
  const discounts = useDiscountTypes(canDiscount);
  const [sheet, setSheet] = useState<null | 'item' | 'replace' | 'discount' | 'cancel'>(null);
  const [item, setItem] = useState<OrderItem | null>(null);
  const [confirm, setConfirm] = useState<null | 'remove-item' | 'close' | 'delete'>(null);
  const [reason, setReason] = useState('');
  const [notes, setNotes] = useState<string | null>(null);
  const replace = useApiMutation(
    (v: { productId: number; variantId: number | null }) => ordersApi.replaceItem(id, item!.id, { productId: v.productId, variantId: v.variantId, quantity: item!.quantity, observations: item!.observations ?? undefined }),
    { invalidate: [qk.orders, qk.tables, qk.kitchen], success: 'Ítem reemplazado', onSuccess: () => setSheet(null) },
  );

  const data = order.data;

  return (
    <>
      <Stack.Screen options={{ title: data ? data.number : 'Pedido' }} />
      <ScrollView
        style={{ backgroundColor: t.colors.background }}
        contentContainerStyle={{ padding: isTablet ? t.spacing.xl : t.spacing.lg, gap: t.spacing.lg, maxWidth: 900, width: '100%', alignSelf: 'center' }}
        refreshControl={<RefreshControl refreshing={order.isRefetching} onRefresh={() => void order.refetch()} />}
      >
        <QueryView query={order} loadingLabel="Cargando pedido…">
          {(o) => {
            const editable = canWrite && canTakeOrders(role) && orderAllowsEditing(o.status);
            const closed = orderIsClosed(o.status);
            const next = ORDER_NEXT[o.status].filter((s) => s in NEXT_LABEL);
            return (
              <>
                <Card>
                  <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
                    <View style={{ flex: 1, gap: 2 }}>
                      <Text variant="title">{o.tableNumber ? `Mesa ${o.tableNumber}` : (o.customerName ?? 'Sin mesa')}</Text>
                      <Text variant="caption" tone="muted">
                        {o.number} · {formatDateTime(o.createdAt)}
                        {o.waiter ? ` · ${o.waiter}` : ''}
                      </Text>
                      {o.sentAt ? (
                        <Text variant="caption" tone="muted">
                          Enviado a cocina {formatTime(o.sentAt)}
                        </Text>
                      ) : null}
                    </View>
                    <StatusIndicator label={ORDER_STATUS_LABEL[o.status]} tone={ORDER_TONE[o.status]} />
                  </View>
                </Card>

                <Card>
                  <Text variant="subtitle">Ítems</Text>
                  {o.items.length === 0 ? <Text tone="muted">Sin ítems.</Text> : null}
                  {o.items.map((i) => (
                    <Pressable
                      key={i.id}
                      testID={`order-item-${i.id}`}
                      accessibilityRole="button"
                      accessibilityLabel={`${i.quantity} ${i.name}${i.observations ? `, ${i.observations}` : ''}. Opciones`}
                      onPress={() => {
                        setItem(i);
                        setSheet('item');
                      }}
                      style={{ flexDirection: 'row', gap: t.spacing.sm, paddingVertical: t.spacing.sm, borderBottomWidth: 1, borderBottomColor: t.colors.border, alignItems: 'center' }}
                    >
                      <Text variant="subtitle" style={{ minWidth: 32 }}>
                        {i.quantity}×
                      </Text>
                      <View style={{ flex: 1, gap: 2 }}>
                        <Text style={{ fontWeight: '600' }}>{i.name}</Text>
                        {i.modifiers.length ? <Text variant="caption" tone="muted">{i.modifiers.join(', ')}</Text> : null}
                        {i.observations ? <Text variant="caption">“{i.observations}”</Text> : null}
                        {o.sentAt && ITEM_STATUS[i.status] ? <Badge label={ITEM_STATUS[i.status]!} tone={i.status === 'LISTO' ? 'success' : i.status === 'ENTREGADO' ? 'neutral' : 'warning'} /> : null}
                      </View>
                      <PriceDisplay cents={i.lineTotal} />
                      <Ionicons name="ellipsis-vertical" size={20} color={t.colors.textMuted} />
                    </Pressable>
                  ))}
                  <Line label="Subtotal" cents={o.subtotal} />
                  {o.discount ? <Line label="Descuento" cents={-o.discount} /> : null}
                  <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
                    <Text variant="subtitle">Total</Text>
                    <PriceDisplay cents={o.total} variant="title" />
                  </View>
                  {o.paid > 0 && !closed ? <Line label="Ya pagado" cents={o.paid} /> : null}
                </Card>

                <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: t.spacing.sm }}>
                  {editable ? (
                    <Button testID="order-add-items" label="Agregar productos" icon="add" onPress={() => router.push({ pathname: '/orders/new', params: { orderId: String(o.id) } })} />
                  ) : null}
                  {canWrite && o.status === 'ABIERTO' && o.items.length ? (
                    <Button testID="order-send-kitchen" label="Enviar a cocina" icon="flame-outline" loading={a.sendToKitchen.isPending} onPress={() => a.sendToKitchen.mutate(undefined)} />
                  ) : null}
                  {canWrite
                    ? next.map((s) => (
                        <Button key={s} testID={`order-to-${s}`} label={NEXT_LABEL[s]!} variant="secondary" loading={a.transition.isPending && a.transition.variables === s} onPress={() => a.transition.mutate(s)} />
                      ))
                    : null}
                  {canPrint && !closed && o.sentAt ? <Button label="Imprimir comanda" icon="print-outline" variant="secondary" loading={a.printKitchen.isPending} onPress={() => a.printKitchen.mutate(undefined)} /> : null}
                  {canWrite && canDiscount && !closed ? <Button testID="order-discount" label="Descuento" icon="pricetag-outline" variant="secondary" onPress={() => setSheet('discount')} /> : null}
                  {o.tableId && !closed ? (
                    <Button label="Ver mesa" icon="grid-outline" variant="ghost" onPress={() => router.push({ pathname: '/tables/[id]', params: { id: String(o.tableId) } })} />
                  ) : null}
                  {canCash && cashEnabled && !o.tableId && !closed ? (
                    <Button testID="order-pay" label="Cobrar" icon="cash-outline" onPress={() => setPayOpen(true)} />
                  ) : null}
                  {canWrite && !o.tableId && (o.status === 'ENTREGADO' || o.status === 'ABIERTO') && (canCloseUnpaid(role) || o.paid >= o.total) ? (
                    <Button testID="order-close" label="Cerrar pedido" icon="checkmark-done-outline" variant="secondary" onPress={() => setConfirm('close')} />
                  ) : null}
                  {canWrite && !closed ? <Button testID="order-cancel" label="Anular" icon="close-circle-outline" variant="danger" onPress={() => setSheet('cancel')} /> : null}
                  {canWrite && (role === 'ADMIN' || role === 'SUPERADMIN') ? (
                    <Button label="Eliminar" icon="trash-outline" variant="ghost" onPress={() => setConfirm('delete')} />
                  ) : null}
                </View>

                {canWrite && !closed ? (
                  <Card>
                    <Input label="Notas del pedido" value={notes ?? o.observations ?? ''} onChangeText={setNotes} multiline maxLength={5000} />
                    <Button
                      label="Guardar notas"
                      variant="secondary"
                      disabled={notes === null || notes === (o.observations ?? '')}
                      loading={a.saveNotes.isPending}
                      onPress={() => a.saveNotes.mutate({ observations: notes ?? '', lockVersion: o.lockVersion }, { onSettled: () => setNotes(null) })}
                    />
                  </Card>
                ) : null}

                {/* Se monta al abrir: así arranca siempre con el saldo actual del pedido. */}
                {payOpen ? <OrderPaySheet orderId={o.id} total={o.total} paid={o.paid} visible onClose={() => setPayOpen(false)} /> : null}
                <BottomSheet visible={sheet === 'item'} onClose={() => setSheet(null)} title={item ? `${item.quantity}× ${item.name}` : 'Ítem'}>
                  {editable ? <ListRow title="Quitar del pedido" subtitle="Si ya estaba en cocina, se avisa." onPress={() => { setSheet(null); setConfirm('remove-item'); }} testID="item-remove" /> : null}
                  {editable ? <ListRow title="Reemplazar por otro producto" onPress={() => setSheet('replace')} testID="item-replace" /> : null}
                  {canPrint && o.sentAt ? <ListRow title="Imprimir ticket del ítem" onPress={() => item && a.printItem.mutate(item.id, { onSuccess: () => setSheet(null) })} /> : null}
                  {!editable && !(canPrint && o.sentAt) ? <Text tone="muted">No hay acciones para este ítem.</Text> : null}
                </BottomSheet>
                <BottomSheet visible={sheet === 'replace'} onClose={() => setSheet(null)} title="Reemplazar por…">
                  <View style={{ height: 480 }}>
                    <ProductPicker onPick={(opt) => replace.mutate({ productId: opt.product.id, variantId: opt.variantId })} />
                  </View>
                </BottomSheet>
                <BottomSheet visible={sheet === 'discount'} onClose={() => setSheet(null)} title="Descuento">
                  {(discounts.data ?? [])
                    .filter((d) => d.isActive)
                    .map((d) => (
                      <ListRow key={d.id} title={`${d.name} · ${d.percentage}%`} subtitle={d.description} onPress={() => a.discount.mutate({ id: d.id }, { onSuccess: () => setSheet(null) })} testID={`discount-${d.id}`} />
                    ))}
                  {o.discount ? <ListRow title="Quitar descuento" onPress={() => a.discount.mutate({ id: null }, { onSuccess: () => setSheet(null) })} /> : null}
                  {discounts.data?.length === 0 ? <Text tone="muted">No hay descuentos configurados.</Text> : null}
                </BottomSheet>
                <BottomSheet visible={sheet === 'cancel'} onClose={() => setSheet(null)} title={`Anular ${o.number}`}>
                  <Text tone="muted">Se devuelve el stock y el pedido sale de la mesa.</Text>
                  <Input label="Motivo" value={reason} onChangeText={setReason} maxLength={255} testID="cancel-reason" />
                  <Button label="Anular pedido" variant="danger" fullWidth disabled={!reason.trim()} loading={a.cancel.isPending} onPress={() => a.cancel.mutate(reason.trim(), { onSuccess: () => setSheet(null) })} testID="cancel-confirm" />
                </BottomSheet>
                <ConfirmDialog
                  visible={confirm === 'remove-item'}
                  title="Quitar ítem"
                  message={item ? `¿Quitar ${item.quantity}× ${item.name}?` : ''}
                  confirmLabel="Quitar"
                  destructive
                  loading={a.removeItem.isPending}
                  onCancel={() => setConfirm(null)}
                  onConfirm={() => item && a.removeItem.mutate(item.id, { onSettled: () => setConfirm(null) })}
                />
                <ConfirmDialog
                  visible={confirm === 'close'}
                  title="Cerrar pedido"
                  message="El pedido queda cerrado y no se puede editar."
                  confirmLabel="Cerrar"
                  loading={a.close.isPending}
                  onCancel={() => setConfirm(null)}
                  onConfirm={() => a.close.mutate(undefined, { onSettled: () => setConfirm(null) })}
                />
                <ConfirmDialog
                  visible={confirm === 'delete'}
                  title="Eliminar pedido"
                  message="Se borra el pedido del sistema. Para dejar registro usá Anular."
                  confirmLabel="Eliminar"
                  destructive
                  loading={a.remove.isPending}
                  onCancel={() => setConfirm(null)}
                  onConfirm={() => a.remove.mutate(undefined, { onSuccess: () => router.back(), onSettled: () => setConfirm(null) })}
                />
              </>
            );
          }}
        </QueryView>
      </ScrollView>
    </>
  );
}

function Line({ label, cents }: { label: string; cents: number }) {
  return (
    <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
      <Text tone="muted">{label}</Text>
      <PriceDisplay cents={cents} />
    </View>
  );
}
