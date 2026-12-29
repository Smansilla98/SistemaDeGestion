import { useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useReducer, useState } from 'react';
import { ScrollView, View } from 'react-native';

import { formatCents } from '@/core/format/money';
import { ProductPicker } from '@/features/catalog/components/ProductPicker';
import { cartCount, cartLines, cartReducer, cartTotal } from '@/features/orders/cart';
import { CartPanel } from '@/features/orders/components/CartPanel';
import { useIdempotencyKey } from '@/services/api/idempotency';
import { qk } from '@/services/query/keys';
import { errorMessage } from '@/services/query/useApiMutation';
import { BottomSheet, Button, EmptyState, Input, Text, useIsTablet, useTheme, useToast, Surface } from '@/ui';

import { cashApi, type PaymentInput, paymentPlan } from '../api';
import { PaymentEditor } from '../components/PaymentEditor';
import { usePaymentMethods, useQuickOrders } from '../hooks';

/** Venta rápida (mostrador): productos + cobro en un paso, sin mesa (`POST quick-orders`). */
export function QuickSaleScreen() {
  const t = useTheme();
  const router = useRouter();
  const toast = useToast();
  const isTablet = useIsTablet();
  const queryClient = useQueryClient();
  const methods = usePaymentMethods();
  const quick = useQuickOrders();
  const [items, dispatch] = useReducer(cartReducer, []);
  const [customer, setCustomer] = useState('');
  const [payments, setPayments] = useState<PaymentInput[] | null>(null);
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const key = useIdempotencyKey();
  const total = cartTotal(items);
  const list = payments ?? [{ method: 'EFECTIVO', amount: total }];
  const plan = paymentPlan(total, list);
  const noCash = quick.data && !quick.data.caja_abierta;

  async function sell() {
    setBusy(true);
    try {
      const body = { customerName: customer, lines: cartLines(items), payments: list };
      const res = await cashApi.quickSale(body, key.keyFor(body));
      key.reset();
      dispatch({ type: 'clear' });
      setPayments(null);
      setCustomer('');
      setOpen(false);
      await Promise.all([qk.cash, qk.orders, qk.catalog].map((queryKey) => queryClient.invalidateQueries({ queryKey })));
      toast.show(`Venta ${res.data.number} registrada${res.data.change ? `. Vuelto: ${formatCents(res.data.change)}` : ''}`, 'success');
    } catch (e) {
      toast.show(errorMessage(e), 'danger');
    } finally {
      setBusy(false);
    }
  }

  if (noCash) {
    return <EmptyState title="No hay caja abierta" message="La venta rápida cobra en el momento: abrí la caja primero." icon="wallet-outline" actionLabel="Ir a caja" onAction={() => router.push('/cash')} />;
  }

  const checkout = (
    <View style={{ gap: t.spacing.md }}>
      <Input label="Cliente" value={customer} onChangeText={setCustomer} autoCapitalize="words" placeholder="Nombre para llamar el pedido" testID="quick-customer" error={customer && customer.trim().length < 2 ? 'Mínimo 2 letras' : undefined} />
      <CartPanel items={items} dispatch={dispatch} />
      {items.length ? <PaymentEditor total={total} methods={methods.data ?? []} payments={list} onChange={setPayments} /> : null}
      <Button testID="quick-confirm" label={`Cobrar ${formatCents(total)}`} icon="flash" fullWidth disabled={!items.length || customer.trim().length < 2 || !!plan.error || busy} loading={busy} onPress={() => void sell()} />
    </View>
  );

  const pending = quick.data?.pedidos ?? [];
  const pendingList = pending.length ? (
    <View style={{ gap: t.spacing.xs }}>
      <Text variant="label" tone="muted">
        Ventas rápidas en curso: {pending.map((p) => `${p.customer_name ?? p.number}`).join(', ')}
      </Text>
    </View>
  ) : null;

  const picker = <ProductPicker onPick={(o) => dispatch({ type: 'add', option: { key: o.key, productId: o.product.id, variantId: o.variantId, name: o.name, price: o.price } })} header={pendingList} />;

  return isTablet ? (
    <View style={{ flex: 1, flexDirection: 'row', gap: t.spacing.lg, padding: t.spacing.lg, backgroundColor: t.colors.screen }}>
      <View style={{ flex: 3 }}>{picker}</View>
      <ScrollView style={{ flex: 2 }} contentContainerStyle={{ padding: t.spacing.md, backgroundColor: t.colors.surface, borderRadius: t.radius.lg }}>
        <Surface>{checkout}</Surface>
      </ScrollView>
    </View>
  ) : (
    <View style={{ flex: 1, padding: t.spacing.md, backgroundColor: t.colors.screen }}>
      {picker}
      <View style={{ position: 'absolute', left: t.spacing.md, right: t.spacing.md, bottom: t.spacing.md }}>
        <Button testID="quick-open" label={items.length ? `Cobrar · ${cartCount(items)} ítems · ${formatCents(total)}` : 'Elegí productos'} icon="cart-outline" fullWidth disabled={!items.length} onPress={() => setOpen(true)} />
      </View>
      <BottomSheet visible={open} onClose={() => setOpen(false)} title="Venta rápida">
        {checkout}
      </BottomSheet>
    </View>
  );
}
