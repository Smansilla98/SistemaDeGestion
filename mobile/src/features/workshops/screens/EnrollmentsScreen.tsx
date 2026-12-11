import { useQuery } from '@tanstack/react-query';
import { useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Linking, RefreshControl, ScrollView, View } from 'react-native';

import { normalizeSearch } from '@/features/catalog/api';
import { usePermission } from '@/features/access/useCapabilities';
import { isApiError } from '@/services/api/errors';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Badge, BottomSheet, Button, Card, ChipGroup, ConfirmDialog, Input, ListRow, QueryView, SearchBar, Select, Text, useTheme } from '@/ui';

import { type Enrollment, ENROLLMENT_STATUS, workshopsApi } from '../api';

const TONE: Record<string, 'success' | 'warning' | 'danger' | 'neutral'> = { ACTIVA: 'success', EN_ESPERA: 'warning', CANCELADA: 'danger', FINALIZADA: 'neutral' };

export function EnrollmentsScreen() {
  const t = useTheme();
  const id = Number(useLocalSearchParams<{ id: string }>().id);
  const canWrite = usePermission('workshops.write');
  const q = useQuery({ queryKey: ['workshops', 'enrollments', id], queryFn: () => workshopsApi.enrollments(id) });
  const [filter, setFilter] = useState<string | null>('ACTIVA');
  const [adding, setAdding] = useState(false);
  const [editing, setEditing] = useState<Enrollment | null>(null);
  const [confirm, setConfirm] = useState<{ e: Enrollment; kind: 'cancel' | 'delete' } | null>(null);
  const act = useApiMutation(
    (c: { e: Enrollment; kind: 'cancel' | 'delete' }) => (c.kind === 'cancel' ? workshopsApi.cancelEnrollment(id, c.e.id) : workshopsApi.deleteEnrollment(id, c.e.id)),
    { invalidate: [['workshops']], success: (r) => r.message ?? 'Listo' },
  );

  return (
    <ScrollView
      style={{ backgroundColor: t.colors.background }}
      contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.md, maxWidth: 900, width: '100%', alignSelf: 'center' }}
      refreshControl={<RefreshControl refreshing={q.isRefetching} onRefresh={() => void q.refetch()} />}
    >
      <QueryView query={q}>
        {(d) => {
          const rows = filter ? d.enrollments.filter((e) => e.status === filter) : d.enrollments;
          const count = (s: string) => d.enrollments.filter((e) => e.status === s).length;
          return (
            <>
              <Text variant="subtitle">
                {d.active_count} activas{d.capacity ? ` · cupo ${d.capacity}` : ''}
                {d.capacity && d.active_count >= d.capacity ? ' · completo (nuevas van a lista de espera)' : ''}
              </Text>
              <ChipGroup value={filter} onChange={setFilter} options={[{ value: null, label: 'Todas', count: d.enrollments.length }, ...Object.entries(ENROLLMENT_STATUS).map(([value, label]) => ({ value: value as string | null, label, count: count(value) }))]} />
              {canWrite ? <Button label="Inscribir" icon="person-add-outline" onPress={() => setAdding(true)} testID="enroll-open" /> : null}
              {rows.length === 0 ? <Text tone="muted">Sin inscripciones.</Text> : null}
              {rows.map((e) => (
                <Card key={e.id} testID={`enrollment-${e.id}`}>
                  <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
                    <Text variant="subtitle" style={{ flex: 1 }}>
                      {e.name}
                    </Text>
                    <Badge label={`${e.status_label ?? ENROLLMENT_STATUS[e.status] ?? e.status}${e.waitlist_position ? ` #${e.waitlist_position}` : ''}`} tone={TONE[e.status] ?? 'neutral'} />
                  </View>
                  <Text variant="caption" tone="muted">
                    {[e.phone, e.email].filter(Boolean).join(' · ') || 'Sin datos de contacto'}
                  </Text>
                  {e.note ? <Text variant="caption">{e.note}</Text> : null}
                  <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: t.spacing.sm }}>
                    {e.phone ? <Button label="WhatsApp" icon="logo-whatsapp" variant="ghost" onPress={() => void Linking.openURL(`https://wa.me/${e.phone!.replace(/\D/g, '')}`)} /> : null}
                    {canWrite ? <Button label="Editar" variant="secondary" onPress={() => setEditing(e)} /> : null}
                    {canWrite && (e.status === 'ACTIVA' || e.status === 'EN_ESPERA') ? <Button label="Dar de baja" variant="ghost" onPress={() => setConfirm({ e, kind: 'cancel' })} /> : null}
                    {canWrite ? <Button label="Eliminar" variant="ghost" icon="trash-outline" onPress={() => setConfirm({ e, kind: 'delete' })} /> : null}
                  </View>
                </Card>
              ))}
            </>
          );
        }}
      </QueryView>
      {adding ? <EnrollSheet workshopId={id} onClose={() => setAdding(false)} /> : null}
      {editing ? <EditSheet key={editing.id} workshopId={id} enrollment={editing} onClose={() => setEditing(null)} /> : null}
      <ConfirmDialog
        visible={!!confirm}
        title={confirm?.kind === 'delete' ? 'Eliminar inscripción' : 'Dar de baja'}
        message={confirm?.kind === 'delete' ? `Se borra la inscripción de ${confirm.e.name} (no se puede deshacer).` : `${confirm?.e.name} deja el taller; si hay lista de espera, entra la primera persona.`}
        confirmLabel={confirm?.kind === 'delete' ? 'Eliminar' : 'Dar de baja'}
        destructive
        loading={act.isPending}
        onCancel={() => setConfirm(null)}
        onConfirm={() => act.mutate(confirm!, { onSettled: () => setConfirm(null) })}
      />
    </ScrollView>
  );
}

function EnrollSheet({ workshopId, onClose }: { workshopId: number; onClose: () => void }) {
  const t = useTheme();
  const contacts = useQuery({ queryKey: ['workshops', 'contacts', workshopId], queryFn: () => workshopsApi.contacts(workshopId) });
  const [mode, setMode] = useState<'existing' | 'new'>('existing');
  const [search, setSearch] = useState('');
  const [f, setF] = useState({ name: '', phone: '', email: '', note: '' });
  const enroll = useApiMutation((input: Parameters<typeof workshopsApi.enroll>[1]) => workshopsApi.enroll(workshopId, input), {
    invalidate: [['workshops'], ['contacts']],
    success: (r) => r.data.message ?? r.message ?? 'Inscripción confirmada.',
    onSuccess: onClose,
  });
  const fe = (k: string) => (isApiError(enroll.error) ? enroll.error.fieldError(k) : undefined);
  const needle = normalizeSearch(search);
  const list = (contacts.data ?? []).filter((c) => !needle || normalizeSearch(c.name).includes(needle)).slice(0, 30);
  return (
    <BottomSheet visible onClose={onClose} title="Inscribir">
      <ChipGroup value={mode} onChange={setMode} options={[{ value: 'existing', label: 'Contacto existente' }, { value: 'new', label: 'Persona nueva' }]} />
      {mode === 'existing' ? (
        <View style={{ gap: t.spacing.sm }}>
          <SearchBar value={search} onChangeText={setSearch} placeholder="Buscar contacto" />
          <QueryView query={contacts}>
            {() => (
              <View>
                {list.length === 0 ? <Text tone="muted">Sin resultados.</Text> : null}
                {list.map((c) => (
                  <ListRow key={c.id} title={c.name} subtitle={c.kind} onPress={() => enroll.mutate({ contactId: c.id })} testID={`enroll-contact-${c.id}`} />
                ))}
              </View>
            )}
          </QueryView>
        </View>
      ) : (
        <>
          <Input label="Nombre y apellido" value={f.name} onChangeText={(v) => setF((p) => ({ ...p, name: v }))} error={fe('new_name')} />
          <Input label="Teléfono / WhatsApp" value={f.phone} keyboardType="phone-pad" onChangeText={(v) => setF((p) => ({ ...p, phone: v }))} />
          <Input label="Email" value={f.email} keyboardType="email-address" autoCapitalize="none" onChangeText={(v) => setF((p) => ({ ...p, email: v }))} error={fe('new_email')} />
          <Input label="Nota" value={f.note} onChangeText={(v) => setF((p) => ({ ...p, note: v }))} />
          <Button label="Inscribir" fullWidth disabled={!f.name.trim()} loading={enroll.isPending} onPress={() => enroll.mutate(f)} />
        </>
      )}
    </BottomSheet>
  );
}

function EditSheet({ workshopId, enrollment, onClose }: { workshopId: number; enrollment: Enrollment; onClose: () => void }) {
  const [f, setF] = useState({ name: enrollment.name, phone: enrollment.phone ?? '', email: enrollment.email ?? '', status: enrollment.status, note: enrollment.note ?? '' });
  const save = useApiMutation(() => workshopsApi.updateEnrollment(workshopId, { id: enrollment.id, ...f }), { invalidate: [['workshops']], success: 'Inscripción actualizada', onSuccess: onClose });
  const fe = (k: string) => (isApiError(save.error) ? save.error.fieldError(k) : undefined);
  return (
    <BottomSheet visible onClose={onClose} title="Editar inscripción">
      <Input label="Nombre" value={f.name} onChangeText={(v) => setF((p) => ({ ...p, name: v }))} error={fe('name')} />
      <Input label="Teléfono" value={f.phone} keyboardType="phone-pad" onChangeText={(v) => setF((p) => ({ ...p, phone: v }))} />
      <Input label="Email" value={f.email} autoCapitalize="none" keyboardType="email-address" onChangeText={(v) => setF((p) => ({ ...p, email: v }))} error={fe('email')} />
      <Select label="Estado" value={f.status} options={Object.entries(ENROLLMENT_STATUS).map(([value, label]) => ({ value, label }))} onChange={(v) => setF((p) => ({ ...p, status: v }))} />
      <Input label="Nota" value={f.note} onChangeText={(v) => setF((p) => ({ ...p, note: v }))} />
      <Button label="Guardar" fullWidth disabled={!f.name.trim()} loading={save.isPending} onPress={() => save.mutate(undefined)} />
    </BottomSheet>
  );
}
