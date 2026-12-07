import { useState } from 'react';
import { ScrollView, StyleSheet, View } from 'react-native';
import { useRouter, type Href } from 'expo-router';
import { api, ApiError } from '../../src/api/client';
import { useAuth } from '../../src/auth/AuthContext';
import { hasPermission } from '../../src/auth/permissions';
import { fx } from '../../src/theme';
import { AppText, Chip, Field, PrimaryButton, SectionLabel } from '../../src/ui/primitives';
import { FxHeader, Surface } from '../../src/ui/fintech';

/** Mismos destinos que la web (FormSource::TARGETS). */
const DESTINOS: { value: string; label: string }[] = [
  { value: 'ALUMNOS', label: 'Inscripciones a talleres' },
  { value: 'TALLERISTAS', label: 'Propuestas de talleristas' },
  { value: 'CONTACTOS', label: 'Contactos' },
  { value: 'AGENDA', label: 'Actividades para la agenda' },
];

/**
 * Alta de un formulario (planilla de Google). La API valida el link con la misma regla que la web
 * y baja la planilla antes de crear la fuente: si no se puede leer, no queda a medio crear.
 */
export default function NewFormScreen() {
  const router = useRouter();
  const { user } = useAuth();
  const canWrite = hasPermission(user, 'contacts.write');
  const [name, setName] = useState('');
  const [target, setTarget] = useState<string>('ALUMNOS');
  const [sheetUrl, setSheetUrl] = useState('');
  const [tags, setTags] = useState('');
  const [autoSync, setAutoSync] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  if (!canWrite) {
    return (
      <View style={styles.root}>
        <FxHeader title="Nuevo formulario" onBack={() => router.back()} />
        <View style={styles.body}>
          <Surface>
            <AppText style={styles.muted}>No tenés permiso para crear formularios.</AppText>
          </Surface>
        </View>
      </View>
    );
  }

  const save = async () => {
    setError(null);
    if (name.trim().length < 2) return setError('Poné un nombre para el formulario');
    if (!/^https?:\/\//.test(sheetUrl.trim())) return setError('Pegá el link de la planilla de Google');

    setBusy(true);
    try {
      const created = await api.createForm({
        name: name.trim(),
        target,
        sheet_url: sheetUrl.trim(),
        tags: tags.trim() || undefined,
        auto_sync: autoSync,
      });
      router.replace(`/forms/${created.id}` as Href);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'No se pudo crear el formulario');
    } finally {
      setBusy(false);
    }
  };

  return (
    <View style={styles.root}>
      <FxHeader title="Nuevo formulario" subtitle="Planilla de Google" onBack={() => router.back()} />
      <ScrollView contentContainerStyle={styles.body}>
        <Field label="Nombre" value={name} onChangeText={setName} />
        <SectionLabel>Qué alimenta</SectionLabel>
        <View style={styles.chips}>
          {DESTINOS.map((d) => (
            <Chip key={d.value} label={d.label} selected={target === d.value} onPress={() => setTarget(d.value)} />
          ))}
        </View>
        <Field label="Link de la planilla" value={sheetUrl} onChangeText={setSheetUrl} autoCapitalize="none" keyboardType="url" />
        <Field label="Etiquetas (opcional, separadas por coma)" value={tags} onChangeText={setTags} />
        <Chip label={autoSync ? 'Sincronizar solo' : 'Sincronizar a mano'} selected={autoSync} onPress={() => setAutoSync((v) => !v)} />
        {error ? <AppText weight="medium" style={styles.err}>{error}</AppText> : null}
        <PrimaryButton title={busy ? 'Creando…' : 'Crear formulario'} onPress={() => void save()} disabled={busy} loading={busy} />
      </ScrollView>
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: fx.canvas },
  body: { paddingHorizontal: fx.space.md, paddingBottom: 56, gap: 10, paddingTop: 8 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  muted: { color: fx.inkMuted, fontSize: 13, lineHeight: 18 },
  err: { color: fx.danger, fontSize: 13 },
});
