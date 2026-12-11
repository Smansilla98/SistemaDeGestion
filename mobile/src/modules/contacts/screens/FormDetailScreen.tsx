import { useQuery } from '@tanstack/react-query';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Linking, RefreshControl, ScrollView, View } from 'react-native';

import { formatDateTime } from '@/core/format/dates';
import { usePermission } from '@/features/access/useCapabilities';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Button, Card, ChipGroup, ConfirmDialog, ListRow, QueryView, Text, useTheme } from '@/ui';

import { contactsApi, FORM_ROW_STATUSES, rowSummary } from '../api';

const LABEL: Record<string, string> = { IMPORTADA: 'Importadas', ERROR: 'Con error', OMITIDA: 'Omitidas' };

export function FormDetailScreen() {
  const t = useTheme();
  const router = useRouter();
  const id = Number(useLocalSearchParams<{ id: string }>().id);
  const [estado, setEstado] = useState<string | null>(null);
  const canWrite = usePermission('contacts.write');
  const canDelete = usePermission('contacts.delete');
  const detail = useQuery({ queryKey: ['contacts', 'forms', id, estado], queryFn: () => contactsApi.form(id, estado) });
  const sync = useApiMutation(() => contactsApi.syncForm(id), { invalidate: [['contacts']], success: (r) => r.message ?? 'Sincronizado' });
  const remove = useApiMutation(() => contactsApi.deleteForm(id), { invalidate: [['contacts']], success: 'Formulario quitado', onSuccess: () => router.back() });
  const [confirm, setConfirm] = useState(false);

  return (
    <ScrollView
      style={{ backgroundColor: t.colors.background }}
      contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.md, maxWidth: 900, width: '100%', alignSelf: 'center' }}
      refreshControl={<RefreshControl refreshing={detail.isRefetching} onRefresh={() => void detail.refetch()} />}
    >
      <QueryView query={detail}>
        {(d) => (
          <>
            <Card>
              <Text variant="title">{d.source.name}</Text>
              <Text variant="caption" tone="muted">
                {d.source.target_label ?? d.source.target} · {d.source.last_synced_at ? `última sincronización ${formatDateTime(d.source.last_synced_at)}` : 'nunca sincronizado'}
              </Text>
              {d.source.last_error ? <Text tone="danger">{d.source.last_error}</Text> : null}
              <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: t.spacing.sm }}>
                {canWrite ? <Button label="Sincronizar ahora" icon="sync-outline" loading={sync.isPending} onPress={() => sync.mutate(undefined)} /> : null}
                {d.source.sheet_url ? <Button label="Abrir planilla" icon="open-outline" variant="secondary" onPress={() => void Linking.openURL(d.source.sheet_url!)} /> : null}
                {canDelete ? <Button label="Quitar" icon="trash-outline" variant="ghost" onPress={() => setConfirm(true)} /> : null}
              </View>
            </Card>
            <ChipGroup
              value={estado}
              onChange={setEstado}
              options={[{ value: null, label: 'Todas' }, ...FORM_ROW_STATUSES.map((s) => ({ value: s as string | null, label: LABEL[s]!, count: d.counts[s] ?? 0 }))]}
            />
            <Card>
              {d.rows.length === 0 ? <Text tone="muted">Sin filas.</Text> : null}
              {d.rows.map((r) => (
                <ListRow
                  key={r.id}
                  title={rowSummary(r.data) || `Fila ${r.id}`}
                  subtitle={`${LABEL[r.status] ?? r.status}${r.message ? ` · ${r.message}` : ''}`}
                  onPress={r.contact_id ? () => router.push({ pathname: '/contacts/[id]', params: { id: String(r.contact_id) } }) : undefined}
                />
              ))}
            </Card>
            <ConfirmDialog
              visible={confirm}
              title="Quitar formulario"
              message="Lo que ya se importó se conserva."
              confirmLabel="Quitar"
              destructive
              loading={remove.isPending}
              onCancel={() => setConfirm(false)}
              onConfirm={() => remove.mutate(undefined, { onSettled: () => setConfirm(false) })}
            />
          </>
        )}
      </QueryView>
    </ScrollView>
  );
}
