import { useCallback, useMemo, useState } from 'react';
import {
  Alert,
  Pressable,
  ScrollView,
  StyleSheet,
  View,
} from 'react-native';
import { useFocusEffect, useLocalSearchParams, useRouter } from 'expo-router';
import { useIdempotencyKey } from '../../src/api/idempotency';
import { api, ApiError } from '../../src/api/client';
import type { DiscountTypeRow, OrderRow, PaymentMethodConfig, ProductRow } from '../../src/api/types';
import { sellableOptions } from '../../src/api/variants';
import { useAuth } from '../../src/auth/AuthContext';
import { canSeeAdminHub, hasPermission, isAdminRole } from '../../src/auth/permissions';
import { fx } from '../../src/theme';
import {
  AppText,
  Chip,
  Field,
  PrimaryButton,
} from '../../src/ui/primitives';
import {
  FadeIn,
  FxHeader,
  HeroMetric,
  ModalSheet,
  OrderSkeleton,
  StatusDot,
  Surface,
  SwipeAction,
} from '../../src/ui/fintech';

const STATUS_FLOW = [
  'ABIERTO',
  'ENVIADO',
  'EN_PREPARACION',
  'LISTO',
  'ENTREGADO',
  'CERRADO',
] as const;

function itemLabel(it: NonNullable<OrderRow['items']>[number]) {
  return it.name ?? it.product_name ?? it.product?.name ?? 'Ítem';
}

function isOutOfStock(p: ProductRow): boolean {
  return typeof p.current_stock === 'number' && p.current_stock <= 0;
}

export default function OrderDetailScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const router = useRouter();
  const { user } = useAuth();
  const canWrite = hasPermission(user, 'orders.write');
  const canDelete =
    isAdminRole(user?.role) || canSeeAdminHub(user) || user?.role === 'ENCARGADO';

  const [order, setOrder] = useState<OrderRow | null>(null);
  const [products, setProducts] = useState<ProductRow[]>([]);
  // Los productos con variantes se listan una fila por variante, cada una con su precio.
  const options = useMemo(() => sellableOptions(products), [products]);
  const [discounts, setDiscounts] = useState<DiscountTypeRow[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const canPay = hasPermission(user, 'cash.write');
  const [payOpen, setPayOpen] = useState(false);
  const [payMethods, setPayMethods] = useState<PaymentMethodConfig[]>([]);
  const [payMethod, setPayMethod] = useState('EFECTIVO');
  const [payAmount, setPayAmount] = useState('');
  const payKey = useIdempotencyKey('ordpay');

  /** Abre el cobro con el total como monto sugerido. */
  const openPay = async () => {
    if (!order) return;
    setPayAmount(String(Number(order.total ?? 0).toFixed(2)));
    setPayOpen(true);
    try {
      const m = await api.paymentMethodsActive();
      setPayMethods(m);
      if (m[0]) setPayMethod(m[0].type);
    } catch {
      setPayMethods([]);
    }
  };

  const confirmPay = async () => {
    if (!order) return;
    const amount = Number(payAmount);
    if (!amount || amount <= 0) {
      setError('Ingresá un monto válido.');
      return;
    }
    const key = payKey.keyFor(JSON.stringify({ o: order.id, m: payMethod, a: amount }));
    setPayOpen(false);
    await run(async () => {
      await api.payOrder(order.id, { payment_method: payMethod, amount }, key);
      payKey.reset();
    });
  };

  const [addOpen, setAddOpen] = useState(false);
  const [replaceOpen, setReplaceOpen] = useState(false);
  const [replaceItemId, setReplaceItemId] = useState<number | null>(null);
  const [discountOpen, setDiscountOpen] = useState(false);
  const [notes, setNotes] = useState('');
  const [itemObs, setItemObs] = useState('');
  const [qty, setQty] = useState('1');

  const load = useCallback(async () => {
    if (!id) return;
    setError(null);
    try {
      const o = await api.order(Number(id));
      setOrder(o);
      setNotes(o.observations ?? '');
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Error al cargar pedido');
    } finally {
      setLoading(false);
    }
  }, [id]);

  useFocusEffect(
    useCallback(() => {
      setLoading(true);
      void load();
    }, [load]),
  );

  const locked = useMemo(
    () => order?.status === 'CERRADO' || order?.status === 'CANCELADO',
    [order?.status],
  );

  const run = async (fn: () => Promise<void>) => {
    setBusy(true);
    setError(null);
    try {
      await fn();
      await load();
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Operación fallida');
    } finally {
      setBusy(false);
    }
  };

  const loadProducts = async () => {
    const [prods, stock] = await Promise.all([
      api.products({ activeOnly: true }),
      api.stock().catch(() => [] as import('../../src/api/types').StockRow[]),
    ]);
    const stockMap = new Map(
      (Array.isArray(stock) ? stock : []).map((s) => [s.id, s.current_stock]),
    );
    return (Array.isArray(prods) ? prods : []).map((p) => {
      const qtyStock = stockMap.get(p.id);
      return qtyStock != null ? { ...p, current_stock: qtyStock } : p;
    });
  };

  const openAdd = async () => {
    try {
      const [prods, discs] = await Promise.all([
        loadProducts(),
        api.discountTypes().catch(() => [] as DiscountTypeRow[]),
      ]);
      setProducts(prods);
      setDiscounts(discs);
      setItemObs('');
      setQty('1');
      setAddOpen(true);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'No se pudieron cargar productos');
    }
  };

  const openReplace = async (itemId: number) => {
    try {
      setProducts(await loadProducts());
      setReplaceItemId(itemId);
      setItemObs('');
      setQty('1');
      setReplaceOpen(true);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'No se pudieron cargar productos');
    }
  };

  const openDiscount = async () => {
    try {
      setDiscounts(await api.discountTypes());
      setDiscountOpen(true);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'No se pudieron cargar descuentos');
    }
  };

  if (loading && !order) {
    return (
      <View style={styles.root}>
        <FxHeader title="Pedido" onBack={() => router.back()} />
        <OrderSkeleton />
      </View>
    );
  }

  return (
    <View style={styles.root}>
      <FxHeader
        title={order?.number ?? 'Pedido'}
        subtitle="Detalle"
        onBack={() => router.back()}
        right={order ? <StatusDot status={order.status} /> : null}
      />
      <ScrollView contentContainerStyle={styles.body} showsVerticalScrollIndicator={false}>
        {error ? (
          <AppText weight="medium" style={styles.err}>
            {error}
          </AppText>
        ) : null}

        {order ? (
          <FadeIn>
            <Surface style={styles.hero}>
              <HeroMetric
                label="Total"
                value={`$${Number(order.total ?? 0).toFixed(2)}`}
                hint={
                  Number(order.discount ?? 0) > 0
                    ? `Subtotal $${Number(order.subtotal ?? 0).toFixed(2)} · Desc. $${Number(order.discount).toFixed(2)}`
                    : `${(order.items ?? []).length} ítem(s)`
                }
                mono
              />
            </Surface>

            <AppText weight="semibold" style={styles.section}>
              Ítems
            </AppText>
            {(order.items ?? []).map((it) => {
              const line = (
                <Surface style={styles.itemCard} padded>
                  <View style={styles.itemRow}>
                    <View style={{ flex: 1 }}>
                      <AppText weight="semibold" style={styles.itemTitle}>
                        {it.quantity}× {itemLabel(it)}
                      </AppText>
                      {it.observations ? (
                        <AppText style={styles.meta}>Obs: {it.observations}</AppText>
                      ) : null}
                      {it.unit_price != null ? (
                        <AppText style={styles.meta}>
                          ${Number(it.unit_price).toFixed(2)} c/u
                        </AppText>
                      ) : null}
                    </View>
                    {it.status ? <StatusDot status={it.status} size="sm" /> : null}
                  </View>
                </Surface>
              );

              if (!canWrite || locked) return <View key={it.id}>{line}</View>;

              return (
                <View key={it.id} style={{ marginBottom: 8 }}>
                  <SwipeAction
                    rightActions={[
                      {
                        label: 'Cambiar',
                        tone: 'brand',
                        onPress: () => void openReplace(it.id),
                      },
                      {
                        label: 'Quitar',
                        tone: 'danger',
                        onPress: () =>
                          Alert.alert('Quitar ítem', `¿Eliminar ${itemLabel(it)}?`, [
                            { text: 'Cancelar', style: 'cancel' },
                            {
                              text: 'Quitar',
                              style: 'destructive',
                              onPress: () =>
                                void run(async () => {
                                  await api.removeOrderItems(order.id, [it.id]);
                                }),
                            },
                          ]),
                      },
                    ]}
                  >
                    {line}
                  </SwipeAction>
                </View>
              );
            })}
            {(order.items ?? []).length === 0 ? (
              <AppText style={styles.meta}>Sin ítems</AppText>
            ) : null}

            {canWrite && !locked ? (
              <>
                <AppText weight="semibold" style={styles.section}>
                  Acciones
                </AppText>
                <View style={styles.actions}>
                  <PrimaryButton title="Agregar producto" icon="add" onPress={() => void openAdd()} />
                  {order.status === 'ABIERTO' ? (
                    <PrimaryButton
                      title="Enviar a cocina"
                      icon="flame"
                      loading={busy}
                      onPress={() =>
                        void run(async () => {
                          await api.sendToKitchen(order.id);
                        })
                      }
                    />
                  ) : null}
                  {canWrite && order.status !== 'CERRADO' && order.status !== 'ABIERTO' ? (
                    <PrimaryButton
                      title="Imprimir comanda"
                      icon="print"
                      loading={busy}
                      onPress={() =>
                        void run(async () => {
                          await api.printKitchen(order.id);
                        })
                      }
                    />
                  ) : null}
                  {canPay && order.status !== 'CERRADO' && order.status !== 'CANCELADO' ? (
                    <PrimaryButton title="Cobrar pedido" icon="cash" loading={busy} onPress={() => void openPay()} />
                  ) : null}
                  {order.status !== 'CERRADO' ? (
                    <PrimaryButton
                      title="Cerrar pedido"
                      icon="checkmark-done"
                      loading={busy}
                      onPress={() =>
                        Alert.alert(
                          'Cerrar pedido',
                          'Se cierra el pedido y se libera la mesa asociada.',
                          [
                            { text: 'Cancelar', style: 'cancel' },
                            {
                              text: 'Cerrar',
                              onPress: () =>
                                void run(async () => {
                                  await api.closeOrder(order.id);
                                }),
                            },
                          ],
                        )
                      }
                    />
                  ) : null}
                  <PrimaryButton
                    title="Aplicar descuento"
                    variant="amber"
                    onPress={() => void openDiscount()}
                  />
                  <PrimaryButton
                    title="Anular pedido"
                    variant="danger"
                    onPress={() =>
                      Alert.alert('Anular pedido', '¿Confirmás la anulación?', [
                        { text: 'Cancelar', style: 'cancel' },
                        {
                          text: 'Anular',
                          style: 'destructive',
                          onPress: () =>
                            void run(async () => {
                              await api.cancelOrder(order.id, 'Anulado desde mobile');
                            }),
                        },
                      ])
                    }
                  />
                  {canDelete ? (
                    <PrimaryButton
                      title="Eliminar pedido"
                      variant="danger"
                      onPress={() =>
                        Alert.alert(
                          'Eliminar pedido',
                          'Esta acción borra el pedido. ¿Continuar?',
                          [
                            { text: 'Cancelar', style: 'cancel' },
                            {
                              text: 'Eliminar',
                              style: 'destructive',
                              onPress: () =>
                                void run(async () => {
                                  await api.deleteOrder(order.id);
                                  router.back();
                                }),
                            },
                          ],
                        )
                      }
                    />
                  ) : null}
                </View>

                <AppText weight="semibold" style={styles.section}>
                  Estado
                </AppText>
                <View style={styles.chips}>
                  {STATUS_FLOW.map((s) => (
                    <Chip
                      key={s}
                      label={s.replace(/_/g, ' ')}
                      selected={order.status === s}
                      onPress={() =>
                        void run(async () => {
                          await api.transitionOrder(order.id, s);
                        })
                      }
                    />
                  ))}
                </View>

                <AppText weight="semibold" style={styles.section}>
                  Notas
                </AppText>
                <Surface>
                  <Field
                    label="Observaciones"
                    value={notes}
                    onChangeText={setNotes}
                    placeholder="Notas del pedido"
                    multiline
                  />
                  <PrimaryButton
                    title="Guardar notas"
                    variant="ghost"
                    loading={busy}
                    onPress={() =>
                      void run(async () => {
                        await api.updateOrder(order.id, { observations: notes, lock_version: order.lock_version });
                      })
                    }
                  />
                </Surface>
              </>
            ) : null}
          </FadeIn>
        ) : null}
      </ScrollView>

      <ModalSheet visible={payOpen} title="Cobrar pedido" onClose={() => setPayOpen(false)}>
        <AppText style={{ color: fx.inkMuted, marginBottom: 8 }}>Medio de pago</AppText>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 12 }}>
          {(payMethods.length > 0 ? payMethods : [{ type: 'EFECTIVO', label: 'Efectivo', is_active: true } as PaymentMethodConfig])
            .filter((m) => m.is_active)
            .map((m) => (
              <Chip key={m.type} label={m.label} selected={payMethod === m.type} onPress={() => setPayMethod(m.type)} />
            ))}
        </View>
        <Field label="Monto" keyboardType="decimal-pad" value={payAmount} onChangeText={setPayAmount} />
        <PrimaryButton title="Confirmar cobro" icon="cash" loading={busy} onPress={() => void confirmPay()} />
      </ModalSheet>

      <ModalSheet visible={addOpen} title="Agregar producto" onClose={() => setAddOpen(false)}>
        <Field
          label="Cantidad"
          value={qty}
          onChangeText={setQty}
          keyboardType="number-pad"
        />
        <Field
          label="Observaciones"
          value={itemObs}
          onChangeText={setItemObs}
          placeholder="Sin cebolla, extra salsa…"
        />
        {options.map((o) => {
          const p = o.product;
          const out = isOutOfStock(p);
          return (
            <Pressable
              key={o.key}
              style={[styles.pickRow, out && { opacity: 0.45 }]}
              disabled={out || busy}
              onPress={() =>
                void run(async () => {
                  await api.addOrderItem(Number(id), {
                    product_id: p.id,
                    variant_id: o.variant?.id ?? null,
                    quantity: Math.max(1, Number(qty) || 1),
                    ...(itemObs.trim() ? { observations: itemObs.trim() } : {}),
                  });
                  setAddOpen(false);
                  setQty('1');
                  setItemObs('');
                })
              }
            >
              <AppText weight="semibold" style={{ flex: 1, color: fx.ink }}>
                {o.name}
                {out ? ' (sin stock)' : ''}
              </AppText>
              <AppText weight="bold" style={{ color: fx.brand }}>
                ${o.price.toFixed(2)}
              </AppText>
            </Pressable>
          );
        })}
      </ModalSheet>

      <ModalSheet
        visible={replaceOpen}
        title="Reemplazar ítem"
        onClose={() => {
          setReplaceOpen(false);
          setReplaceItemId(null);
        }}
      >
        <Field
          label="Cantidad"
          value={qty}
          onChangeText={setQty}
          keyboardType="number-pad"
        />
        <Field
          label="Observaciones"
          value={itemObs}
          onChangeText={setItemObs}
          placeholder="Opcional"
        />
        {options.map((o) => {
          const p = o.product;
          const out = isOutOfStock(p);
          return (
            <Pressable
              key={o.key}
              style={[styles.pickRow, out && { opacity: 0.45 }]}
              disabled={out || busy || replaceItemId == null}
              onPress={() =>
                void run(async () => {
                  if (replaceItemId == null) return;
                  await api.replaceOrderItem(Number(id), {
                    order_item_id: replaceItemId,
                    product_id: p.id,
                    variant_id: o.variant?.id ?? null,
                    quantity: Math.max(1, Number(qty) || 1),
                    ...(itemObs.trim() ? { observations: itemObs.trim() } : {}),
                  });
                  setReplaceOpen(false);
                  setReplaceItemId(null);
                })
              }
            >
              <AppText weight="semibold" style={{ flex: 1, color: fx.ink }}>
                {o.name}
                {out ? ' (sin stock)' : ''}
              </AppText>
              <AppText weight="bold" style={{ color: fx.brand }}>
                ${o.price.toFixed(2)}
              </AppText>
            </Pressable>
          );
        })}
      </ModalSheet>

      <ModalSheet
        visible={discountOpen}
        title="Tipo de descuento"
        onClose={() => setDiscountOpen(false)}
      >
        <Pressable
          style={styles.pickRow}
          onPress={() =>
            void run(async () => {
              await api.applyDiscount(Number(id), null, 'Sin descuento');
              setDiscountOpen(false);
            })
          }
        >
          <AppText weight="semibold" style={{ color: fx.ink }}>
            Quitar descuento
          </AppText>
        </Pressable>
        {discounts.map((d) => (
          <Pressable
            key={d.id}
            style={styles.pickRow}
            onPress={() =>
              void run(async () => {
                await api.applyDiscount(Number(id), d.id);
                setDiscountOpen(false);
              })
            }
          >
            <AppText weight="semibold" style={{ flex: 1, color: fx.ink }}>
              {d.name}
            </AppText>
            <AppText weight="bold">{Number(d.percentage)}%</AppText>
          </Pressable>
        ))}
      </ModalSheet>
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: fx.canvas },
  body: { paddingHorizontal: fx.space.md, paddingBottom: 48, gap: 4 },
  err: { color: fx.danger, marginBottom: 8 },
  hero: { paddingVertical: fx.space.lg, marginBottom: fx.space.sm },
  section: {
    marginTop: fx.space.md,
    marginBottom: fx.space.sm,
    fontSize: fx.type.caption,
    color: fx.inkMuted,
  },
  itemCard: { marginBottom: 0 },
  itemRow: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  itemTitle: { fontSize: 15, color: fx.ink },
  meta: { color: fx.inkFaint, fontSize: 12, marginTop: 4 },
  actions: { gap: 10 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  pickRow: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingVertical: 14,
    borderBottomWidth: StyleSheet.hairlineWidth,
    borderBottomColor: fx.hairline,
    gap: 8,
  },
});
