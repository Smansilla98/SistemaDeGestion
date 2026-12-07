import { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, FlatList, Pressable, StyleSheet, View } from 'react-native';
import { useFocusEffect, useRouter } from 'expo-router';
import type { Href } from 'expo-router';
import { api, ApiError } from '../../src/api/client';
import type { ContactRow } from '../../src/api/types';
import { useAuth } from '../../src/auth/AuthContext';
import { hasPermission } from '../../src/auth/permissions';
import { fx } from '../../src/theme';
import { FxHeader, Surface } from '../../src/ui/fintech';
import { AppText, Field, PrimaryButton } from '../../src/ui/primitives';

/** Contactos de la organización: búsqueda, filtro por tipo y alta/edición. */
export default function ContactsScreen() {
  const router = useRouter();
  const { user } = useAuth();
  const canWrite = hasPermission(user, 'contacts.write');

  const [rows, setRows] = useState<ContactRow[]>([]);
  const [q, setQ] = useState('');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async (term: string) => {
    setLoading(true);
    try {
      const r = await api.contacts({ q: term.trim() || undefined });
      setRows(r.data);
      setError(null);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'No se pudieron cargar los contactos');
    } finally {
      setLoading(false);
    }
  }, []);

  // Búsqueda con pequeña espera para no pedir en cada tecla.
  useEffect(() => {
    const t = setTimeout(() => void load(q), 250);
    return () => clearTimeout(t);
  }, [q, load]);

  useFocusEffect(useCallback(() => { void load(q); }, [load, q]));

  return (
    <View style={styles.root}>
      <FxHeader title="Contactos" subtitle={`${rows.length} resultados`} onBack={() => router.back()} />
      <View style={styles.toolbar}>
        <Field label="Buscar" value={q} onChangeText={setQ} placeholder="Nombre, alias, email o teléfono" />
        {canWrite ? (
          <PrimaryButton title="Nuevo contacto" icon="person-add-outline" onPress={() => router.push('/contacts/form' as Href)} />
        ) : null}
        {error ? <AppText style={styles.error}>{error}</AppText> : null}
      </View>
      {loading && rows.length === 0 ? (
        <ActivityIndicator style={{ marginTop: 24 }} color={fx.brand} />
      ) : (
        <FlatList
          data={rows}
          keyExtractor={(c) => String(c.id)}
          contentContainerStyle={{ padding: fx.space.md, gap: 8, paddingBottom: 48 }}
          renderItem={({ item }) => (
            <Pressable
              onPress={() => router.push(`/contacts/form?id=${item.id}` as Href)}
              disabled={!canWrite}
              accessibilityRole="button"
            >
              <Surface style={styles.row}>
                <View style={{ flex: 1 }}>
                  <AppText weight="bold" style={{ color: fx.ink }}>{item.name}</AppText>
                  <AppText style={styles.meta}>
                    {item.kind_label}
                    {item.tags.length ? ` · ${item.tags.join(', ')}` : ''}
                    {item.is_active ? '' : ' · inactivo'}
                  </AppText>
                  {item.phone || item.email ? <AppText style={styles.meta}>{[item.phone, item.email].filter(Boolean).join(' · ')}</AppText> : null}
                </View>
              </Surface>
            </Pressable>
          )}
          ListEmptyComponent={<AppText style={styles.message}>No hay contactos con ese criterio.</AppText>}
        />
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: fx.canvas },
  toolbar: { paddingHorizontal: fx.space.md, gap: 8 },
  row: { flexDirection: 'row', alignItems: 'center', padding: 12 },
  meta: { color: fx.inkMuted, fontSize: 13 },
  message: { padding: fx.space.md, color: fx.inkMuted, textAlign: 'center' },
  error: { color: fx.danger },
});
