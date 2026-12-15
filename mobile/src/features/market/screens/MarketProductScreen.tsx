import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { RefreshControl, ScrollView, Switch, View } from 'react-native';

import { formatDateTime } from '@/core/format/dates';
import { centsToInput } from '@/core/format/money';
import { FeatureScreen, NoAccess } from '@/features/access/NoAccess';
import { usePermission } from '@/features/access/useCapabilities';
import { isApiError } from '@/services/api/errors';
import { useIdempotencyKey } from '@/services/api/idempotency';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Badge, BottomSheet, Button, Card, ChipGroup, Input, ListRow, PriceDisplay, QueryView, Screen, Select, Text, useTheme } from '@/ui';

import { fmtQty, marketApi, type MarketProductDetail, MOVEMENT_TYPES, type MovementType, parseQty, priceForApi, type ProductInput } from '../api';
import { mk, useEntrepreneurs, useMarketProduct } from '../hooks';

/** Producto del mercado: alta (id = "new"), ficha con stock y movimientos, edición y movimiento manual. */
export function MarketProductScreen() {
  const id = useLocalSearchParams<{ id: string }>().id;
  const canCreate = usePermission('market.create');
  return (
    <FeatureScreen feature="market">
      {id === 'new' ? canCreate ? <ProductForm product={null} onDone={() => undefined} /> : <NoAccess /> : <ProductDetail id={Number(id)} />}
    </FeatureScreen>
  );
}

function ProductDetail({ id }: { id: number }) {
  const t = useTheme();
  const query = useMarketProduct(id);
  const [editing, setEditing] = useState(false);
  const [moving, setMoving] = useState(false);

  return (
    <ScrollView
      style={{ backgroundColor: t.colors.background }}
      contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.md, maxWidth: 900, width: '100%', alignSelf: 'center' }}
      refreshControl={<RefreshControl refreshing={query.isRefetching} onRefresh={() => void query.refetch()} />}
    >
      <QueryView query={query} loadingLabel="Cargando producto…">
        {(p) =>
          editing ? (
            <ProductForm product={p} onDone={() => setEditing(false)} embedded />
          ) : (
            <>
              <View style={{ gap: t.spacing.xs }}>
                <Text variant="title">{p.name}</Text>
                <Text tone="muted">{[p.entrepreneur?.business_name, p.category].filter(Boolean).join(' · ') || 'Sin emprendedor'}</Text>
                <View style={{ flexDirection: 'row', gap: t.spacing.sm }}>
                  {p.is_low ? <Badge label="Stock bajo" tone="warning" /> : null}
                  {!p.is_active ? <Badge label="Inactivo" /> : null}
                </View>
              </View>
              <Card>
                <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                  <Text tone="muted">Precio</Text>
                  <PriceDisplay cents={p.price_cents} variant="subtitle" />
                </View>
                <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                  <Text tone="muted">Stock</Text>
                  <Text variant="subtitle" testID="product-stock">
                    {fmtQty(p.stock_quantity)} {p.unit}
                  </Text>
                </View>
                <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                  <Text tone="muted">Stock mínimo</Text>
                  <Text>{p.min_stock === null ? '—' : `${fmtQty(p.min_stock)} ${p.unit}`}</Text>
                </View>
              </Card>
              {p.can.update ? (
                <View style={{ flexDirection: 'row', gap: t.spacing.sm, flexWrap: 'wrap' }}>
                  <Button label="Registrar movimiento" icon="swap-vertical-outline" onPress={() => setMoving(true)} testID="product-move" />
                  <Button label="Editar" icon="create-outline" variant="secondary" onPress={() => setEditing(true)} testID="product-edit" />
                </View>
              ) : null}
              <Text variant="subtitle">Últimos movimientos</Text>
              {p.movements.length ? (
                <Card>
                  {p.movements.map((m) => (
                    <ListRow
                      key={m.id}
                      title={`${m.type_label ?? m.type}: ${m.quantity < 0 ? '−' : '+'}${fmtQty(Math.abs(m.quantity))}`}
                      subtitle={[formatDateTime(m.created_at), `queda ${fmtQty(m.balance_after)}`, m.user, m.note].filter(Boolean).join(' · ')}
                    />
                  ))}
                </Card>
              ) : (
                <Text tone="muted">Sin movimientos todavía. Cargá stock con un ingreso o una consignación.</Text>
              )}
              {moving ? <MovementSheet product={p} onClose={() => setMoving(false)} /> : null}
            </>
          )
        }
      </QueryView>
    </ScrollView>
  );
}

function MovementSheet({ product, onClose }: { product: MarketProductDetail; onClose: () => void }) {
  const keys = useIdempotencyKey();
  const [type, setType] = useState<MovementType>('INGRESO');
  const [qty, setQty] = useState('');
  const [note, setNote] = useState('');
  const quantity = parseQty(qty);
  const error = quantity === null || quantity <= 0 ? 'Indicá una cantidad mayor a cero.' : undefined;
  const save = useApiMutation(
    (v: { type: MovementType; quantity: number; note: string }) => marketApi.movement(product.id, v, keys.keyFor({ p: product.id, ...v })),
    {
      invalidate: [mk.all],
      success: 'Movimiento registrado',
      onSuccess: () => {
        keys.reset();
        onClose();
      },
    },
  );
  const fe = isApiError(save.error) ? (save.error.fieldError('quantity') ?? save.error.fieldError('type')) : undefined;
  return (
    <BottomSheet visible onClose={onClose} title={`Movimiento: ${product.name}`}>
      <View style={{ gap: 12 }}>
        <ChipGroup testIDPrefix="move-type" value={type} onChange={setType} options={(Object.keys(MOVEMENT_TYPES) as MovementType[]).map((k) => ({ value: k, label: MOVEMENT_TYPES[k] }))} />
        <Input label={`Cantidad (${product.unit})`} value={qty} onChangeText={setQty} keyboardType="decimal-pad" error={qty ? (error ?? fe) : fe} testID="move-qty" />
        <Input label="Nota (opcional)" value={note} onChangeText={setNote} maxLength={255} />
        <Button label="Registrar" fullWidth disabled={!!error} loading={save.isPending} onPress={() => save.mutate({ type, quantity: quantity ?? 0, note })} testID="move-save" />
      </View>
    </BottomSheet>
  );
}

function ProductForm({ product, onDone, embedded = false }: { product: MarketProductDetail | null; onDone: () => void; embedded?: boolean }) {
  const t = useTheme();
  const router = useRouter();
  const keys = useIdempotencyKey();
  const ents = useEntrepreneurs();
  const [f, setF] = useState<ProductInput>({
    name: product?.name ?? '',
    category: product?.category ?? '',
    unit: product?.unit ?? 'u',
    price: product ? centsToInput(product.price_cents) : '',
    min_stock: product?.min_stock != null ? String(product.min_stock).replace('.', ',') : '',
    entrepreneur_id: product?.entrepreneur?.id ?? null,
    is_active: product?.is_active ?? true,
  });
  const set = <K extends keyof ProductInput>(k: K, v: ProductInput[K]) => setF((p) => ({ ...p, [k]: v }));
  const save = useApiMutation((input: ProductInput) => marketApi.saveProduct(product?.id ?? null, input, keys.keyFor(input)), {
    invalidate: [mk.all],
    success: (r) => r.message ?? (product ? 'Producto actualizado' : 'Producto creado'),
    toastErrors: true,
    onSuccess: (r) => {
      keys.reset();
      if (product) onDone();
      else router.replace({ pathname: '/market/products/[id]', params: { id: String(r.data.id) } });
    },
  });
  const fe = (k: string) => (isApiError(save.error) ? save.error.fieldError(k) : undefined);
  const local = {
    name: f.name.trim() ? undefined : 'El nombre es obligatorio.',
    unit: f.unit.trim() ? undefined : 'La unidad es obligatoria.',
    price: priceForApi(f.price) === null ? 'Escribí un precio válido (ej. 1500 o 1500,50).' : undefined,
    min_stock: f.min_stock.trim() && parseQty(f.min_stock) === null ? 'Número inválido.' : undefined,
  };
  const valid = !local.name && !local.unit && !local.price && !local.min_stock;

  const body = (
    <>
      <Text variant="title">{product ? `Editar ${product.name}` : 'Nuevo producto'}</Text>
      <Input label="Nombre" value={f.name} onChangeText={(v) => set('name', v)} error={fe('name')} maxLength={255} testID="product-name" />
      {!product ? (
        <Select
          label="Emprendedor"
          value={f.entrepreneur_id ?? 0}
          options={[{ value: 0, label: 'Sin emprendedor (del espacio)' }, ...(ents.data?.entrepreneurs ?? []).map((e) => ({ value: e.id, label: e.business_name }))]}
          onChange={(v) => set('entrepreneur_id', v === 0 ? null : v)}
          error={fe('entrepreneur_id')}
        />
      ) : null}
      <Input label="Categoría" value={f.category} onChangeText={(v) => set('category', v)} maxLength={60} />
      <View style={{ flexDirection: 'row', gap: t.spacing.sm }}>
        <View style={{ flex: 1 }}>
          <Input label="Unidad" value={f.unit} onChangeText={(v) => set('unit', v)} maxLength={20} error={f.unit ? fe('unit') : local.unit} />
        </View>
        <View style={{ flex: 1 }}>
          <Input label="Precio ($)" value={f.price} onChangeText={(v) => set('price', v)} keyboardType="decimal-pad" error={f.price ? (local.price ?? fe('price')) : fe('price')} testID="product-price" />
        </View>
      </View>
      <Input label="Stock mínimo (opcional)" value={f.min_stock} onChangeText={(v) => set('min_stock', v)} keyboardType="decimal-pad" error={local.min_stock ?? fe('min_stock')} hint="Avisa cuando el stock baja de este número." />
      {product ? (
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
          <Switch value={f.is_active} onValueChange={(v) => set('is_active', v)} accessibilityLabel="Producto activo" />
          <Text>Activo (se puede vender y pedir)</Text>
        </View>
      ) : (
        <Text tone="muted">El stock se carga después con un ingreso o una consignación.</Text>
      )}
      <Button label="Guardar" icon="save-outline" fullWidth disabled={!valid} loading={save.isPending} onPress={() => save.mutate(f)} testID="product-save" />
      {product ? <Button label="Cancelar" variant="ghost" onPress={onDone} /> : null}
    </>
  );
  return embedded ? body : <Screen>{body}</Screen>;
}
