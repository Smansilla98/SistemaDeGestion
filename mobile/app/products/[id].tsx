import { useCallback, useState } from 'react';
import { ActivityIndicator, ScrollView, StyleSheet, View } from 'react-native';
import { Alert } from 'react-native';
import { useFocusEffect, useLocalSearchParams, useRouter } from 'expo-router';
import type { Href } from 'expo-router';
import { api, ApiError } from '../../src/api/client';
import type { ProductVariant } from '../../src/api/types';
import { useAuth } from '../../src/auth/AuthContext';
import { hasPermission } from '../../src/auth/permissions';
import { colors, space } from '../../src/theme';
import {
  AppText,
  Chip,
  Field,
  PageHeader,
  PrimaryButton,
  SectionLabel,
} from '../../src/ui/primitives';

export default function EditProductScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const router = useRouter();
  const [categories, setCategories] = useState<Array<{ id: number; name: string }>>([]);
  const [name, setName] = useState('');
  const [price, setPrice] = useState('');
  const [categoryId, setCategoryId] = useState<number | null>(null);
  const [hasStock, setHasStock] = useState(true);
  const [stockMin, setStockMin] = useState('0');
  const [isActive, setIsActive] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [loading, setLoading] = useState(true);
  const { user } = useAuth();
  const canWrite = hasPermission(user, 'products.write');
  const [variants, setVariants] = useState<ProductVariant[]>([]);
  const [varName, setVarName] = useState('');
  const [varPrice, setVarPrice] = useState('');
  const [varKind, setVarKind] = useState<'VARIANT' | 'EXTRA'>('VARIANT');
  const [duplicating, setDuplicating] = useState(false);

  const duplicate = () => {
    if (!id) return;
    Alert.alert('Duplicar producto', 'Se crea una copia para revisar nombre y precio. ¿Continuar?', [
      { text: 'Cancelar', style: 'cancel' },
      {
        text: 'Duplicar',
        onPress: () =>
          void (async () => {
            setDuplicating(true);
            try {
              const copia = await api.duplicateProduct(Number(id));
              router.replace(`/products/${copia.id}` as Href);
            } catch (e) {
              setError(e instanceof ApiError ? e.message : 'No se pudo duplicar');
            } finally {
              setDuplicating(false);
            }
          })(),
      },
    ]);
  };

  const addVariant = async () => {
    if (!id || !varName.trim()) return;
    const value = Number(varPrice);
    if (Number.isNaN(value) || value < 0) {
      setError('Precio de la variante no válido');
      return;
    }
    try {
      await api.addVariant(Number(id), { name: varName.trim(), kind: varKind, price: value });
      setVarName('');
      setVarPrice('');
      const product = await api.product(Number(id));
      setVariants(product.variants ?? []);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'No se pudo agregar la variante');
    }
  };

  const removeVariant = (v: ProductVariant) => {
    Alert.alert('Quitar variante', `¿Quitar «${v.name}»? Si ya tuvo ventas se desactiva.`, [
      { text: 'Cancelar', style: 'cancel' },
      {
        text: 'Quitar',
        style: 'destructive',
        onPress: () =>
          void (async () => {
            try {
              await api.removeVariant(Number(id), v.id);
              setVariants((cur) => cur.filter((x) => x.id !== v.id));
            } catch (e) {
              setError(e instanceof ApiError ? e.message : 'No se pudo quitar la variante');
            }
          })(),
      },
    ]);
  };

  useFocusEffect(
    useCallback(() => {
      void (async () => {
        if (!id) return;
        setLoading(true);
        setError(null);
        try {
          const [cats, product] = await Promise.all([api.categories(), api.product(Number(id))]);
          setCategories(Array.isArray(cats) ? cats : []);
          setName(product.name ?? '');
          setPrice(String(product.price ?? ''));
          setCategoryId(product.category_id ?? cats?.[0]?.id ?? null);
          setHasStock(product.has_stock !== false);
          setStockMin(String(product.stock_minimum ?? 0));
          setIsActive(product.is_active !== false);
          setVariants(product.variants ?? []);
        } catch (e) {
          setError(e instanceof ApiError ? e.message : 'Error al cargar');
        } finally {
          setLoading(false);
        }
      })();
    }, [id]),
  );

  const submit = async () => {
    if (!name.trim()) {
      setError('Nombre requerido');
      return;
    }
    const value = Number(price);
    if (Number.isNaN(value) || value < 0) {
      setError('Precio inválido');
      return;
    }
    setBusy(true);
    setError(null);
    try {
      await api.updateProduct(Number(id), {
        name: name.trim(),
        price: value,
        category_id: categoryId,
        has_stock: hasStock,
        stock_minimum: Number(stockMin) || 0,
        is_active: isActive,
      });
      router.replace('/products' as Href);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'No se pudo guardar');
    } finally {
      setBusy(false);
    }
  };

  if (loading) {
    return <ActivityIndicator style={{ marginTop: 40 }} color={colors.teal500} />;
  }

  return (
    <View style={styles.root}>
      <PageHeader title="Editar producto" subtitle={`#${id}`} icon="create" />
      <ScrollView contentContainerStyle={{ padding: space.lg, paddingBottom: 40, gap: 8 }}>
        <PrimaryButton title="Volver" variant="ghost" onPress={() => router.back()} />
        <Field label="Nombre" value={name} onChangeText={setName} />
        <Field
          label="Precio"
          value={price}
          onChangeText={setPrice}
          keyboardType="decimal-pad"
        />
        <SectionLabel>Categoría</SectionLabel>
        <View style={styles.row}>
          {categories.map((c) => (
            <Chip
              key={c.id}
              label={c.name}
              selected={categoryId === c.id}
              onPress={() => setCategoryId(c.id)}
            />
          ))}
        </View>
        <Chip
          label={hasStock ? 'Con stock' : 'Sin stock'}
          selected={hasStock}
          onPress={() => setHasStock((v) => !v)}
        />
        {hasStock ? (
          <Field
            label="Stock mínimo"
            value={stockMin}
            onChangeText={setStockMin}
            keyboardType="number-pad"
          />
        ) : null}
        <Chip
          label={isActive ? 'Activo' : 'Inactivo'}
          selected={isActive}
          onPress={() => setIsActive((v) => !v)}
        />
        {error ? (
          <AppText weight="medium" style={{ color: colors.danger }}>
            {error}
          </AppText>
        ) : null}
        <PrimaryButton
          title="Guardar cambios"
          icon="checkmark-circle"
          loading={busy}
          onPress={() => void submit()}
        />
        {canWrite ? (
          <PrimaryButton title="Duplicar producto" variant="outline" icon="copy-outline" loading={duplicating} onPress={duplicate} />
        ) : null}
        {canWrite ? (
          <>
            <SectionLabel>Variantes y extras</SectionLabel>
            {variants.length === 0 ? (
              <AppText style={{ color: colors.gray500 }}>Sin variantes. Las variantes definen el precio (ej. sabores).</AppText>
            ) : null}
            {variants.map((v) => (
              <PrimaryButton key={v.id} title={`${v.name} · $${Number(v.price).toFixed(0)} · quitar`} variant="ghost" onPress={() => removeVariant(v)} />
            ))}
            <Field label="Nombre de la variante" value={varName} onChangeText={setVarName} />
            <Field label="Precio" keyboardType="decimal-pad" value={varPrice} onChangeText={setVarPrice} />
            <Chip label="Variante" selected={varKind === 'VARIANT'} onPress={() => setVarKind('VARIANT')} />
            <Chip label="Extra" selected={varKind === 'EXTRA'} onPress={() => setVarKind('EXTRA')} />
            <PrimaryButton title="Agregar variante" variant="outline" onPress={() => void addVariant()} />
          </>
        ) : null}
      </ScrollView>
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: 'transparent' },
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
});
