import { useCallback, useState } from 'react';
import { ActivityIndicator, RefreshControl, ScrollView, StyleSheet, View } from 'react-native';
import { useFocusEffect, useRouter, type Href } from 'expo-router';
import { api, ApiError } from '../../src/api/client';
import type { RadioAgendaPayload, RadioAviso } from '../../src/api/types';
import { useAuth } from '../../src/auth/AuthContext';
import { hasPermission } from '../../src/auth/permissions';
import { fx } from '../../src/theme';
import { AppText, PrimaryButton, SectionLabel } from '../../src/ui/primitives';
import { FxHeader, Surface } from '../../src/ui/fintech';

const TRIGGER_LABEL: Record<string, string> = {
  ASIGNACION: 'Asignación',
  CAMBIO_OPERADOR: 'Cambio de operador',
  CAMBIO_HORARIO: 'Cambio de horario',
  CANCELACION: 'Cancelación',
  RECORDATORIO_24H: 'Recordatorio',
  RECORDATORIO_1H: 'Recordatorio',
};

function fmtDia(iso: string): string {
  return new Date(`${iso}T12:00:00`).toLocaleDateString('es-AR', { weekday: 'short', day: 'numeric', month: 'short' });
}

/** Panel propio de Conur TV para el operador: emisiones de 30 días, equipo, disponibilidad, programas y avisos. */
export default function RadioOperatorScreen() {
  const router = useRouter();
  const { user } = useAuth();
  const allowed = hasPermission(user, 'radio.panel');
  const [agenda, setAgenda] = useState<RadioAgendaPayload | null>(null);
  const [avisos, setAvisos] = useState<RadioAviso[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    setError(null);
    try {
      const [a, v] = await Promise.all([api.radioAgenda(), api.radioAvisos()]);
      setAgenda(a);
      setAvisos(v);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'No se pudo cargar Conur TV');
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

  const leer = async (aviso: RadioAviso) => {
    if (aviso.read) return;
    try {
      await api.radioLeerAviso(aviso.id);
      setAvisos((cur) => cur.map((x) => (x.id === aviso.id ? { ...x, read: true } : x)));
    } catch {
      // Si falla, queda sin marcar: no es un error que bloquee la pantalla.
    }
  };

  if (!allowed) {
    return (
      <View style={styles.root}>
        <FxHeader title="Conur TV" subtitle="Sin acceso" onBack={() => router.back()} />
        <View style={styles.body}>
          <Surface>
            <AppText style={styles.muted}>No tenés acceso a Conur TV.</AppText>
          </Surface>
        </View>
      </View>
    );
  }

  const sinCuenta = !loading && agenda && agenda.operador === null;
  const noLeidos = avisos.filter((a) => !a.read).length;

  return (
    <View style={styles.root}>
      <FxHeader title="Conur TV" subtitle={agenda?.operador?.name ?? 'Mis emisiones'} onBack={() => router.back()} />
      {loading ? <ActivityIndicator color={fx.brand} style={{ marginTop: 32 }} /> : null}
      {error ? <AppText weight="medium" style={styles.err}>{error}</AppText> : null}
      {!loading && agenda ? (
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
          {sinCuenta ? (
            <Surface>
              <AppText style={styles.muted}>Tu cuenta todavía no está vinculada a un operador. Pedile al operador general que te asigne.</AppText>
            </Surface>
          ) : null}

          <SectionLabel>Próximas emisiones</SectionLabel>
          {agenda.emisiones.length === 0 ? (
            <Surface>
              <AppText style={styles.muted}>No tenés emisiones en los próximos 30 días.</AppText>
            </Surface>
          ) : (
            agenda.emisiones.map((e) => (
              <Surface key={e.id}>
                <AppText weight="semibold" style={[styles.title, e.cancelled && styles.cancelled]}>
                  {fmtDia(e.date)} · {e.start}–{e.end}
                </AppText>
                <AppText style={styles.muted}>
                  {e.program}
                  {e.host ? ` · ${e.host}` : ''}
                </AppText>
                {e.companeros.length > 0 ? <AppText style={styles.muted}>Con: {e.companeros.join(', ')}</AppText> : <AppText style={styles.muted}>Solo/a en turno</AppText>}
                {e.cancelled ? <AppText weight="medium" style={styles.err}>Cancelada</AppText> : null}
                {e.notes ? <AppText style={styles.muted}>{e.notes}</AppText> : null}
              </Surface>
            ))
          )}

          <SectionLabel>Mi disponibilidad</SectionLabel>
          <Surface>
            {agenda.disponibilidad.length === 0 ? (
              <AppText style={styles.muted}>Sin ventanas cargadas: estás disponible en cualquier horario.</AppText>
            ) : (
              agenda.disponibilidad.map((v) => (
                <AppText key={`${v.weekday}-${v.desde}`} style={styles.title}>
                  {v.dia}: {v.desde} a {v.hasta}
                </AppText>
              ))
            )}
          </Surface>

          <SectionLabel>Programas en los que participo</SectionLabel>
          {agenda.programas.length === 0 ? (
            <Surface>
              <AppText style={styles.muted}>No estás asignado a ningún programa.</AppText>
            </Surface>
          ) : (
            agenda.programas.map((p) => (
              <Surface key={p.id}>
                <AppText weight="semibold" style={styles.title}>{p.name}</AppText>
                <AppText style={styles.muted}>
                  {p.host ? `Conduce: ${p.host} · ` : ''}{p.duration_minutes} min
                </AppText>
              </Surface>
            ))
          )}

          <SectionLabel>{noLeidos > 0 ? `Avisos · ${noLeidos} nuevos` : 'Avisos'}</SectionLabel>
          {avisos.length === 0 ? (
            <Surface>
              <AppText style={styles.muted}>Todavía no tenés avisos.</AppText>
            </Surface>
          ) : (
            avisos.map((a) => (
              <Surface key={a.id} onPress={() => void leer(a)}>
                <AppText weight={a.read ? 'regular' : 'semibold'} style={styles.title}>
                  {a.title}
                </AppText>
                <AppText style={styles.muted}>{a.message}</AppText>
                <AppText style={styles.muted}>{TRIGGER_LABEL[a.trigger] ?? a.trigger}{a.read ? '' : ' · nuevo'}</AppText>
              </Surface>
            ))
          )}

          <PrimaryButton title="Ver notificaciones" variant="outline" onPress={() => router.push('/admin/notifications' as Href)} />
        </ScrollView>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: fx.canvas },
  body: { paddingHorizontal: fx.space.md, paddingBottom: 56, gap: 10, paddingTop: 8 },
  title: { fontSize: 15, color: fx.ink },
  cancelled: { textDecorationLine: 'line-through', color: fx.inkFaint },
  muted: { color: fx.inkMuted, fontSize: 13, lineHeight: 18 },
  err: { color: fx.danger, fontSize: 13 },
});
