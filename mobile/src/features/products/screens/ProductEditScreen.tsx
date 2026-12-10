import { useQuery } from '@tanstack/react-query';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Switch, View } from 'react-native';

import type { Cents } from '@/core/format/money';
import { MoneyInput } from '@/features/cash/components/MoneyInput';
import { catalogApi, type Product } from '@/features/catalog/api';
import { usePermission } from '@/features/access/useCapabilities';
import { isApiError } from '@/services/api/errors';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Badge, Button, Card, ChipGroup, ConfirmDialog, Input, ListRow, Loader, PriceDisplay, Screen, Select, Stepper, Text, useTheme } from '@/ui';

import { marginOf, type ProductInput, productsApi } from '../api';

export function ProductEditScreen() {
  const id = useLocalSearchParams<{ id: string }>().id;
  const isNew = id === 'new';
  const q = useQuery({ queryKey: ['products', 'detail', id], queryFn: () => productsApi.show(Number(id)), enabled: !isNew });
  if (!isNew && !q.data) return <Loader fullScreen />;
  return <ProductForm key={q.data?.id ?? 'new'} product={q.data ?? null} />;
}

function ProductForm({ product }: { product: Product | null }) {
  const t = useTheme();
  const router = useRouter();
  const canWrite = usePermission('products.write');
  const categories = useQuery({ queryKey: ['catalog', 'categories'], queryFn: catalogApi.categories });
  const [f, setF] = useState<ProductInput>({
    type: (product?.type as 'PRODUCT' | 'INSUMO') ?? 'PRODUCT',
    name: product?.name ?? '',
    categoryId: product?.categoryId ?? null,
    description: product?.description ?? '',
    price: product ? product.price : null,
    costPrice: product?.costPrice ?? null,
    hasStock: product?.hasStock ?? false,
    stockMinimum: product?.stockMinimum ?? 0,
    isActive: product?.isActive ?? true,
    unit: product?.unit ?? '',
  });
  const set = <K extends keyof ProductInput>(k: K, v: ProductInput[K]) => setF((p) => ({ ...p, [k]: v }));
  const [confirm, setConfirm] = useState<'delete' | null>(null);
  const save = useApiMutation(() => (product ? productsApi.update(product.id, f) : productsApi.create(f)), {
    invalidate: [['products'], ['catalog'], ['stock']],
    success: product ? 'Producto actualizado' : 'Producto creado',
    onSuccess: (r) => (product ? router.back() : router.replace({ pathname: '/products/[id]', params: { id: String(r.data.id) } })),
  });
  const remove = useApiMutation(() => productsApi.remove(product!.id), { invalidate: [['products'], ['catalog']], success: 'Producto eliminado', onSuccess: () => router.back() });
  const dup = useApiMutation(() => productsApi.duplicate(product!.id), {
    invalidate: [['products'], ['catalog']],
    success: (r) => r.message ?? 'Copia creada',
    onSuccess: (r) => router.replace({ pathname: '/products/[id]', params: { id: String(r.data.id) } }),
  });
  const fe = (k: string) => (isApiError(save.error) ? save.error.fieldError(k) : undefined);
  const margin = f.price != null ? marginOf(f.costPrice, f.price) : null;
  const valid = f.name.trim() && (f.type === 'INSUMO' ? !!f.unit?.trim() : f.price != null && !!f.categoryId);

  return (
    <Screen>
      <ChipGroup value={f.type} onChange={(v) => set('type', v)} options={[{ value: 'PRODUCT', label: 'A la venta' }, { value: 'INSUMO', label: 'Insumo' }]} />
      <Input label="Nombre" value={f.name} onChangeText={(v) => set('name', v)} error={fe('name')} editable={canWrite} testID="product-name" />
      <Select
        label="Categoría"
        value={f.categoryId ? String(f.categoryId) : ''}
        options={(categories.data ?? []).map((c) => ({ value: String(c.id), label: c.name }))}
        onChange={(v) => set('categoryId', v ? Number(v) : null)}
      />
      {fe('category_id') ? <Text tone="danger">{fe('category_id')}</Text> : null}
      {f.type === 'PRODUCT' ? (
        <>
          <MoneyInput label="Precio de venta" value={f.price} onChange={(v) => set('price', v)} error={fe('price')} testID="product-price" />
          <MoneyInput label="Costo (opcional)" value={f.costPrice} onChange={(v) => set('costPrice', v)} error={fe('cost_price')} hint={margin != null ? `Margen ${margin}%` : undefined} />
        </>
      ) : (
        <>
          <Input label="Unidad (kg, l, u…)" value={f.unit ?? ''} onChangeText={(v) => set('unit', v)} error={fe('unit')} />
          <MoneyInput label="Costo (opcional)" value={f.costPrice} onChange={(v) => set('costPrice', v)} error={fe('cost_price')} />
        </>
      )}
      <Input label="Descripción" value={f.description ?? ''} onChangeText={(v) => set('description', v)} multiline />
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
        <Switch value={f.hasStock} onValueChange={(v) => set('hasStock', v)} accessibilityLabel="Controlar stock" />
        <Text>Controlar stock</Text>
      </View>
      {f.hasStock ? <Stepper label="Stock mínimo" value={f.stockMinimum} onChange={(v) => set('stockMinimum', v)} min={0} max={100000} /> : null}
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
        <Switch value={f.isActive} onValueChange={(v) => set('isActive', v)} accessibilityLabel="Activo" />
        <Text>Activo (se puede vender)</Text>
      </View>
      {canWrite ? <Button label="Guardar" icon="save-outline" fullWidth disabled={!valid} loading={save.isPending} onPress={() => save.mutate(undefined)} testID="product-save" /> : null}
      {product && product.type !== 'INSUMO' ? <VariantsCard product={product} canWrite={canWrite} /> : null}
      {product && canWrite ? (
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: t.spacing.sm }}>
          <Button label="Duplicar" icon="copy-outline" variant="secondary" loading={dup.isPending} onPress={() => dup.mutate(undefined)} />
          <Button label="Eliminar" icon="trash-outline" variant="danger" onPress={() => setConfirm('delete')} />
        </View>
      ) : null}
      <ConfirmDialog
        visible={confirm === 'delete'}
        title="Eliminar producto"
        message="Si tiene ventas registradas, conviene desactivarlo en lugar de eliminarlo."
        confirmLabel="Eliminar"
        destructive
        loading={remove.isPending}
        onCancel={() => setConfirm(null)}
        onConfirm={() => remove.mutate(undefined, { onSettled: () => setConfirm(null) })}
      />
    </Screen>
  );
}

function VariantsCard({ product, canWrite }: { product: Product; canWrite: boolean }) {
  const t = useTheme();
  const [name, setName] = useState('');
  const [kind, setKind] = useState<'VARIANT' | 'EXTRA'>('VARIANT');
  const [price, setPrice] = useState<Cents | null>(null);
  const add = useApiMutation(() => productsApi.addVariant(product.id, { name, kind, price: price ?? 0 }), {
    invalidate: [['products'], ['catalog']],
    success: 'Agregado',
    onSuccess: () => {
      setName('');
      setPrice(null);
    },
  });
  const remove = useApiMutation((variantId: number) => productsApi.removeVariant(product.id, variantId), { invalidate: [['products'], ['catalog']], success: 'Quitado' });
  return (
    <Card>
      <Text variant="subtitle">Variantes y extras</Text>
      <Text variant="caption" tone="muted">
        Variante: reemplaza el precio (p. ej. “grande”). Extra: se suma al pedir.
      </Text>
      {product.variants.length === 0 ? <Text tone="muted">Sin variantes.</Text> : null}
      {product.variants.map((v) => (
        <ListRow
          key={v.id}
          title={v.name}
          subtitle={v.kind === 'EXTRA' ? 'Extra' : 'Variante'}
          right={
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
              {v.price != null ? <PriceDisplay cents={v.price} /> : null}
              {canWrite ? <Button label="Quitar" variant="ghost" onPress={() => remove.mutate(v.id)} /> : null}
            </View>
          }
        />
      ))}
      {canWrite ? (
        <View style={{ gap: t.spacing.sm, marginTop: t.spacing.sm }}>
          <ChipGroup value={kind} onChange={setKind} options={[{ value: 'VARIANT', label: 'Variante' }, { value: 'EXTRA', label: 'Extra' }]} />
          <Input label="Nombre" value={name} onChangeText={setName} />
          <MoneyInput label={kind === 'EXTRA' ? 'Precio adicional' : 'Precio'} value={price} onChange={setPrice} />
          <Badge label={kind === 'EXTRA' ? 'Se suma al precio del producto' : 'Precio final de la variante'} />
          <Button label="Agregar" icon="add" disabled={!name.trim() || price == null} loading={add.isPending} onPress={() => add.mutate(undefined)} />
        </View>
      ) : null}
    </Card>
  );
}
