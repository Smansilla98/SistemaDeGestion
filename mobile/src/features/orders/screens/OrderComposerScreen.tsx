import { useQueryClient } from '@tanstack/react-query';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { useMemo, useReducer, useState } from 'react';
import { ScrollView, View } from 'react-native';

import { offlineQueue } from '@/features/offline/offlineQueue';
import { isOfflineError } from '@/services/api/errors';
import { createIdempotencyKeeper, type IdempotencyKeeper, useIdempotencyKey } from '@/services/api/idempotency';
import { qk } from '@/services/query/keys';
import { errorMessage } from '@/services/query/useApiMutation';
import { ProductPicker } from '@/features/catalog/components/ProductPicker';
import { useTables } from '@/features/tables/hooks';
import { BottomSheet, Button, Input, Select, Text, useIsTablet, useTheme, useToast, Surface } from '@/ui';

import { ordersApi } from '../api';
import { cartCount, cartLines, cartReducer } from '../cart';
import { CartPanel } from '../components/CartPanel';
import { useOrder } from '../hooks';

/**
 * Armado de pedido. Sin `orderId`: pedido nuevo (con mesa o sin mesa). Con `orderId`: agrega ítems.
 * Doble toque, timeout o reintento no duplican: la clave de idempotencia depende del contenido.
 */
export function OrderComposerScreen() {
  const t = useTheme();
  const router = useRouter();
  const toast = useToast();
  const queryClient = useQueryClient();
  const isTablet = useIsTablet();
  const params = useLocalSearchParams<{ tableId?: string; orderId?: string }>();
  const orderId = params.orderId ? Number(params.orderId) : null;
  const existing = useOrder(orderId ?? Number.NaN);
  const tables = useTables(null, 'number');
  const [tableId, setTableId] = useState<number | null>(params.tableId ? Number(params.tableId) : null);
  const [customer, setCustomer] = useState('');
  const [notes, setNotes] = useState('');
  const [items, dispatch] = useReducer(cartReducer, []);
  const [cartOpen, setCartOpen] = useState(false);
  const [sending, setSending] = useState<null | 'save' | 'kitchen'>(null);
  const createKey = useIdempotencyKey();
  const [lineKeys] = useState(() => new Map<string, IdempotencyKeeper>());

  const quantities = useMemo(() => {
    const q: Record<string, number> = {};
    for (const i of items) q[i.optionKey] = (q[i.optionKey] ?? 0) + i.quantity;
    return q;
  }, [items]);

  const tableOptions = useMemo(
    () => [{ value: 0, label: 'Sin mesa (mostrador / para llevar)' }, ...(tables.data ?? []).filter((x) => x.status !== 'CERRADA').map((x) => ({ value: x.id, label: `Mesa ${x.number}${x.status === 'OCUPADA' ? ' · ocupada' : ''}${x.sector ? ` · ${x.sector}` : ''}` }))],
    [tables.data],
  );

  const refresh = () => Promise.all([qk.orders, qk.tables, qk.kitchen].map((queryKey) => queryClient.invalidateQueries({ queryKey })));

  /** Sin red: el pedido (o los ítems que faltan) quedan en la cola offline con su clave y se envían solos. */
  async function queueOffline(sendToKitchen: boolean) {
    const where = tableId ? `Mesa ${tables.data?.find((x) => x.id === tableId)?.number ?? tableId}` : customer.trim() || 'Mostrador';
    if (orderId == null) {
      const payload = { tableId, customerName: customer, observations: notes, lines: cartLines(items), sendToKitchen };
      await offlineQueue.enqueue('orders.create', `Pedido nuevo · ${where} · ${items.length} ítem(s)`, payload, createKey.keyFor(payload));
      createKey.reset();
      toast.show('Sin conexión: el pedido quedó en cola y se envía solo al volver la red', 'warning');
    } else {
      for (const item of items) {
        let keeper = lineKeys.get(item.key);
        if (!keeper) {
          keeper = createIdempotencyKeeper();
          lineKeys.set(item.key, keeper);
        }
        const line = cartLines([item])[0]!;
        await offlineQueue.enqueue('orders.addItem', `${existing.data?.number ?? 'Pedido'} · ${item.quantity}× ${item.name}`, { orderId, line }, keeper.keyFor({ orderId, line }));
      }
      toast.show(sendToKitchen ? 'Sin conexión: los ítems se agregan solos al volver la red; después enviá a cocina' : 'Sin conexión: los ítems se agregan solos al volver la red', 'warning');
    }
    router.back();
  }

  async function submit(sendToKitchen: boolean) {
    if (!items.length || sending) return;
    setSending(sendToKitchen ? 'kitchen' : 'save');
    try {
      if (orderId == null) {
        const payload = { tableId, customerName: customer, observations: notes, lines: cartLines(items), sendToKitchen };
        const res = await ordersApi.create(payload, createKey.keyFor(payload));
        createKey.reset();
        await refresh();
        if (sendToKitchen && res.data.status === 'ABIERTO') toast.show('El pedido se guardó, pero no llegó a cocina. Tocá «Enviar a cocina» para reintentar.', 'warning');
        else toast.show(sendToKitchen ? 'Pedido enviado a cocina' : res.replayed ? 'El pedido ya estaba guardado' : 'Pedido guardado', 'success');
        router.replace({ pathname: '/orders/[id]', params: { id: String(res.data.id) } });
        return;
      }
      // Agregar ítems: una llamada por línea, cada una con su clave. Las que salen bien se quitan del carrito.
      for (const item of items) {
        let keeper = lineKeys.get(item.key);
        if (!keeper) {
          keeper = createIdempotencyKeeper();
          lineKeys.set(item.key, keeper);
        }
        const line = cartLines([item])[0]!;
        await ordersApi.addItem(orderId, line, keeper.keyFor({ orderId, line }));
        dispatch({ type: 'remove', key: item.key });
      }
      if (sendToKitchen) await ordersApi.sendToKitchen(orderId);
      await refresh();
      toast.show(sendToKitchen ? 'Ítems agregados y enviados a cocina' : 'Ítems agregados', 'success');
      router.back();
    } catch (e) {
      if (isOfflineError(e)) {
        await queueOffline(sendToKitchen);
        return;
      }
      await refresh();
      toast.show(errorMessage(e), 'danger');
    } finally {
      setSending(null);
    }
  }

  const title = orderId ? `Agregar a ${existing.data?.number ?? 'pedido'}` : 'Nuevo pedido';
  const head =
    orderId == null ? (
      <View style={{ gap: t.spacing.sm }}>
        <Select label="Mesa" value={tableId ?? 0} options={tableOptions} onChange={(v) => setTableId(v || null)} />
        {!tableId ? <Input label="Cliente (opcional)" value={customer} onChangeText={setCustomer} autoCapitalize="words" testID="order-customer" /> : null}
      </View>
    ) : null;

  const actions = (
    <View style={{ gap: t.spacing.sm }}>
      {orderId == null ? <Input label="Observaciones del pedido" value={notes} onChangeText={setNotes} multiline maxLength={5000} /> : null}
      <Button testID="order-submit-kitchen" label="Enviar a cocina" icon="flame-outline" fullWidth loading={sending === 'kitchen'} disabled={!items.length || sending !== null} onPress={() => void submit(true)} />
      <Button testID="order-submit" label={orderId ? 'Agregar sin enviar' : 'Guardar sin enviar'} variant="secondary" fullWidth loading={sending === 'save'} disabled={!items.length || sending !== null} onPress={() => void submit(false)} />
    </View>
  );

  const picker = <ProductPicker onPick={(o) => dispatch({ type: 'add', option: { key: o.key, productId: o.product.id, variantId: o.variantId, name: o.name, price: o.price } })} quantities={quantities} header={isTablet ? head : null} />;

  return (
    <>
      <Stack.Screen options={{ title }} />
      {isTablet ? (
        <View style={{ flex: 1, flexDirection: 'row', gap: t.spacing.lg, padding: t.spacing.lg, backgroundColor: t.colors.screen }}>
          <View style={{ flex: 3 }}>{picker}</View>
          <ScrollView style={{ flex: 2 }} contentContainerStyle={{ gap: t.spacing.md, padding: t.spacing.md, backgroundColor: t.colors.surface, borderRadius: t.radius.lg }}>
            <Surface>
              <Text variant="subtitle">Pedido</Text>
              <CartPanel items={items} dispatch={dispatch} />
              {actions}
            </Surface>
          </ScrollView>
        </View>
      ) : (
        <View style={{ flex: 1, backgroundColor: t.colors.screen, padding: t.spacing.md }}>
          {head}
          <View style={{ flex: 1, marginTop: t.spacing.sm }}>{picker}</View>
          <View style={{ position: 'absolute', left: t.spacing.md, right: t.spacing.md, bottom: t.spacing.md }}>
            <Button
              testID="order-open-cart"
              label={items.length ? `Ver pedido · ${cartCount(items)}` : 'Pedido vacío'}
              icon="cart-outline"
              fullWidth
              disabled={!items.length}
              onPress={() => setCartOpen(true)}
            />
          </View>
          <BottomSheet visible={cartOpen} onClose={() => setCartOpen(false)} title={`Pedido · ${cartCount(items)} ítems`}>
            <CartPanel items={items} dispatch={dispatch} />
            {actions}
          </BottomSheet>
        </View>
      )}
    </>
  );
}
