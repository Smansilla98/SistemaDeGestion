import { useCallback, useState } from 'react';
import { ActivityIndicator, FlatList, Pressable, RefreshControl, StyleSheet, View } from 'react-native';
import { useFocusEffect, useRouter, type Href } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { api, ApiError } from '../../src/api/client';
import type { FormSourceRow } from '../../src/api/types';
import { useAuth } from '../../src/auth/AuthContext';
import { hasModule, hasPermission } from '../../src/auth/permissions';
import { fx } from '../../src/theme';
import { AppText, PrimaryButton } from '../../src/ui/primitives';
import { FxHeader, Surface } from '../../src/ui/fintech';

function fmtDate(iso: string | null): string {
  if (!iso) return 'Nunca sincronizado';
  return new Date(iso).toLocaleString('es-AR', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
}

/** Formularios (planillas de Google) que alimentan contactos, inscripciones y agenda. */
export default function FormsScreen() {
  const router = useRouter();
  const { user } = useAuth();
  const allowed = hasModule(user, 'contacts') && hasPermission(user, 'contacts.read');
  const canCreate = hasPermission(user, 'contacts.write');
  const [rows, setRows] = useState<FormSourceRow[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    setError(null);
    try {
      setRows(await api.forms());
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'No se pudieron cargar los formularios');
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useFocusEffect(
    useCallback(() => {
      if (!allowed) return;
      setLoading(true);
      void load();
    }, [allowed, load]),
  );

  if (!allowed) {
    return (
      <View style={styles.root}>
        <FxHeader title="Formularios" subtitle="Sin acceso" onBack={() => router.back()} />
        <View style={styles.body}>
          <Surface>
            <AppText style={styles.muted}>No tenés permiso para ver los formularios.</AppText>
          </Surface>
        </View>
      </View>
    );
  }

  return (
    <View style={styles.root}>
      <FxHeader title="Formularios" subtitle="Planillas de inscripción" onBack={() => router.back()} />
      {canCreate ? (
        <View style={styles.body}>
          <PrimaryButton title="Nuevo formulario" icon="add-circle-outline" onPress={() => router.push('/forms/new' as Href)} />
        </View>
      ) : null}
      {loading ? <ActivityIndicator color={fx.brand} style={{ marginTop: 32 }} /> : null}
      {!loading && error ? (
        <View style={styles.body}>
          <Surface>
            <AppText weight="medium" style={styles.err}>{error}</AppText>
          </Surface>
        </View>
      ) : null}
      {!loading && !error && rows.length === 0 ? (
        <View style={styles.body}>
          <Surface>
            <AppText style={styles.muted}>
              No hay formularios cargados. Creá uno con el link de la planilla de Google.
            </AppText>
          </Surface>
        </View>
      ) : null}
      {!loading && !error && rows.length > 0 ? (
        <FlatList
          data={rows}
          keyExtractor={(item) => String(item.id)}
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
          renderItem={({ item }) => (
            <Pressable
              accessibilityRole="button"
              style={({ pressed }) => [styles.row, pressed && { opacity: 0.85 }]}
              onPress={() => router.push(`/forms/${item.id}` as Href)}
            >
              <View style={styles.rowMain}>
                <AppText weight="semibold" style={styles.title} numberOfLines={1}>{item.name}</AppText>
                <AppText style={styles.muted} numberOfLines={1}>
                  {item.target_label} · Última sincronización: {fmtDate(item.last_synced_at)}
                </AppText>
                {item.last_error ? (
                  <AppText style={styles.err} numberOfLines={2}>{item.last_error}</AppText>
                ) : null}
              </View>
              <View style={[styles.badge, item.pending_count > 0 ? styles.badgeOn : styles.badgeOff]}>
                <AppText weight="semibold" style={item.pending_count > 0 ? styles.badgeTextOn : styles.badgeTextOff}>
                  {item.pending_count} nuevas
                </AppText>
              </View>
              <Ionicons name="chevron-forward" size={18} color={fx.inkFaint} />
            </Pressable>
          )}
        />
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: fx.canvas },
  body: { paddingHorizontal: fx.space.md, paddingBottom: 56, gap: 12, paddingTop: 8 },
  row: {
    minHeight: 64,
    backgroundColor: fx.surface,
    borderRadius: fx.radius.md,
    paddingVertical: 12,
    paddingHorizontal: 14,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    marginBottom: 12,
  },
  rowMain: { flex: 1, gap: 2 },
  title: { fontSize: 15, color: fx.ink },
  muted: { color: fx.inkMuted, fontSize: 13, lineHeight: 18 },
  err: { color: fx.danger, fontSize: 13, lineHeight: 18 },
  badge: { borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4 },
  badgeOn: { backgroundColor: fx.brandSoft },
  badgeOff: { backgroundColor: fx.hairline },
  badgeTextOn: { color: fx.brand, fontSize: 12 },
  badgeTextOff: { color: fx.inkMuted, fontSize: 12 },
});
