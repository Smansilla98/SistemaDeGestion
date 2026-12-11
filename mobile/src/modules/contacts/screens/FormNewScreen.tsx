import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Switch, View } from 'react-native';

import { isApiError } from '@/services/api/errors';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Button, Input, Screen, Select, Text, useTheme } from '@/ui';

import { CONTACT_KINDS, contactsApi, FORM_TARGETS } from '../api';

export function FormNewScreen() {
  const t = useTheme();
  const router = useRouter();
  const [name, setName] = useState('');
  const [target, setTarget] = useState('CONTACTOS');
  const [url, setUrl] = useState('');
  const [kind, setKind] = useState<string>('PUBLICO');
  const [tags, setTags] = useState('');
  const [auto, setAuto] = useState(true);
  const save = useApiMutation(() => contactsApi.createForm({ name: name.trim(), target, sheet_url: url.trim(), contact_kind: kind, tags, auto_sync: auto }), {
    invalidate: [['contacts']],
    success: 'Formulario vinculado',
    onSuccess: (r) => router.replace({ pathname: '/forms/[id]', params: { id: String(r.data.id) } }),
  });
  const fe = (k: string) => (isApiError(save.error) ? save.error.fieldError(k) : undefined);
  return (
    <Screen>
      <Text variant="title">Vincular formulario</Text>
      <Text tone="muted">Pegá el enlace de la planilla de respuestas (Google Sheets) compartida con “cualquiera con el enlace”.</Text>
      <Input label="Nombre" value={name} onChangeText={setName} error={fe('name')} />
      <Select label="Qué importa" value={target} options={Object.entries(FORM_TARGETS).map(([value, label]) => ({ value, label }))} onChange={setTarget} />
      <Input label="Enlace de la planilla" value={url} onChangeText={setUrl} autoCapitalize="none" keyboardType="url" error={fe('sheet_url')} />
      <Select label="Tipo de contacto" value={kind} options={Object.entries(CONTACT_KINDS).map(([value, label]) => ({ value, label }))} onChange={setKind} />
      <Input label="Etiquetas (separadas por coma)" value={tags} onChangeText={setTags} />
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
        <Switch value={auto} onValueChange={setAuto} accessibilityLabel="Sincronizar automáticamente" />
        <Text>Sincronizar automáticamente</Text>
      </View>
      <Button label="Vincular" fullWidth disabled={!name.trim() || !url.trim()} loading={save.isPending} onPress={() => save.mutate(undefined)} />
    </Screen>
  );
}
