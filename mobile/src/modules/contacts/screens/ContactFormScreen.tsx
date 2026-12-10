import { useQuery } from '@tanstack/react-query';
import { Linking, Switch, View } from 'react-native';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';

import { usePermission } from '@/features/access/useCapabilities';
import { isApiError } from '@/services/api/errors';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Button, ConfirmDialog, Input, Loader, Screen, Select, Text, useTheme } from '@/ui';

import { type Contact, CONTACT_KINDS, contactsApi } from '../api';

export function ContactFormScreen() {
  const id = useLocalSearchParams<{ id: string }>().id;
  const isNew = id === 'new';
  const contact = useQuery({ queryKey: ['contacts', 'detail', id], queryFn: () => contactsApi.show(Number(id)), enabled: !isNew });
  if (!isNew && !contact.data) return <Loader fullScreen />;
  return <ContactForm key={contact.data?.id ?? 'new'} contact={contact.data ?? null} />;
}

function ContactForm({ contact }: { contact: Contact | null }) {
  const t = useTheme();
  const router = useRouter();
  const canEdit = usePermission(contact ? 'contacts.update' : 'contacts.write');
  const canDelete = usePermission('contacts.delete');
  const [f, setF] = useState({
    name: contact?.name ?? '',
    kind: contact?.kind ?? 'PUBLICO',
    alias: contact?.alias ?? '',
    email: contact?.email ?? '',
    phone: contact?.phone ?? '',
    document: contact?.document ?? '',
    birth_date: contact?.birth_date?.slice(0, 10) ?? '',
    notes: contact?.notes ?? '',
    accepts_marketing: contact?.accepts_marketing ?? false,
  });
  const [confirm, setConfirm] = useState(false);
  const set = <K extends keyof typeof f>(k: K, v: (typeof f)[K]) => setF((p) => ({ ...p, [k]: v }));
  const save = useApiMutation(() => contactsApi.save(contact?.id ?? null, f), { invalidate: [['contacts']], success: contact ? 'Contacto actualizado' : 'Contacto creado', onSuccess: () => router.back() });
  const remove = useApiMutation(() => contactsApi.remove(contact!.id), { invalidate: [['contacts']], success: 'Contacto eliminado', onSuccess: () => router.back() });
  const fe = (k: string) => (isApiError(save.error) ? save.error.fieldError(k) : undefined);

  return (
    <Screen>
      <Text variant="title">{contact ? contact.name : 'Nuevo contacto'}</Text>
      <Input label="Nombre" value={f.name} onChangeText={(v) => set('name', v)} error={fe('name')} editable={canEdit} testID="contact-name" />
      <Select label="Tipo" value={f.kind} options={Object.entries(CONTACT_KINDS).map(([value, label]) => ({ value, label }))} onChange={(v) => set('kind', v)} disabled={!canEdit} />
      <Input label="Alias" value={f.alias} onChangeText={(v) => set('alias', v)} editable={canEdit} />
      <Input label="Teléfono / WhatsApp" value={f.phone} onChangeText={(v) => set('phone', v)} keyboardType="phone-pad" error={fe('phone')} editable={canEdit} />
      <Input label="Email" value={f.email} onChangeText={(v) => set('email', v)} keyboardType="email-address" autoCapitalize="none" error={fe('email')} editable={canEdit} />
      <Input label="Documento" value={f.document} onChangeText={(v) => set('document', v)} editable={canEdit} />
      <Input label="Fecha de nacimiento (AAAA-MM-DD)" value={f.birth_date} onChangeText={(v) => set('birth_date', v)} error={fe('birth_date')} editable={canEdit} />
      <Input label="Notas" value={f.notes} onChangeText={(v) => set('notes', v)} multiline editable={canEdit} />
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
        <Switch value={f.accepts_marketing} onValueChange={(v) => set('accepts_marketing', v)} disabled={!canEdit} accessibilityLabel="Acepta recibir novedades" />
        <Text>Acepta recibir novedades</Text>
      </View>
      {contact?.phone ? (
        <Button label="Escribir por WhatsApp" icon="logo-whatsapp" variant="secondary" onPress={() => void Linking.openURL(`https://wa.me/${contact.phone!.replace(/\D/g, '')}`)} />
      ) : null}
      {canEdit ? <Button label="Guardar" icon="save-outline" fullWidth disabled={!f.name.trim()} loading={save.isPending} onPress={() => save.mutate(undefined)} testID="contact-save" /> : null}
      {contact && canDelete ? <Button label="Eliminar contacto" variant="danger" icon="trash-outline" onPress={() => setConfirm(true)} /> : null}
      <ConfirmDialog
        visible={confirm}
        title="Eliminar contacto"
        message="Se elimina el contacto y sus vínculos."
        confirmLabel="Eliminar"
        destructive
        loading={remove.isPending}
        onCancel={() => setConfirm(false)}
        onConfirm={() => remove.mutate(undefined, { onSettled: () => setConfirm(false) })}
      />
    </Screen>
  );
}
