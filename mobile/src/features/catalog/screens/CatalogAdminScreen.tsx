import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { FlatList, RefreshControl, Switch, View } from 'react-native';

import { usePermission } from '@/features/access/useCapabilities';
import { isApiError } from '@/services/api/errors';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Badge, BottomSheet, Button, Card, ChipGroup, ConfirmDialog, EmptyState, Input, QueryView, Stepper, Text, useTheme } from '@/ui';

import { CATALOG_KINDS, type CatalogItem, catalogAdminApi, type CatalogKind } from '../admin';

/** Categorías, sectores y descuentos en una sola pantalla con pestañas. */
export function CatalogAdminScreen({ initial = 'categories' }: { initial?: CatalogKind }) {
  const t = useTheme();
  const [kind, setKind] = useState<CatalogKind>(initial);
  const canWrite = usePermission('catalog.write');
  const list = useQuery({ queryKey: ['catalog', 'admin', kind], queryFn: () => catalogAdminApi.list(kind) });
  const [editing, setEditing] = useState<CatalogItem | 'new' | null>(null);
  const [removing, setRemoving] = useState<CatalogItem | null>(null);
  const remove = useApiMutation((i: CatalogItem) => catalogAdminApi.remove(kind, i.id), { invalidate: [['catalog']], success: (r) => r.message ?? 'Eliminado' });
  const meta = CATALOG_KINDS[kind];

  return (
    <View style={{ flex: 1, backgroundColor: t.colors.background }}>
      <QueryView query={list}>
        {(rows) => (
          <FlatList
            data={rows}
            keyExtractor={(i) => String(i.id)}
            contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.sm, paddingBottom: 96, maxWidth: 900, width: '100%', alignSelf: 'center' }}
            refreshControl={<RefreshControl refreshing={list.isRefetching} onRefresh={() => void list.refetch()} />}
            ListHeaderComponent={<ChipGroup value={kind} onChange={setKind} options={(Object.keys(CATALOG_KINDS) as CatalogKind[]).map((k) => ({ value: k, label: CATALOG_KINDS[k].title }))} />}
            ListEmptyComponent={<EmptyState title={`Sin ${meta.title.toLowerCase()}`} />}
            renderItem={({ item }) => (
              <Card>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
                  <Text variant="subtitle" style={{ flex: 1 }}>
                    {item.name}
                  </Text>
                  {kind === 'discounts' && item.percentage != null ? <Badge label={`${item.percentage}%`} tone="info" /> : null}
                  {!item.is_active ? <Badge label="Inactivo" tone="warning" /> : null}
                </View>
                {item.description ? <Text variant="caption" tone="muted">{item.description}</Text> : null}
                {canWrite ? (
                  <View style={{ flexDirection: 'row', justifyContent: 'flex-end', gap: t.spacing.sm }}>
                    <Button label="Editar" variant="secondary" icon="create-outline" onPress={() => setEditing(item)} accessibilityHint={item.name} />
                    <Button label="Eliminar" variant="ghost" icon="trash-outline" onPress={() => setRemoving(item)} accessibilityHint={item.name} />
                  </View>
                ) : null}
              </Card>
            )}
          />
        )}
      </QueryView>
      {canWrite ? (
        <View style={{ position: 'absolute', right: t.spacing.lg, bottom: t.spacing.lg }}>
          <Button label={`Nueva ${meta.singular}`.replace('Nueva sector', 'Nuevo sector').replace('Nueva descuento', 'Nuevo descuento')} icon="add" onPress={() => setEditing('new')} testID="catalog-new" />
        </View>
      ) : null}
      {editing ? <ItemSheet key={`${kind}-${editing === 'new' ? 'new' : editing.id}`} kind={kind} item={editing === 'new' ? null : editing} onClose={() => setEditing(null)} /> : null}
      <ConfirmDialog
        visible={!!removing}
        title={`Eliminar ${meta.singular}`}
        message={removing?.name ?? ''}
        confirmLabel="Eliminar"
        destructive
        loading={remove.isPending}
        onCancel={() => setRemoving(null)}
        onConfirm={() => remove.mutate(removing!, { onSettled: () => setRemoving(null) })}
      />
    </View>
  );
}

function ItemSheet({ kind, item, onClose }: { kind: CatalogKind; item: CatalogItem | null; onClose: () => void }) {
  const t = useTheme();
  const [name, setName] = useState(item?.name ?? '');
  const [description, setDescription] = useState(item?.description ?? '');
  const [isActive, setActive] = useState(item?.is_active ?? true);
  const [order, setOrder] = useState(item?.display_order ?? 0);
  const [pct, setPct] = useState(item?.percentage != null ? String(item.percentage) : '');
  const pctNum = Number(pct.replace(',', '.'));
  const save = useApiMutation(() => catalogAdminApi.save(kind, item?.id ?? null, { name, description, isActive, displayOrder: order, percentage: pctNum }), {
    invalidate: [['catalog']],
    success: item ? 'Guardado' : 'Creado',
    onSuccess: onClose,
  });
  const fe = (k: string) => (isApiError(save.error) ? save.error.fieldError(k) : undefined);
  const valid = name.trim() && (kind !== 'discounts' || (pct.trim() !== '' && pctNum >= 0 && pctNum <= 100));
  return (
    <BottomSheet visible onClose={onClose} title={item ? `Editar ${CATALOG_KINDS[kind].singular}` : CATALOG_KINDS[kind].title}>
      <Input label="Nombre" value={name} onChangeText={setName} error={fe('name')} />
      {kind === 'discounts' ? <Input label="Porcentaje" value={pct} onChangeText={setPct} keyboardType="decimal-pad" error={fe('percentage')} /> : null}
      {kind === 'categories' ? <Stepper label="Orden" value={order} onChange={setOrder} min={0} max={9999} /> : null}
      <Input label="Descripción" value={description} onChangeText={setDescription} multiline />
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
        <Switch value={isActive} onValueChange={setActive} accessibilityLabel="Activo" />
        <Text>Activo</Text>
      </View>
      <Button label="Guardar" fullWidth disabled={!valid} loading={save.isPending} onPress={() => save.mutate(undefined)} />
    </BottomSheet>
  );
}
