import { useCallback, useState } from 'react';
import { ActivityIndicator, Alert, ScrollView, StyleSheet, View } from 'react-native';
import { useFocusEffect, useLocalSearchParams, useRouter } from 'expo-router';
import { api, ApiError } from '../../src/api/client';
import type { WorkshopContactOption, WorkshopEnrollmentRow, WorkshopEnrollmentsPayload } from '../../src/api/types';
import { useAuth } from '../../src/auth/AuthContext';
import { hasPermission } from '../../src/auth/permissions';
import { fx } from '../../src/theme';
import { AppText, Chip, Field, PrimaryButton } from '../../src/ui/primitives';
import { FxHeader, Surface } from '../../src/ui/fintech';

const STATUS_TONE: Record<string, string> = {
  ACTIVA: fx.success,
  EN_ESPERA: fx.inkMuted,
  CANCELADA: fx.inkFaint,
  FINALIZADA: fx.inkFaint,
};

/** Inscriptos de un taller: lista con cupo, cancelación y alta (contacto existente o persona nueva). */
export default function WorkshopEnrollmentsScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const workshopId = Number(id);
  const router = useRouter();
  const { user } = useAuth();
  const canRead = hasPermission(user, 'workshops.read');
  const canManage = hasPermission(user, 'workshops.write');

  const [data, setData] = useState<WorkshopEnrollmentsPayload | null>(null);
  const [contacts, setContacts] = useState<WorkshopContactOption[] | null>(null);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [contactsError, setContactsError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);

  const [pickedId, setPickedId] = useState<number | null>(null);
  const [newName, setNewName] = useState('');
  const [newPhone, setNewPhone] = useState('');

  const load = useCallback(async () => {
    setLoadError(null);
    try {
      setData(await api.workshopEnrollments(workshopId));
    } catch (e) {
      setLoadError(e instanceof ApiError ? e.message : 'No se pudieron cargar los inscriptos');
    }
  }, [workshopId]);

  useFocusEffect(
    useCallback(() => {
      if (canRead) void load();
      if (canManage) {
        setContactsError(null);
        api.workshopContacts(workshopId)
          .then((c) => setContacts(c))
          .catch((e) => setContactsError(e instanceof ApiError ? e.message : 'No se pudieron cargar los contactos'));
      }
    }, [canRead, canManage, load, workshopId]),
  );

  const enroll = async () => {
    setBusy(true);
    setActionError(null);
    setNotice(null);
    try {
      const body = pickedId ? { contact_id: pickedId } : { new_name: newName.trim(), new_phone: newPhone.trim() || undefined };
      const res = await api.enrollInWorkshop(workshopId, body);
      setNotice(res.message);
      setPickedId(null);
      setNewName('');
      setNewPhone('');
      await load();
    } catch (e) {
      setActionError(e instanceof ApiError ? e.message : 'No se pudo inscribir');
    } finally {
      setBusy(false);
    }
  };

  const cancel = (row: WorkshopEnrollmentRow) => {
    Alert.alert('Cancelar inscripción', `¿Cancelás la inscripción de ${row.name ?? 'esta persona'}?`, [
      { text: 'No', style: 'cancel' },
      {
        text: 'Sí, cancelar',
        style: 'destructive',
        onPress: () => {
          setBusy(true);
          setActionError(null);
          setNotice(null);
          api.cancelWorkshopEnrollment(workshopId, row.id)
            .then((res) => {
              setNotice(res.promoted ? `Inscripción cancelada. ${res.promoted} pasó a inscripto/a.` : 'Inscripción cancelada.');
              return load();
            })
            .catch((e) => setActionError(e instanceof ApiError ? e.message : 'No se pudo cancelar'))
            .finally(() => setBusy(false));
        },
      },
    ]);
  };

  /** Borra una inscripción cargada por error. No avisa a la persona (no es una baja). */
  const erase = (row: WorkshopEnrollmentRow) => {
    Alert.alert('Borrar inscripción', `¿Borrás la inscripción de ${row.name ?? 'esta persona'}? Es para errores de carga; si se da de baja, usá Cancelar.`, [
      { text: 'No', style: 'cancel' },
      {
        text: 'Sí, borrar',
        style: 'destructive',
        onPress: () => {
          setBusy(true);
          setActionError(null);
          api.deleteWorkshopEnrollment(workshopId, row.id)
            .then(() => {
              setNotice('Inscripción borrada.');
              return load();
            })
            .catch((e) => setActionError(e instanceof ApiError ? e.message : 'No se pudo borrar'))
            .finally(() => setBusy(false));
        },
      },
    ]);
  };

  const canSubmit = !busy && (pickedId !== null || newName.trim().length > 0);
  const cancellable = (s: string) => canManage && (s === 'ACTIVA' || s === 'EN_ESPERA');

  if (!canRead) {
    return (
      <View style={styles.root}>
        <FxHeader title="Inscriptos" onBack={() => router.back()} />
        <AppText style={styles.meta}>No tenés acceso a los inscriptos de este taller.</AppText>
      </View>
    );
  }

  return (
    <View style={styles.root}>
      <FxHeader
        title="Inscriptos"
        subtitle={data ? `${data.active_count}${data.capacity ? `/${data.capacity}` : ''} inscriptos` : undefined}
        onBack={() => router.back()}
      />
      {loadError ? <AppText weight="medium" style={styles.err}>{loadError}</AppText> : null}
      {!data && !loadError ? <ActivityIndicator color={fx.brand} style={{ marginTop: 32 }} /> : null}
      {data ? (
        <ScrollView contentContainerStyle={styles.list}>
          {notice ? <AppText weight="medium" style={styles.ok}>{notice}</AppText> : null}
          {actionError ? <AppText weight="medium" style={styles.err}>{actionError}</AppText> : null}

          {data.enrollments.length === 0 ? (
            <AppText style={styles.meta}>Todavía no hay inscriptos. {canManage ? 'Anotá a la primera persona abajo.' : ''}</AppText>
          ) : (
            data.enrollments.map((row) => (
              <Surface key={row.id} style={styles.row}>
                <View style={{ flex: 1 }}>
                  <AppText weight="semibold" style={styles.name}>{row.name ?? 'Sin nombre'}</AppText>
                  <AppText style={[styles.meta, { color: STATUS_TONE[row.status] ?? fx.inkMuted }]}>
                    {row.status_label}
                    {row.status === 'EN_ESPERA' && row.waitlist_position ? ` #${row.waitlist_position}` : ''}
                    {row.phone ? ` · ${row.phone}` : ''}
                  </AppText>
                </View>
                {cancellable(row.status) ? (
                  <PrimaryButton title="Cancelar" variant="ghost" onPress={() => cancel(row)} disabled={busy} />
                ) : null}
                {canManage ? (
                  <PrimaryButton title="Borrar" variant="ghost" onPress={() => erase(row)} disabled={busy} />
                ) : null}
              </Surface>
            ))
          )}

          {canManage ? (
            <Surface style={styles.form}>
              <AppText weight="bold" style={styles.section}>Inscribir</AppText>
              {contactsError ? <AppText style={styles.err}>{contactsError}</AppText> : null}
              {contacts === null && !contactsError ? <ActivityIndicator color={fx.brand} /> : null}
              {contacts && contacts.length > 0 ? (
                <>
                  <AppText style={styles.meta}>Elegí un contacto existente:</AppText>
                  <View style={styles.chips}>
                    {contacts.map((c) => (
                      <Chip
                        key={c.id}
                        label={c.name}
                        selected={pickedId === c.id}
                        onPress={() => setPickedId(pickedId === c.id ? null : c.id)}
                      />
                    ))}
                  </View>
                </>
              ) : null}
              {pickedId === null ? (
                <>
                  <AppText style={styles.meta}>O cargá una persona nueva:</AppText>
                  <Field label="Nombre" value={newName} onChangeText={setNewName} placeholder="Nombre y apellido" />
                  <Field label="Teléfono (opcional)" value={newPhone} onChangeText={setNewPhone} keyboardType="phone-pad" />
                </>
              ) : null}
              <PrimaryButton
                title={busy ? 'Inscribiendo…' : 'Inscribir'}
                onPress={() => void enroll()}
                disabled={!canSubmit}
                loading={busy}
              />
              <AppText style={styles.meta}>Si el taller está completo, queda en lista de espera.</AppText>
            </Surface>
          ) : null}
        </ScrollView>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: fx.canvas },
  list: { paddingHorizontal: fx.space.md, paddingBottom: 56, gap: 8 },
  err: { color: fx.danger, marginBottom: 4 },
  ok: { color: fx.success, marginBottom: 4 },
  meta: { fontSize: 13, color: fx.inkMuted },
  section: { fontSize: 13, color: fx.inkMuted, textTransform: 'uppercase', letterSpacing: 0.6 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  name: { fontSize: 15, color: fx.ink },
  form: { gap: 10, marginTop: 12 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
});
