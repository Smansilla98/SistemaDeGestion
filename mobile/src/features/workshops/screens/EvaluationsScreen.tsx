import { useQuery } from '@tanstack/react-query';
import { useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { RefreshControl, ScrollView, View } from 'react-native';

import { formatDateTime, toApiDate } from '@/core/format/dates';
import { usePermission } from '@/features/access/useCapabilities';
import { isApiError } from '@/services/api/errors';
import { useApiMutation } from '@/services/query/useApiMutation';
import { BottomSheet, Button, Card, ConfirmDialog, Input, QueryView, Select, Text, useTheme } from '@/ui';

import { type Evaluation, isIsoDate, workshopsApi } from '../api';

export function EvaluationsScreen() {
  const t = useTheme();
  const id = Number(useLocalSearchParams<{ id: string }>().id);
  const canEdit = usePermission('workshops.attendance');
  const evals = useQuery({ queryKey: ['workshops', 'evaluations', id], queryFn: () => workshopsApi.evaluations(id) });
  const [editing, setEditing] = useState<Evaluation | 'new' | null>(null);
  const [removing, setRemoving] = useState<Evaluation | null>(null);
  const remove = useApiMutation((e: Evaluation) => workshopsApi.deleteEvaluation(id, e.id), { invalidate: [['workshops']], success: 'Evaluación eliminada' });

  return (
    <ScrollView
      style={{ backgroundColor: t.colors.background }}
      contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.md, maxWidth: 900, width: '100%', alignSelf: 'center' }}
      refreshControl={<RefreshControl refreshing={evals.isRefetching} onRefresh={() => void evals.refetch()} />}
    >
      {canEdit ? <Button label="Nueva evaluación" icon="add" onPress={() => setEditing('new')} testID="eval-new" /> : null}
      <QueryView query={evals}>
        {(list) => (
          <>
            {list.length === 0 ? <Text tone="muted">Todavía no hay evaluaciones.</Text> : null}
            {list.map((e) => (
              <Card key={e.id}>
                <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                  <Text variant="subtitle" style={{ flex: 1 }}>
                    {e.contact_name}
                  </Text>
                  {e.grade ? <Text variant="subtitle">{e.grade}</Text> : null}
                </View>
                <Text>{e.title}</Text>
                <Text variant="caption" tone="muted">
                  {formatDateTime(e.evaluated_on, false)}
                </Text>
                {e.comment ? <Text variant="caption">{e.comment}</Text> : null}
                {canEdit ? (
                  <View style={{ flexDirection: 'row', gap: t.spacing.sm }}>
                    <Button label="Editar" variant="secondary" onPress={() => setEditing(e)} />
                    <Button label="Eliminar" variant="ghost" icon="trash-outline" onPress={() => setRemoving(e)} />
                  </View>
                ) : null}
              </Card>
            ))}
          </>
        )}
      </QueryView>
      {editing ? <EvaluationSheet key={editing === 'new' ? 'new' : editing.id} workshopId={id} evaluation={editing === 'new' ? null : editing} onClose={() => setEditing(null)} /> : null}
      <ConfirmDialog
        visible={!!removing}
        title="Eliminar evaluación"
        message={removing ? `${removing.title} de ${removing.contact_name}` : ''}
        confirmLabel="Eliminar"
        destructive
        loading={remove.isPending}
        onCancel={() => setRemoving(null)}
        onConfirm={() => remove.mutate(removing!, { onSettled: () => setRemoving(null) })}
      />
    </ScrollView>
  );
}

function EvaluationSheet({ workshopId, evaluation, onClose }: { workshopId: number; evaluation: Evaluation | null; onClose: () => void }) {
  const students = useQuery({ queryKey: ['workshops', 'enrollments', workshopId], queryFn: () => workshopsApi.enrollments(workshopId) });
  const [f, setF] = useState({
    contactId: evaluation?.contact_id ?? 0,
    title: evaluation?.title ?? '',
    grade: evaluation?.grade ?? '',
    comment: evaluation?.comment ?? '',
    evaluatedOn: evaluation?.evaluated_on?.slice(0, 10) ?? toApiDate(new Date()),
  });
  const save = useApiMutation(() => workshopsApi.saveEvaluation(workshopId, evaluation?.id ?? null, f), {
    invalidate: [['workshops']],
    success: evaluation ? 'Evaluación actualizada' : 'Evaluación registrada',
    onSuccess: onClose,
  });
  const fe = (k: string) => (isApiError(save.error) ? save.error.fieldError(k) : undefined);
  const options = (students.data?.enrollments ?? []).filter((e) => e.status !== 'CANCELADA' || e.contact_id === f.contactId).map((e) => ({ value: String(e.contact_id), label: e.name }));
  return (
    <BottomSheet visible onClose={onClose} title={evaluation ? 'Editar evaluación' : 'Nueva evaluación'}>
      <Select label="Alumno/a" value={f.contactId ? String(f.contactId) : ''} options={options} onChange={(v) => setF((p) => ({ ...p, contactId: Number(v) }))} disabled={!!evaluation} />
      {fe('contact_id') ? <Text tone="danger">{fe('contact_id')}</Text> : null}
      <Input label="Título (p. ej. Parcial, Muestra)" value={f.title} onChangeText={(v) => setF((p) => ({ ...p, title: v }))} error={fe('title')} />
      <Input label="Nota" value={f.grade} onChangeText={(v) => setF((p) => ({ ...p, grade: v }))} />
      <Input label="Fecha (AAAA-MM-DD)" value={f.evaluatedOn} onChangeText={(v) => setF((p) => ({ ...p, evaluatedOn: v }))} error={fe('evaluated_on')} />
      <Input label="Comentario" value={f.comment} multiline onChangeText={(v) => setF((p) => ({ ...p, comment: v }))} />
      <Button label="Guardar" fullWidth disabled={!f.contactId || !f.title.trim() || !isIsoDate(f.evaluatedOn)} loading={save.isPending} onPress={() => save.mutate(undefined)} />
    </BottomSheet>
  );
}
