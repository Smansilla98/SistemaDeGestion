import { useCallback, useState } from 'react';
import { ActivityIndicator, Alert, ScrollView, StyleSheet, View } from 'react-native';
import { useFocusEffect, useLocalSearchParams, useRouter, type Href } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { api, ApiError } from '../../src/api/client';
import type { WorkshopDetail, WorkshopSessionRow } from '../../src/api/types';
import { useAuth } from '../../src/auth/AuthContext';
import { hasPermission } from '../../src/auth/permissions';
import { fx } from '../../src/theme';
import { AppText, Field, PrimaryButton } from '../../src/ui/primitives';
import { FxHeader, Surface } from '../../src/ui/fintech';

function isoDaysFromToday(days: number): string {
  const d = new Date();
  d.setDate(d.getDate() + days);
  return d.toISOString().slice(0, 10);
}

const STATUS_LABEL: Record<string, string> = { PROGRAMADA: '', CANCELADA: 'Suspendida', REPROGRAMADA: 'Reprogramada' };

function fmt(date: string): string {
  const d = new Date(`${date}T12:00:00`);
  return d.toLocaleDateString('es-AR', { weekday: 'short', day: 'numeric', month: 'short' });
}

/** Ficha del taller: horarios y clases (dos semanas atrás, cuatro adelante) para tomar asistencia. */
export default function WorkshopScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const router = useRouter();
  const { user } = useAuth();
  const canAttend = hasPermission(user, 'workshops.attendance');
  const canRead = hasPermission(user, 'workshops.read');
  const canManage = hasPermission(user, 'workshops.write');
  const [data, setData] = useState<WorkshopDetail | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [genFrom, setGenFrom] = useState(() => isoDaysFromToday(0));
  const [genTo, setGenTo] = useState(() => isoDaysFromToday(14));
  const [generating, setGenerating] = useState(false);
  const [genMsg, setGenMsg] = useState<string | null>(null);
  const [genError, setGenError] = useState<string | null>(null);
  // Reprogramar una clase: panel inline sobre la clase elegida.
  const [editingId, setEditingId] = useState<number | null>(null);
  const [rDate, setRDate] = useState('');
  const [rStart, setRStart] = useState('');
  const [rEnd, setREnd] = useState('');
  const [rNote, setRNote] = useState('');
  const [sessBusy, setSessBusy] = useState(false);
  const [sessMsg, setSessMsg] = useState<string | null>(null);
  const [sessError, setSessError] = useState<string | null>(null);

  const reload = useCallback(
    () =>
      api.workshop(Number(id))
        .then((d) => setData(d))
        .catch((e) => setError(e instanceof ApiError ? e.message : 'No se pudo cargar el taller')),
    [id],
  );

  useFocusEffect(
    useCallback(() => {
      let alive = true;
      api.workshop(Number(id))
        .then((d) => alive && setData(d))
        .catch((e) => alive && setError(e instanceof ApiError ? e.message : 'No se pudo cargar el taller'));
      return () => {
        alive = false;
      };
    }, [id]),
  );

  const generate = async () => {
    setGenerating(true);
    setGenError(null);
    setGenMsg(null);
    try {
      const res = await api.generateWorkshopSessions(Number(id), genFrom, genTo);
      setGenMsg(res.created > 0 ? `Se crearon ${res.created} clases.` : 'No había clases nuevas para ese período.');
      await reload();
    } catch (e) {
      setGenError(e instanceof ApiError ? e.message : 'No se pudieron generar las clases');
    } finally {
      setGenerating(false);
    }
  };

  const today = new Date().toISOString().slice(0, 10);

  const openReschedule = (s: WorkshopSessionRow) => {
    setEditingId(s.id);
    setRDate(s.date);
    setRStart(s.start);
    setREnd(s.end);
    setRNote('');
    setSessMsg(null);
    setSessError(null);
  };

  const saveReschedule = async () => {
    if (editingId === null) return;
    setSessBusy(true);
    setSessError(null);
    try {
      await api.updateWorkshopSession(Number(id), editingId, {
        action: 'reschedule',
        date: rDate,
        start_time: rStart,
        end_time: rEnd,
        ...(rNote.trim() ? { note: rNote.trim() } : {}),
      });
      setEditingId(null);
      setSessMsg('Clase reprogramada. Se avisó a las personas inscriptas.');
      await reload();
    } catch (e) {
      setSessError(e instanceof ApiError ? e.message : 'No se pudo reprogramar la clase');
    } finally {
      setSessBusy(false);
    }
  };

  const suspend = (s: WorkshopSessionRow) => {
    Alert.alert('Suspender clase', `¿Suspendés la clase del ${fmt(s.date)} a las ${s.start}? Se avisa a las personas inscriptas.`, [
      { text: 'No', style: 'cancel' },
      {
        text: 'Sí, suspender',
        style: 'destructive',
        onPress: () => {
          setSessBusy(true);
          setSessError(null);
          setSessMsg(null);
          api.updateWorkshopSession(Number(id), s.id, { action: 'cancel' })
            .then(() => {
              setSessMsg('Clase suspendida. Se avisó a las personas inscriptas.');
              return reload();
            })
            .catch((e) => setSessError(e instanceof ApiError ? e.message : 'No se pudo suspender la clase'))
            .finally(() => setSessBusy(false));
        },
      },
    ]);
  };

  return (
    <View style={styles.root}>
      <FxHeader title={data?.name ?? 'Taller'} subtitle={data?.schedules.join(' · ')} onBack={() => router.back()} />
      {error ? <AppText weight="medium" style={styles.err}>{error}</AppText> : null}
      {!data && !error ? <ActivityIndicator color={fx.brand} style={{ marginTop: 32 }} /> : null}
      {data ? (
        <ScrollView contentContainerStyle={styles.list}>
          <Surface>
            <AppText style={styles.meta}>
              {[data.teacher && `Con ${data.teacher}`, data.room, `${data.active_count}${data.capacity ? `/${data.capacity}` : ''} inscriptos`]
                .filter(Boolean).join(' · ')}
            </AppText>
            {data.description ? <AppText style={styles.desc}>{data.description}</AppText> : null}
          </Surface>
          {canRead ? (
            <PrimaryButton
              title="Inscriptos"
              variant="outline"
              onPress={() => router.push(`/workshop/enrollments?id=${data.id}` as Href)}
            />
          ) : null}
          {canRead ? (
            <PrimaryButton
              title="Evaluaciones"
              variant="outline"
              onPress={() => router.push(`/workshop/evaluations?id=${data.id}` as Href)}
            />
          ) : null}
          {canManage ? (
            <Surface style={styles.gen}>
              <AppText weight="bold" style={styles.section}>Generar clases</AppText>
              <AppText style={styles.meta}>Crea las clases de los horarios del taller entre estas fechas. No duplica las existentes.</AppText>
              <Field label="Desde (AAAA-MM-DD)" value={genFrom} onChangeText={setGenFrom} autoCapitalize="none" />
              <Field label="Hasta (AAAA-MM-DD)" value={genTo} onChangeText={setGenTo} autoCapitalize="none" />
              {genMsg ? <AppText weight="medium" style={styles.ok}>{genMsg}</AppText> : null}
              {genError ? <AppText weight="medium" style={styles.err}>{genError}</AppText> : null}
              <PrimaryButton
                title={generating ? 'Generando…' : 'Generar clases'}
                onPress={() => void generate()}
                disabled={generating || !genFrom || !genTo}
                loading={generating}
              />
            </Surface>
          ) : null}
          <AppText weight="bold" style={styles.section}>Clases</AppText>
          {sessMsg ? <AppText weight="medium" style={styles.ok}>{sessMsg}</AppText> : null}
          {sessError ? <AppText weight="medium" style={styles.err}>{sessError}</AppText> : null}
          {data.sessions.length === 0 ? (
            <AppText style={styles.meta}>No hay clases en estas semanas.</AppText>
          ) : (
            data.sessions.map((s) => {
              const cancelled = s.status === 'CANCELADA';
              const tappable = canAttend && !cancelled && s.date <= today;
              return (
                <Surface
                  key={s.id}
                  style={styles.session}
                  onPress={tappable ? () => router.push(`/workshop/attendance?id=${data.id}&session=${s.id}` as Href) : undefined}
                >
                  <View style={styles.row}>
                    <View style={{ flex: 1 }}>
                      <AppText weight="semibold" style={[styles.title, cancelled && styles.cancelled]}>
                        {fmt(s.date)} · {s.start}
                      </AppText>
                      {STATUS_LABEL[s.status] || s.note ? (
                        <AppText style={styles.meta}>{[STATUS_LABEL[s.status], s.note].filter(Boolean).join(': ')}</AppText>
                      ) : null}
                    </View>
                    {s.attendance_taken ? <Ionicons name="checkmark-circle" size={20} color={fx.success} /> : null}
                    {tappable ? <Ionicons name="chevron-forward" size={16} color={fx.inkFaint} /> : null}
                  </View>
                  {canManage && !cancelled ? (
                    <View style={styles.actions}>
                      <PrimaryButton title="Reprogramar" variant="ghost" onPress={() => openReschedule(s)} disabled={sessBusy} />
                      <PrimaryButton title="Suspender" variant="ghost" onPress={() => suspend(s)} disabled={sessBusy} />
                    </View>
                  ) : null}
                  {canManage && editingId === s.id ? (
                    <View style={styles.editor}>
                      <Field label="Fecha (AAAA-MM-DD)" value={rDate} onChangeText={setRDate} autoCapitalize="none" />
                      <Field label="Inicio (HH:MM)" value={rStart} onChangeText={setRStart} autoCapitalize="none" />
                      <Field label="Fin (HH:MM)" value={rEnd} onChangeText={setREnd} autoCapitalize="none" />
                      <Field label="Nota (opcional)" value={rNote} onChangeText={setRNote} />
                      <PrimaryButton
                        title={sessBusy ? 'Guardando…' : 'Guardar reprogramación'}
                        onPress={() => void saveReschedule()}
                        disabled={sessBusy || !rDate || !rStart || !rEnd}
                        loading={sessBusy}
                      />
                      <PrimaryButton title="Cancelar" variant="ghost" onPress={() => setEditingId(null)} disabled={sessBusy} />
                    </View>
                  ) : null}
                </Surface>
              );
            })
          )}
          {canAttend ? <AppText style={styles.hint}>Tocá una clase de hoy o anterior para tomar asistencia.</AppText> : null}
        </ScrollView>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: fx.canvas },
  list: { paddingHorizontal: fx.space.md, paddingBottom: 56, gap: 8 },
  err: { color: fx.danger, paddingHorizontal: fx.space.md, marginBottom: 8 },
  meta: { fontSize: 13, color: fx.inkMuted },
  desc: { fontSize: 14, color: fx.ink, marginTop: 8, lineHeight: 20 },
  section: { fontSize: 13, color: fx.inkMuted, textTransform: 'uppercase', letterSpacing: 0.6, marginTop: 14 },
  ok: { fontSize: 14, color: fx.success },
  gen: { gap: 10 },
  session: { gap: 8 },
  actions: { flexDirection: 'row', gap: 8 },
  editor: { gap: 8, marginTop: 4 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  title: { fontSize: 15, color: fx.ink },
  cancelled: { textDecorationLine: 'line-through', color: fx.inkFaint },
  hint: { fontSize: 12, color: fx.inkFaint, marginTop: 8 },
});
