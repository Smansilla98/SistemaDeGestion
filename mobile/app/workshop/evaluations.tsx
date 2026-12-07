import { useCallback, useState } from 'react';
import { ActivityIndicator, Alert, ScrollView, StyleSheet, View } from 'react-native';
import { useFocusEffect, useLocalSearchParams, useRouter } from 'expo-router';
import { api, ApiError } from '../../src/api/client';
import type { WorkshopEnrollmentRow, WorkshopEvaluationRow } from '../../src/api/types';
import { useAuth } from '../../src/auth/AuthContext';
import { hasPermission } from '../../src/auth/permissions';
import { fx } from '../../src/theme';
import { AppText, Chip, Field, PrimaryButton } from '../../src/ui/primitives';
import { FxHeader, Surface } from '../../src/ui/fintech';

const hoy = () => new Date().toISOString().slice(0, 10);
const ISO_DATE = /^\d{4}-\d{2}-\d{2}$/;

/**
 * Evaluaciones de un taller: listado, alta y corrección (tocando una fila) y borrado.
 * Mismas reglas que la web: alta sólo a inscriptos del taller; escribir requiere `workshops.attendance`.
 */
export default function WorkshopEvaluationsScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const workshopId = Number(id);
  const router = useRouter();
  const { user } = useAuth();
  const canRead = hasPermission(user, 'workshops.read');
  const canWrite = hasPermission(user, 'workshops.attendance');

  const [rows, setRows] = useState<WorkshopEvaluationRow[] | null>(null);
  const [inscriptos, setInscriptos] = useState<WorkshopEnrollmentRow[]>([]);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);
  const [formError, setFormError] = useState<string | null>(null);

  // Formulario: editingId null = alta nueva.
  const [editingId, setEditingId] = useState<number | null>(null);
  const [contactId, setContactId] = useState<number | null>(null);
  const [contactLabel, setContactLabel] = useState<string | null>(null);
  const [title, setTitle] = useState('');
  const [grade, setGrade] = useState('');
  const [comment, setComment] = useState('');
  const [evaluatedOn, setEvaluatedOn] = useState(hoy());

  const load = useCallback(async () => {
    setLoadError(null);
    try {
      const [evals, enr] = await Promise.all([api.workshopEvaluations(workshopId), api.workshopEnrollments(workshopId)]);
      setRows(evals);
      setInscriptos(enr.enrollments.filter((e) => e.status !== 'CANCELADA'));
    } catch (e) {
      setLoadError(e instanceof ApiError ? e.message : 'No se pudieron cargar las evaluaciones');
    }
  }, [workshopId]);

  useFocusEffect(
    useCallback(() => {
      if (canRead) void load();
    }, [canRead, load]),
  );

  const resetForm = () => {
    setEditingId(null);
    setContactId(null);
    setContactLabel(null);
    setTitle('');
    setGrade('');
    setComment('');
    setEvaluatedOn(hoy());
    setFormError(null);
  };

  const edit = (row: WorkshopEvaluationRow) => {
    setEditingId(row.id);
    setContactId(row.contact_id);
    setContactLabel(row.contact_name);
    setTitle(row.title);
    setGrade(row.grade ?? '');
    setComment(row.comment ?? '');
    setEvaluatedOn(row.evaluated_on ?? hoy());
    setFormError(null);
    setNotice(null);
  };

  const save = async () => {
    setFormError(null);
    setNotice(null);
    if (!title.trim()) return setFormError('Poné un título para la evaluación');
    if (editingId === null && contactId === null) return setFormError('Elegí a la persona evaluada');
    if (!ISO_DATE.test(evaluatedOn)) return setFormError('La fecha tiene que ser AAAA-MM-DD');

    setBusy(true);
    try {
      await api.saveWorkshopEvaluation(workshopId, editingId, {
        ...(editingId === null ? { contact_id: contactId as number } : {}),
        title: title.trim(),
        grade: grade.trim() || null,
        comment: comment.trim() || null,
        evaluated_on: evaluatedOn,
      });
      setNotice(editingId === null ? 'Evaluación registrada.' : 'Evaluación corregida.');
      resetForm();
      await load();
    } catch (e) {
      setFormError(e instanceof ApiError ? e.message : 'No se pudo guardar la evaluación');
    } finally {
      setBusy(false);
    }
  };

  const erase = (row: WorkshopEvaluationRow) => {
    Alert.alert('Borrar evaluación', `¿Borrás «${row.title}» de ${row.contact_name ?? 'esta persona'}?`, [
      { text: 'No', style: 'cancel' },
      {
        text: 'Sí, borrar',
        style: 'destructive',
        onPress: () => {
          setBusy(true);
          api.deleteWorkshopEvaluation(workshopId, row.id)
            .then(() => {
              if (editingId === row.id) resetForm();
              setNotice('Evaluación borrada.');
              return load();
            })
            .catch((e) => setFormError(e instanceof ApiError ? e.message : 'No se pudo borrar'))
            .finally(() => setBusy(false));
        },
      },
    ]);
  };

  if (!canRead) {
    return (
      <View style={styles.root}>
        <FxHeader title="Evaluaciones" onBack={() => router.back()} />
        <AppText style={styles.meta}>No tenés acceso a las evaluaciones de este taller.</AppText>
      </View>
    );
  }

  return (
    <View style={styles.root}>
      <FxHeader title="Evaluaciones" subtitle={editingId ? 'Corrigiendo una evaluación' : undefined} onBack={() => router.back()} />
      {loadError ? <AppText weight="medium" style={styles.err}>{loadError}</AppText> : null}
      {!rows && !loadError ? <ActivityIndicator color={fx.brand} style={{ marginTop: 32 }} /> : null}
      {rows ? (
        <ScrollView contentContainerStyle={styles.list}>
          {notice ? <AppText weight="medium" style={styles.ok}>{notice}</AppText> : null}

          {rows.length === 0 ? (
            <AppText style={styles.meta}>Todavía no hay evaluaciones.</AppText>
          ) : (
            rows.map((row) => (
              <Surface key={row.id} style={[styles.row, editingId === row.id && styles.rowActive]} onPress={canWrite ? () => edit(row) : undefined}>
                <View style={{ flex: 1 }}>
                  <AppText weight="semibold" style={styles.name}>{row.title}</AppText>
                  <AppText style={styles.meta}>
                    {[row.contact_name, row.grade, row.evaluated_on].filter(Boolean).join(' · ')}
                  </AppText>
                  {row.comment ? <AppText style={styles.meta}>{row.comment}</AppText> : null}
                </View>
                {canWrite ? <PrimaryButton title="Borrar" variant="ghost" onPress={() => erase(row)} disabled={busy} /> : null}
              </Surface>
            ))
          )}

          {canWrite ? (
            <Surface style={styles.form}>
              <AppText weight="bold" style={styles.section}>{editingId ? 'Corregir evaluación' : 'Nueva evaluación'}</AppText>

              {editingId ? (
                <AppText style={styles.meta}>Persona: {contactLabel ?? '—'}</AppText>
              ) : (
                <>
                  <AppText style={styles.meta}>Persona evaluada (inscriptos)</AppText>
                  <View style={styles.chips}>
                    {inscriptos.map((e) => (
                      <Chip
                        key={e.contact_id}
                        label={e.name ?? 'Sin nombre'}
                        selected={contactId === e.contact_id}
                        onPress={() => setContactId(e.contact_id)}
                      />
                    ))}
                  </View>
                  {inscriptos.length === 0 ? <AppText style={styles.meta}>No hay inscriptos para evaluar.</AppText> : null}
                </>
              )}

              <Field label="Título" value={title} onChangeText={setTitle} />
              <Field label="Calificación (opcional)" value={grade} onChangeText={setGrade} />
              <Field label="Comentario (opcional)" value={comment} onChangeText={setComment} />
              <Field label="Fecha (AAAA-MM-DD)" value={evaluatedOn} onChangeText={setEvaluatedOn} autoCapitalize="none" />

              {formError ? <AppText weight="medium" style={styles.err}>{formError}</AppText> : null}
              <PrimaryButton
                title={busy ? 'Guardando…' : editingId ? 'Guardar corrección' : 'Registrar evaluación'}
                onPress={() => void save()}
                disabled={busy}
                loading={busy}
              />
              {editingId ? <PrimaryButton title="Nueva evaluación" variant="ghost" onPress={resetForm} disabled={busy} /> : null}
            </Surface>
          ) : null}
        </ScrollView>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: fx.canvas },
  list: { paddingHorizontal: fx.space.md, paddingBottom: 56, gap: 10 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  rowActive: { borderWidth: 1, borderColor: fx.brand },
  name: { fontSize: 15, color: fx.ink },
  meta: { fontSize: 13, color: fx.inkMuted },
  section: { fontSize: 13, color: fx.inkMuted, textTransform: 'uppercase', letterSpacing: 0.6 },
  form: { gap: 10, marginTop: 8 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  ok: { fontSize: 14, color: fx.success },
  err: { color: fx.danger, fontSize: 13 },
});
