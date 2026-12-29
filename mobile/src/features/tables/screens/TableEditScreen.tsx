import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';

import { canManageFloor } from '@/features/auth/roles';
import { useSessionStore } from '@/features/auth/store/sessionStore';
import { isApiError } from '@/services/api/errors';
import { qk } from '@/services/query/keys';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Button, ConfirmDialog, Input, Loader, Screen, Select, Stepper, Text } from '@/ui';

import { type Table, TABLE_STATUS_LABEL, TABLE_STATUSES, type TableStatus, tablesApi } from '../api';
import { useTableDetail, useTablesLayout } from '../hooks';

/** Alta (`id` = "new") o edición de una mesa: número, capacidad, sector y estado. */
export function TableEditScreen() {
  const params = useLocalSearchParams<{ id: string; sectorId?: string }>();
  const isNew = params.id === 'new';
  const detail = useTableDetail(isNew ? Number.NaN : Number(params.id));
  const table = detail.data?.table;
  if (!isNew && !table) return <Loader fullScreen />;
  return <TableForm key={table?.id ?? 'new'} table={table ?? null} defaultSectorId={params.sectorId ? Number(params.sectorId) : null} />;
}

function TableForm({ table, defaultSectorId }: { table: Table | null; defaultSectorId: number | null }) {
  const router = useRouter();
  const layout = useTablesLayout(null);
  const canDelete = canManageFloor(useSessionStore((s) => s.user?.role));
  const [number, setNumber] = useState(table?.number ?? '');
  const [capacity, setCapacity] = useState(table?.capacity || 4);
  const [sectorChoice, setSectorId] = useState<number | null>(table?.sectorId ?? defaultSectorId);
  const [status, setStatus] = useState<TableStatus>(table?.status ?? 'LIBRE');
  const [confirmDelete, setConfirmDelete] = useState(false);
  const sectorId = sectorChoice ?? layout.data?.sectors[0]?.id ?? null;

  const save = useApiMutation(
    () =>
      table
        ? tablesApi.update(table.id, { sector_id: sectorId ?? undefined, number: number.trim(), capacity, status })
        : tablesApi.create({ sector_id: sectorId ?? 0, number: number.trim(), capacity }),
    { invalidate: [qk.tables], success: table ? 'Mesa guardada' : 'Mesa creada', onSuccess: () => router.back() },
  );
  const remove = useApiMutation(() => tablesApi.remove(table?.id ?? 0), {
    invalidate: [qk.tables],
    success: 'Mesa eliminada',
    onSuccess: () => router.dismissTo('/tables'),
  });
  const fe = (f: string) => (isApiError(save.error) ? save.error.fieldError(f) : undefined);

  return (
    <Screen>
      <Text variant="title">{table ? `Editar mesa ${table.number}` : 'Nueva mesa'}</Text>
      <Input label="Número o nombre" value={number} onChangeText={setNumber} error={fe('number')} testID="table-number" />
      <Text variant="label">Capacidad</Text>
      <Stepper value={capacity} onChange={setCapacity} label="Capacidad" max={50} />
      <Select
        label="Sector"
        value={sectorId}
        options={(layout.data?.sectors ?? []).map((s) => ({ value: s.id, label: s.name }))}
        onChange={setSectorId}
        error={fe('sector_id')}
      />
      {table ? <Select label="Estado" value={status} options={TABLE_STATUSES.map((s) => ({ value: s, label: TABLE_STATUS_LABEL[s] }))} onChange={setStatus} /> : null}
      <Button label="Guardar" icon="save-outline" fullWidth loading={save.isPending} disabled={!number.trim() || sectorId == null} onPress={() => save.mutate(undefined)} testID="table-save" />
      {table && canDelete ? <Button label="Eliminar mesa" icon="trash-outline" variant="danger" onPress={() => setConfirmDelete(true)} /> : null}
      <ConfirmDialog
        visible={confirmDelete}
        title="Eliminar mesa"
        message="Se elimina la mesa del salón. No se puede deshacer."
        confirmLabel="Eliminar"
        destructive
        loading={remove.isPending}
        onCancel={() => setConfirmDelete(false)}
        onConfirm={() => remove.mutate(undefined, { onSettled: () => setConfirmDelete(false) })}
      />
    </Screen>
  );
}
