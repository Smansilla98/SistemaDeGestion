import { useEffect, useState } from 'react';
import { ActivityIndicator, Alert, ScrollView, StyleSheet, View } from 'react-native';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { api, ApiError } from '../../src/api/client';
import type { ContactRow } from '../../src/api/types';
import { useAuth } from '../../src/auth/AuthContext';
import { hasPermission } from '../../src/auth/permissions';
import { fx } from '../../src/theme';
import { FxHeader } from '../../src/ui/fintech';
import { AppText, Chip, Field, PrimaryButton } from '../../src/ui/primitives';

const KINDS: { key: string; label: string }[] = [
  { key: 'PUBLICO', label: 'Público general' },
  { key: 'ALUMNO', label: 'Alumno' },
  { key: 'PROFESOR', label: 'Profesor' },
  { key: 'ARTISTA', label: 'Artista' },
  { key: 'EMPRENDEDOR', label: 'Emprendedor' },
  { key: 'CLIENTE', label: 'Cliente' },
  { key: 'PROVEEDOR', label: 'Proveedor' },
  { key: 'PARTICIPANTE', label: 'Participante de eventos' },
];

/** Alta y edición de un contacto (mismos campos y validaciones básicas que la web). */
export default function ContactFormScreen() {
  const { id } = useLocalSearchParams<{ id?: string }>();
  const contactId = id ? Number(id) : null;
  const router = useRouter();
  const { user } = useAuth();
  const canWrite = hasPermission(user, 'contacts.write') || hasPermission(user, 'contacts.update');

  const [loading, setLoading] = useState(!!contactId);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [name, setName] = useState('');
  const [alias, setAlias] = useState('');
  const [kind, setKind] = useState('PUBLICO');
  const [email, setEmail] = useState('');
  const [phone, setPhone] = useState('');
  const [document, setDocument] = useState('');
  const [birth, setBirth] = useState('');
  const [tags, setTags] = useState('');
  const [notes, setNotes] = useState('');
  const [marketing, setMarketing] = useState(false);
  const [active, setActive] = useState(true);

  useEffect(() => {
    if (!contactId) return;
    void (async () => {
      try {
        const c: ContactRow = await api.contact(contactId);
        setName(c.name);
        setAlias(c.alias ?? '');
        setKind(c.kind);
        setEmail(c.email ?? '');
        setPhone(c.phone ?? '');
        setDocument(c.document ?? '');
        setBirth(c.birth_date ?? '');
        setTags(c.tags.join(', '));
        setNotes(c.notes ?? '');
        setMarketing(c.accepts_marketing);
        setActive(c.is_active);
      } catch (e) {
        setError(e instanceof ApiError ? e.message : 'No se pudo cargar el contacto');
      } finally {
        setLoading(false);
      }
    })();
  }, [contactId]);

  const save = async () => {
    if (!name.trim()) {
      setError('El nombre es obligatorio.');
      return;
    }
    if (email.trim() && !/^\S+@\S+\.\S+$/.test(email.trim())) {
      setError('El email no es válido.');
      return;
    }
    setSaving(true);
    setError(null);
    try {
      await api.saveContact(contactId, {
        name: name.trim(),
        kind,
        alias: alias.trim() || null,
        email: email.trim() || null,
        phone: phone.trim() || null,
        document: document.trim() || null,
        birth_date: birth.trim() || null,
        notes: notes.trim() || null,
        accepts_marketing: marketing,
        is_active: active,
        tags: tags.split(',').map((t) => t.trim()).filter(Boolean),
      });
      router.back();
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'No se pudo guardar el contacto');
    } finally {
      setSaving(false);
    }
  };

  const remove = () => {
    if (!contactId) return;
    Alert.alert('Eliminar contacto', `¿Eliminar a ${name}?`, [
      { text: 'Cancelar', style: 'cancel' },
      {
        text: 'Eliminar',
        style: 'destructive',
        onPress: () =>
          void (async () => {
            try {
              await api.deleteContact(contactId);
              router.back();
            } catch (e) {
              setError(e instanceof ApiError ? e.message : 'No se pudo eliminar');
            }
          })(),
      },
    ]);
  };

  if (loading) {
    return (
      <View style={styles.root}>
        <FxHeader title="Contacto" onBack={() => router.back()} />
        <ActivityIndicator style={{ marginTop: 24 }} color={fx.brand} />
      </View>
    );
  }

  return (
    <View style={styles.root}>
      <FxHeader title={contactId ? 'Editar contacto' : 'Nuevo contacto'} onBack={() => router.back()} />
      <ScrollView contentContainerStyle={styles.body} keyboardShouldPersistTaps="handled">
        <Field label="Nombre" value={name} onChangeText={setName} editable={canWrite} />
        <Field label="Alias" value={alias} onChangeText={setAlias} editable={canWrite} />
        <AppText weight="semibold" style={styles.label}>Tipo</AppText>
        <View style={styles.chips}>
          {KINDS.map((k) => (
            <Chip key={k.key} label={k.label} selected={kind === k.key} onPress={() => canWrite && setKind(k.key)} />
          ))}
        </View>
        <Field label="Email" value={email} onChangeText={setEmail} autoCapitalize="none" keyboardType="email-address" editable={canWrite} />
        <Field label="Teléfono" value={phone} onChangeText={setPhone} keyboardType="phone-pad" editable={canWrite} />
        <Field label="Documento" value={document} onChangeText={setDocument} editable={canWrite} />
        <Field label="Nacimiento (AAAA-MM-DD)" value={birth} onChangeText={setBirth} placeholder="1990-05-31" editable={canWrite} />
        <Field label="Etiquetas (separadas por coma)" value={tags} onChangeText={setTags} editable={canWrite} />
        <Field label="Notas" value={notes} onChangeText={setNotes} multiline editable={canWrite} />
        <View style={styles.chips}>
          <Chip label={marketing ? 'Acepta difusión ✓' : 'No acepta difusión'} selected={marketing} onPress={() => canWrite && setMarketing((v) => !v)} />
          <Chip label={active ? 'Activo' : 'Inactivo'} selected={active} onPress={() => canWrite && setActive((v) => !v)} />
        </View>
        {error ? <AppText style={styles.error}>{error}</AppText> : null}
        {canWrite ? <PrimaryButton title="Guardar" icon="save-outline" loading={saving} onPress={() => void save()} /> : null}
        {canWrite && contactId ? <PrimaryButton title="Eliminar" variant="danger" onPress={remove} /> : null}
      </ScrollView>
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: fx.canvas },
  body: { padding: fx.space.md, gap: 12, paddingBottom: 64 },
  label: { color: fx.inkMuted },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  error: { color: fx.danger },
});
