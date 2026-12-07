import { useCallback, useMemo, useState } from 'react';
import { ActivityIndicator, Alert, FlatList, StyleSheet, TextInput, View } from 'react-native';
import { useFocusEffect, useRouter } from 'expo-router';
import { api, ApiError } from '../../src/api/client';
import type { StockConteoRow } from '../../src/api/types';
import { useAuth } from '../../src/auth/AuthContext';
import { hasPermission } from '../../src/auth/permissions';
import { font, fx } from '../../src/theme';
import { FxHeader, Surface } from '../../src/ui/fintech';
import { AppText, Field, PrimaryButton } from '../../src/ui/primitives';

/**
 * Conteo de inventario: se carga lo contado en el local. Sólo se ajustan los productos con
 * cantidad escrita y diferencia; los vacíos no se tocan (misma regla que la web).
 */
export default function StockConteoScreen() {
  const { user } = useAuth();
  const router = useRouter();
  const allowed = hasPermission(user, 'stock.write');

  const [rows, setRows] = useState<StockConteoRow[]>([]);
  const [counts, setCounts] = useState<Record<number, string>>({});
  const [search, setSearch] = useState('');
  const [nota, setNota] = useState('');
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    if (!allowed) return;
    setLoading(true);
    try {
      const r = await api.stockConteo();
      setRows(r.rows);
      setCounts({});
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'No se pudo cargar el conteo');
    } finally {
      setLoading(false);
    }
  }, [allowed]);

  useFocusEffect(useCallback(() => { void load(); }, [load]));

  const visible = useMemo(() => {
    const q = search.trim().toLowerCase();
    return q ? rows.filter((r) => r.name.toLowerCase().includes(q)) : rows;
  }, [rows, search]);

  const pendientes = Object.values(counts).filter((v) => v.trim() !== '').length;

  const save = () => {
    const contados: Record<number, number> = {};
    for (const [id, v] of Object.entries(counts)) {
      if (v.trim() !== '') contados[Number(id)] = Math.max(0, Math.trunc(Number(v)));
    }
    if (Object.keys(contados).length === 0) {
      Alert.alert('Nada para guardar', 'Escribí al menos una cantidad contada.');
      return;
    }
    Alert.alert('Guardar conteo', `Se ajustan ${Object.keys(contados).length} producto(s) con cantidad escrita. ¿Continuar?`, [
      { text: 'Cancelar', style: 'cancel' },
      {
        text: 'Guardar',
        onPress: () => {
          void (async () => {
            setSaving(true);
            try {
              const r = await api.stockConteoSave(contados, nota.trim() || undefined);
              Alert.alert('Conteo guardado', r.ajustados === 0 ? 'No hubo diferencias.' : `Ajustados: ${r.ajustados}.`);
              await load();
            } catch (e) {
              Alert.alert('No se pudo guardar', e instanceof ApiError ? e.message : 'Revisá la conexión y reintentá.');
            } finally {
              setSaving(false);
            }
          })();
        },
      },
    ]);
  };

  if (!allowed) {
    return (
      <View style={styles.root}>
        <FxHeader title="Conteo" onBack={() => router.back()} />
        <AppText style={styles.message}>No tenés permiso para hacer el conteo de inventario.</AppText>
      </View>
    );
  }

  return (
    <View style={styles.root}>
      <FxHeader title="Conteo de inventario" subtitle={`${pendientes} con cantidad escrita`} onBack={() => router.back()} />
      <View style={styles.toolbar}>
        <Field label="Buscar producto" value={search} onChangeText={setSearch} placeholder="Ej. Fernet" />
        <Field label="Nota (opcional)" value={nota} onChangeText={setNota} placeholder="Ej. Cierre de julio" />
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
                <AppText style={styles.meta}>
                  {item.category ?? 'Sin categoría'} · en sistema: {item.actual}
                </AppText>
              </View>
              <TextInput
                style={styles.input}
                keyboardType="number-pad"
                placeholder="Contado"
                placeholderTextColor={fx.inkFaint}
                value={counts[item.id] ?? ''}
                onChangeText={(v) => setCounts((c) => ({ ...c, [item.id]: v.replace(/[^0-9]/g, '') }))}
              />
            </Surface>
          )}
          ListEmptyComponent={<AppText style={styles.message}>No hay productos con stock controlado.</AppText>}
        />
      )}
      <View style={styles.footer}>
        <PrimaryButton title="Guardar conteo" icon="save-outline" loading={saving} onPress={save} />
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: fx.canvas },
  toolbar: { paddingHorizontal: fx.space.md, gap: 8 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 12 },
  meta: { color: fx.inkMuted, fontSize: 13 },
  input: {
    width: 96, minHeight: 48, borderWidth: 1, borderColor: fx.inkFaint, borderRadius: 10,
    paddingHorizontal: 10, fontSize: 16, textAlign: 'center', color: fx.ink, fontFamily: font.regular,
  },
  message: { padding: fx.space.md, color: fx.inkMuted, textAlign: 'center' },
  error: { color: fx.danger },
  footer: { position: 'absolute', left: 0, right: 0, bottom: 0, padding: fx.space.md, backgroundColor: fx.canvas },
});
