import { useCallback, useMemo, useState } from 'react';
import { ActivityIndicator, RefreshControl, ScrollView, StyleSheet, View } from 'react-native';
import { useFocusEffect, useRouter } from 'expo-router';
import { useIdempotencyKey } from '../src/api/idempotency';
import { api, ApiError } from '../src/api/client';
import type { ProductRow, QuickOrderRow, QuickOrdersPayload } from '../src/api/types';
import { useAuth } from '../src/auth/AuthContext';
import { hasPermission } from '../src/auth/permissions';
import { fx } from '../src/theme';
import { AppText, Chip, Field, PrimaryButton, SectionLabel } from '../src/ui/primitives';
import { FxHeader, Surface } from '../src/ui/fintech';

const MEDIOS = ['EFECTIVO', 'DEBITO', 'CREDITO', 'TRANSFERENCIA', 'QR', 'MERCADOPAGO'] as const;

const money = (n: number) => `$${n.toFixed(0)}`;

/**
 * Venta rápida: consumo inmediato, cobrado y cerrado en el acto (sin mesa).
 * Misma regla que la web: caja abierta, stock suficiente y pago que cubra el total.
 */
export default function QuickSaleScreen() {
  const router = useRouter();
  const { user } = useAuth();
  const allowed = hasPermission(user, 'orders.write') && hasPermission(user, 'cash.write');
  const idem = useIdempotencyKey('venta-rapida');

  const [products, setProducts] = useState<ProductRow[]>([]);
  const [quick, setQuick] = useState<QuickOrdersPayload | null>(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [loadError, setLoadError] = useState<string | null>(null);

  const [cart, setCart] = useState<Record<number, number>>({});
  const [customer, setCustomer] = useState('');
  const [medio, setMedio] = useState<(typeof MEDIOS)[number]>('EFECTIVO');
  const [amount, setAmount] = useState('');
  const [busy, setBusy] = useState(false);
  const [formError, setFormError] = useState<string | null>(null);
  const [success, setSuccess] = useState<string | null>(null);

  const load = useCallback(async () => {
    setLoadError(null);
    try {
      const [prods, q] = await Promise.all([api.products({ activeOnly: true }), api.quickOrders()]);
      setProducts(prods);
      setQuick(q);
    } catch (e) {
      setLoadError(e instanceof ApiError ? e.message : 'No se pudo cargar la venta rápida');
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useFocusEffect(
    useCallback(() => {
      if (!allowed) return;
      void load();
    }, [allowed, load]),
  );

  const lines = useMemo(
    () =>
      products
        .filter((p) => (cart[p.id] ?? 0) > 0)
        .map((p) => ({ product: p, qty: cart[p.id], subtotal: Number(p.price) * cart[p.id] })),
    [products, cart],
  );
  const total = lines.reduce((acc, l) => acc + l.subtotal, 0);

  const add = (p: ProductRow) => {
    setSuccess(null);
    setCart((c) => ({ ...c, [p.id]: (c[p.id] ?? 0) + 1 }));
  };
  const remove = (p: ProductRow) =>
    setCart((c) => {
      const next = { ...c, [p.id]: (c[p.id] ?? 0) - 1 };
      if (next[p.id] <= 0) delete next[p.id];
      return next;
    });

  const cobrar = async () => {
    setFormError(null);
    setSuccess(null);
    if (lines.length === 0) return setFormError('Agregá al menos un producto');
    if (customer.trim().length < 2) return setFormError('Poné el nombre del cliente (mínimo 2 letras)');
    const pagado = Number(amount || total);
    if (Number.isNaN(pagado) || pagado <= 0) return setFormError('Importe cobrado no válido');
    if (pagado < total - 0.01) return setFormError(`Falta cobrar ${money(total - pagado)}`);

    const body = {
      customer_name: customer.trim(),
      items: lines.map((l) => ({ product_id: l.product.id, quantity: l.qty })),
      payments: [{ payment_method: medio, amount: pagado }],
    };
    setBusy(true);
    try {
      const key = idem.keyFor(JSON.stringify(body));
      const r = await api.createQuickSale(body, key);
      idem.reset();
      setSuccess(`Venta #${r.number ?? r.order_id} registrada.${r.change > 0.01 ? ` Cambio: ${money(r.change)}.` : ''}`);
      setCart({});
      setCustomer('');
      setAmount('');
      await load();
    } catch (e) {
      setFormError(e instanceof ApiError ? e.message : 'No se pudo registrar la venta');
    } finally {
      setBusy(false);
    }
  };

  if (!allowed) {
    return (
      <View style={styles.root}>
        <FxHeader title="Venta rápida" onBack={() => router.back()} />
        <View style={styles.body}>
          <Surface>
            <AppText style={styles.muted}>No tenés permiso para registrar ventas rápidas.</AppText>
          </Surface>
        </View>
      </View>
    );
  }

  const cajaAbierta = quick?.caja_abierta != null;

  return (
    <View style={styles.root}>
      <FxHeader title="Venta rápida" subtitle="Consumo inmediato" onBack={() => router.back()} />
      {loading ? <ActivityIndicator color={fx.brand} style={{ marginTop: 32 }} /> : null}
      {loadError ? <AppText weight="medium" style={styles.err}>{loadError}</AppText> : null}
      {!loading && quick ? (
        <ScrollView
          contentContainerStyle={styles.body}
          refreshControl={
            <RefreshControl
              refreshing={refreshing}
              onRefresh={() => {
                setRefreshing(true);
                void load();
              }}
              tintColor={fx.brand}
            />
          }
        >
          {!cajaAbierta ? (
            <Surface>
              <AppText weight="medium" style={styles.err}>No hay caja abierta. Abrí una sesión de caja para vender.</AppText>
            </Surface>
          ) : null}
          {success ? <AppText weight="medium" style={styles.ok}>{success}</AppText> : null}

          <SectionLabel>Productos</SectionLabel>
          <View style={styles.chips}>
            {products.map((p) => {
              const qty = cart[p.id] ?? 0;
              return (
                <Chip
                  key={p.id}
                  label={qty > 0 ? `${p.name} · ${qty}` : `${p.name} · ${money(Number(p.price))}`}
                  selected={qty > 0}
                  onPress={() => add(p)}
                />
              );
            })}
          </View>

          {lines.length > 0 ? (
            <Surface>
              <AppText weight="bold" style={styles.section}>Pedido</AppText>
              {lines.map((l) => (
                <View key={l.product.id} style={styles.line}>
                  <AppText style={{ flex: 1 }}>{l.product.name} × {l.qty}</AppText>
                  <AppText>{money(l.subtotal)}</AppText>
                  <PrimaryButton title="−" variant="ghost" onPress={() => remove(l.product)} disabled={busy} />
                </View>
              ))}
              <AppText weight="bold" style={styles.total}>Total {money(total)}</AppText>
            </Surface>
          ) : null}

          <Field label="Cliente" value={customer} onChangeText={setCustomer} />
          <SectionLabel>Medio de pago</SectionLabel>
          <View style={styles.chips}>
            {MEDIOS.map((m) => (
              <Chip key={m} label={m} selected={medio === m} onPress={() => setMedio(m)} />
            ))}
          </View>
          <Field
            label={`Importe cobrado (vacío = ${money(total)})`}
            value={amount}
            onChangeText={setAmount}
            keyboardType="decimal-pad"
          />

          {formError ? <AppText weight="medium" style={styles.err}>{formError}</AppText> : null}
          <PrimaryButton
            title={busy ? 'Registrando…' : 'Cobrar y cerrar'}
            icon="checkmark-circle"
            onPress={() => void cobrar()}
            disabled={busy || !cajaAbierta || lines.length === 0}
            loading={busy}
          />

          <SectionLabel>Pedidos rápidos abiertos</SectionLabel>
          {quick.pedidos.length === 0 ? (
            <AppText style={styles.muted}>Ninguno. Las ventas se cierran al cobrarse.</AppText>
          ) : (
            quick.pedidos.map((o: QuickOrderRow) => (
              <Surface key={o.id}>
                <AppText weight="semibold">{o.customer_name ?? 'Sin nombre'} · {o.status}</AppText>
                <AppText style={styles.muted}>{o.items_count} ítems · {money(Number(o.total))}</AppText>
              </Surface>
            ))
          )}
        </ScrollView>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: fx.canvas },
  body: { paddingHorizontal: fx.space.md, paddingBottom: 56, gap: 10, paddingTop: 8 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  line: { flexDirection: 'row', alignItems: 'center', gap: 8, paddingVertical: 4 },
  total: { fontSize: 16, color: fx.ink, marginTop: 6 },
  section: { fontSize: 13, color: fx.inkMuted, textTransform: 'uppercase', letterSpacing: 0.6 },
  muted: { color: fx.inkMuted, fontSize: 13, lineHeight: 18 },
  ok: { color: fx.success, fontSize: 14 },
  err: { color: fx.danger, fontSize: 13 },
});
