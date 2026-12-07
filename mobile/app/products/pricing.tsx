import { useCallback, useMemo, useState } from 'react';
import { ActivityIndicator, Alert, FlatList, StyleSheet, TextInput, View } from 'react-native';
import { useFocusEffect, useRouter } from 'expo-router';
import { api, ApiError } from '../../src/api/client';
import type { PricingRow } from '../../src/api/types';
import { useAuth } from '../../src/auth/AuthContext';
import { hasPermission } from '../../src/auth/permissions';
import { fx } from '../../src/theme';
import { FxHeader, Surface } from '../../src/ui/fintech';
import { AppText, Field, PrimaryButton } from '../../src/ui/primitives';

/** Matriz de precios: edita precio y costo de varios productos y guarda todo junto. */
export default function PricingScreen() {
  const router = useRouter();
  const { user } = useAuth();
  const canManage = hasPermission(user, 'products.write');

  const [rows, setRows] = useState<PricingRow[]>([]);
  const [prices, setPrices] = useState<Record<number, string>>({});
  const [costs, setCosts] = useState<Record<number, string>>({});
  const [search, setSearch] = useState('');
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const r = await api.bulkPricing();
      setRows(r.rows);
      setPrices({});
      setCosts({});
      setError(null);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'No se pudo cargar la matriz de precios');
    } finally {
      setLoading(false);
    }
  }, []);

  useFocusEffect(useCallback(() => { void load(); }, [load]));

  const visible = useMemo(() => {
    const q = search.trim().toLowerCase();
    return q ? rows.filter((r) => r.name.toLowerCase().includes(q) || (r.category ?? '').toLowerCase().includes(q)) : rows;
  }, [rows, search]);

  const changed = useMemo(
    () => rows.filter((r) => prices[r.id] !== undefined || costs[r.id] !== undefined),
    [rows, prices, costs],
  );

  const save = () => {
    if (changed.length === 0) {
      Alert.alert('Sin cambios', 'No modificaste ningún precio.');
      return;
    }
    const items = changed.map((r) => {
      const price = prices[r.id] !== undefined && prices[r.id] !== '' ? Number(prices[r.id]) : r.price;
      const cost = costs[r.id] !== undefined && costs[r.id] !== '' ? Number(costs[r.id]) : r.cost_price;
      return { id: r.id, price, cost_price: cost ?? null, pricing_source: 'sale' as const };
    });
    Alert.alert('Guardar precios', `Se actualizan ${items.length} producto(s). ¿Continuar?`, [
      { text: 'Cancelar', style: 'cancel' },
      {
        text: 'Guardar',
        onPress: () =>
          void (async () => {
            setSaving(true);
            try {
              const r = await api.saveBulkPricing(items);
              Alert.alert('Precios guardados', `Actualizados: ${r.updated}.`);
              await load();
            } catch (e) {
              Alert.alert('No se pudo guardar', e instanceof ApiError ? e.message : 'Revisá la conexión y reintentá.');
            } finally {
              setSaving(false);
            }
          })(),
      },
    ]);
  };

  if (!canManage) {
    return (
      <View style={styles.root}>
        <FxHeader title="Precios" onBack={() => router.back()} />
        <AppText style={styles.message}>No tenés permiso para cambiar precios.</AppText>
      </View>
    );
  }

  return (
    <View style={styles.root}>
      <FxHeader title="Matriz de precios" subtitle={`${changed.length} cambios sin guardar`} onBack={() => router.back()} />
      <View style={styles.toolbar}>
        <Field label="Buscar" value={search} onChangeText={setSearch} placeholder="Producto o categoría" />
        {error ? <AppText style={styles.error}>{error}</AppText> : null}
      </View>
      {loading ? (
        <ActivityIndicator style={{ marginTop: 24 }} color={fx.brand} />
      ) : (
        <FlatList
          data={visible}
          keyExtractor={(r) => String(r.id)}
          contentContainerStyle={{ padding: fx.space.md, gap: 8, paddingBottom: 120 }}
          renderItem={({ item }) => (
            <Surface style={styles.row}>
              <View style={{ flex: 1 }}>
                <AppText weight="bold" style={{ color: fx.ink }}>{item.name}</AppText>
                <AppText style={styles.meta}>{item.category ?? 'Sin categoría'}</AppText>
              </View>
              <View style={styles.col}>
                <AppText style={styles.meta}>Costo</AppText>
                <TextInput
                  style={styles.input}
                  keyboardType="decimal-pad"
                  value={costs[item.id] ?? (item.cost_price !== null ? String(item.cost_price) : '')}
                  onChangeText={(v) => setCosts((c) => ({ ...c, [item.id]: v.replace(',', '.') }))}
                  placeholder="—"
                  placeholderTextColor={fx.inkFaint}
                />
              </View>
              <View style={styles.col}>
                <AppText style={styles.meta}>Precio</AppText>
                <TextInput
                  style={styles.input}
                  keyboardType="decimal-pad"
                  value={prices[item.id] ?? String(item.price)}
                  onChangeText={(v) => setPrices((p) => ({ ...p, [item.id]: v.replace(',', '.') }))}
                />
              </View>
            </Surface>
          )}
          ListEmptyComponent={<AppText style={styles.message}>No hay productos con ese criterio.</AppText>}
        />
      )}
      <View style={styles.footer}>
        <PrimaryButton title="Guardar precios" icon="save-outline" loading={saving} disabled={changed.length === 0} onPress={save} />
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: fx.canvas },
  toolbar: { paddingHorizontal: fx.space.md, gap: 8 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 8, padding: 10 },
  col: { width: 92, gap: 2 },
  meta: { color: fx.inkMuted, fontSize: 12 },
  input: {
    minHeight: 44, borderWidth: 1, borderColor: fx.inkFaint, borderRadius: 10,
    paddingHorizontal: 8, fontSize: 16, color: fx.ink, textAlign: 'right',
  },
  message: { padding: fx.space.md, color: fx.inkMuted, textAlign: 'center' },
  error: { color: fx.danger },
  footer: { position: 'absolute', left: 0, right: 0, bottom: 0, padding: fx.space.md, backgroundColor: fx.canvas },
});
