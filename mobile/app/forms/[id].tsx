import { useCallback, useState } from 'react';
import { ActivityIndicator, Alert, ScrollView, StyleSheet, View } from 'react-native';
import { useFocusEffect, useLocalSearchParams, useRouter } from 'expo-router';
import { api, ApiError } from '../../src/api/client';
import type { FormResponseRow, FormRowStatus, FormSourceDetail } from '../../src/api/types';
import { useAuth } from '../../src/auth/AuthContext';
import { hasModule, hasPermission } from '../../src/auth/permissions';
import { fx } from '../../src/theme';
import { AppText, PrimaryButton } from '../../src/ui/primitives';
import { FxHeader, Surface } from '../../src/ui/fintech';

const STATUS_LABEL: Record<FormRowStatus, string> = {
  IMPORTADA: 'Importada',
  ERROR: 'Para revisar',
  OMITIDA: 'Omitida',
};

function fmtDate(iso: string | null): string {
  if (!iso) return 'Nunca sincronizado';
  return new Date(iso).toLocaleString('es-AR', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
}

/** Ficha del formulario: filas importadas o para revisar, y sincronización con la planilla. */
export default function FormDetailScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const router = useRouter();
  const { user } = useAuth();
  const allowed = hasModule(user, 'contacts') && hasPermission(user, 'contacts.read');
  const canSync = hasPermission(user, 'contacts.write');
  const canDelete = hasPermission(user, 'contacts.delete');
  const [data, setData] = useState<FormSourceDetail | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);

  const load = useCallback(async () => {
    setError(null);
    try {
      setData(await api.form(Number(id)));
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'No se pudo cargar el formulario');
    } finally {
      setLoading(false);
    }
  }, [id]);

  useFocusEffect(
    useCallback(() => {
      if (!allowed) return;
      setLoading(true);
      void load();
    }, [allowed, load]),
  );

  const sync = async () => {
    setBusy(true);
    setNotice(null);
    setError(null);
    try {
      const r = await api.syncForm(Number(id));
      setNotice(`Importadas: ${r.imported} · para revisar: ${r.errors} · omitidas: ${r.skipped}.`);
      await load();
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'No se pudo sincronizar');
    } finally {
      setBusy(false);
    }
  };

  /** Quita la fuente. Lo ya importado (contactos, inscripciones, actividades) se conserva. */
  const remove = () => {
    Alert.alert('Quitar formulario', 'Se quita la conexión con la planilla. Lo que ya se importó se conserva. ¿Continuar?', [
      { text: 'Cancelar', style: 'cancel' },
      {
        text: 'Quitar',
        style: 'destructive',
        onPress: () => {
          setBusy(true);
          api.deleteForm(Number(id))
            .then(() => router.replace('/forms' as never))
            .catch((e) => setError(e instanceof ApiError ? e.message : 'No se pudo quitar el formulario'))
            .finally(() => setBusy(false));
        },
      },
    ]);
  };

  if (!allowed) {
    return (
      <View style={styles.root}>
        <FxHeader title="Formulario" subtitle="Sin acceso" onBack={() => router.back()} />
        <View style={styles.body}>
          <Surface>
            <AppText style={styles.muted}>No tenés permiso para ver este formulario.</AppText>
          </Surface>
        </View>
      </View>
    );
  }

  const source = data?.source;

  return (
    <View style={styles.root}>
      <FxHeader title={source?.name ?? 'Formulario'} subtitle={source?.target_label} onBack={() => router.back()} />
      {loading ? <ActivityIndicator color={fx.brand} style={{ marginTop: 32 }} /> : null}
      {!loading && error && !data ? (
        <View style={styles.body}>
          <Surface>
            <AppText weight="medium" style={styles.err}>{error}</AppText>
          </Surface>
        </View>
      ) : null}
      {data && source ? (
        <ScrollView contentContainerStyle={styles.body}>
          {error ? <AppText weight="medium" style={styles.err}>{error}</AppText> : null}
          {notice ? <AppText weight="medium" style={styles.ok}>{notice}</AppText> : null}
          {canDelete ? (
            <PrimaryButton title="Quitar formulario" variant="ghost" icon="trash-outline" onPress={remove} disabled={busy} />
          ) : null}
          <Surface>
            <AppText style={styles.muted}>Última sincronización: {fmtDate(source.last_synced_at)}</AppText>
            <AppText style={styles.muted}>
              {source.pending_count} respuestas nuevas · {source.imported_count} importadas · {source.error_count} para revisar
            </AppText>
            {source.last_error ? <AppText style={styles.err}>{source.last_error}</AppText> : null}
            {canSync ? (
              <PrimaryButton
                title="Sincronizar"
                icon="sync-outline"
                loading={busy}
                disabled={busy || !source.sheet_url}
                onPress={() => void sync()}
              />
            ) : null}
            {!source.sheet_url ? (
              <AppText style={styles.muted}>Sin link de planilla: se actualiza desde la web.</AppText>
            ) : null}
          </Surface>

          <AppText weight="bold" style={styles.section}>Respuestas</AppText>
          {data.rows.length === 0 ? (
            <Surface>
              <AppText style={styles.muted}>Todavía no hay respuestas. Tocá «Sincronizar» para traer la planilla.</AppText>
            </Surface>
          ) : (
            data.rows.map((r: FormResponseRow) => (
              <Surface key={r.id}>
                <AppText weight="semibold" style={styles.rowTitle}>
                  {STATUS_LABEL[r.status]}
                </AppText>
                {r.message ? <AppText style={styles.muted}>{r.message}</AppText> : null}
              </Surface>
            ))
          )}
          {data.rows_meta.total > data.rows.length ? (
            <AppText style={styles.muted}>
              Mostrando {data.rows.length} de {data.rows_meta.total}. El listado completo está en la web.
            </AppText>
          ) : null}
        </ScrollView>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: fx.canvas },
  body: { paddingHorizontal: fx.space.md, paddingBottom: 56, gap: 12, paddingTop: 8 },
  section: { fontSize: 13, color: fx.inkMuted, marginTop: 4 },
  muted: { color: fx.inkMuted, fontSize: 13, lineHeight: 18 },
  err: { color: fx.danger, fontSize: 13, lineHeight: 18 },
  ok: { color: fx.success, fontSize: 13, lineHeight: 18 },
  rowTitle: { fontSize: 14, color: fx.ink },
});
