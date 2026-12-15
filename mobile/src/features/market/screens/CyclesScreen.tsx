import { useRouter } from 'expo-router';
import { useState } from 'react';
import { FlatList, RefreshControl, View } from 'react-native';

import { formatDateTime } from '@/core/format/dates';
import { FeatureScreen } from '@/features/access/NoAccess';
import { usePermission } from '@/features/access/useCapabilities';
import { isApiError } from '@/services/api/errors';
import { useIdempotencyKey } from '@/services/api/idempotency';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Badge, type BadgeTone, BottomSheet, Button, Card, EmptyState, Input, Loader, QueryView, Text, useTheme } from '@/ui';

import { type CycleInput, fmtDate, marketApi } from '../api';
import { mk, useCycles } from '../hooks';
import { cycleFormErrors } from '../validation';

export const CYCLE_TONE: Record<string, BadgeTone> = { ABIERTO: 'success', CERRADO: 'warning', ENTREGADO: 'neutral' };

/** Ciclos de pedido (paginados) y alta de un ciclo nuevo. */
export function CyclesScreen() {
  return (
    <FeatureScreen feature="market">
      <Cycles />
    </FeatureScreen>
  );
}

function Cycles() {
  const t = useTheme();
  const router = useRouter();
  const canCreate = usePermission('market.create');
  const query = useCycles();
  const rows = query.data?.pages.flatMap((p) => p.data) ?? [];
  const [creating, setCreating] = useState(false);

  return (
    <View style={{ flex: 1, backgroundColor: t.colors.background, padding: t.spacing.md }}>
      <FlatList
        data={rows}
        keyExtractor={(c) => String(c.id)}
        contentContainerStyle={{ gap: t.spacing.sm, paddingBottom: 96, maxWidth: 900, width: '100%', alignSelf: 'center' }}
        onEndReached={() => query.hasNextPage && !query.isFetchingNextPage && void query.fetchNextPage()}
        refreshControl={<RefreshControl refreshing={query.isRefetching} onRefresh={() => void query.refetch()} />}
        ListEmptyComponent={
          <QueryView query={query}>
            {() => <EmptyState icon="repeat-outline" title="Sin ciclos de pedido" message={canCreate ? 'Abrí el primero con "Nuevo ciclo".' : undefined} />}
          </QueryView>
        }
        ListFooterComponent={query.isFetchingNextPage ? <Loader /> : null}
        renderItem={({ item }) => (
          <Card testID={`cycle-${item.id}`} onPress={() => router.push({ pathname: '/market/cycles/[id]', params: { id: String(item.id) } })} accessibilityLabel={`${item.name}, ${item.status_label ?? item.status}`}>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
              <Text variant="subtitle" style={{ flex: 1 }}>
                {item.name}
              </Text>
              <Badge label={item.status_label ?? item.status} tone={CYCLE_TONE[item.status] ?? 'neutral'} />
            </View>
            <Text variant="caption" tone="muted">
              Pedidos hasta {formatDateTime(item.closes_at)} · entrega {fmtDate(item.delivery_on)}
            </Text>
            {item.orders_count != null ? <Text variant="caption">{item.orders_count} pedidos</Text> : null}
          </Card>
        )}
      />
      {canCreate ? (
        <View style={{ position: 'absolute', right: t.spacing.lg, bottom: t.spacing.lg }}>
          <Button label="Nuevo ciclo" icon="add" onPress={() => setCreating(true)} testID="cycle-new" />
        </View>
      ) : null}
      {creating ? <NewCycleSheet onClose={() => setCreating(false)} onCreated={(id) => router.push({ pathname: '/market/cycles/[id]', params: { id: String(id) } })} /> : null}
    </View>
  );
}

function NewCycleSheet({ onClose, onCreated }: { onClose: () => void; onCreated: (id: number) => void }) {
  const keys = useIdempotencyKey();
  const [f, setF] = useState<CycleInput>({ name: '', opens_at: '', closes_at: '', delivery_on: '', notes: '' });
  const set = (k: keyof CycleInput, v: string) => setF((p) => ({ ...p, [k]: v }));
  const errors = cycleFormErrors(f);
  const save = useApiMutation((input: CycleInput) => marketApi.createCycle(input, keys.keyFor(input)), {
    invalidate: [mk.all],
    success: 'Ciclo creado',
    toastErrors: true,
    onSuccess: (r) => {
      keys.reset();
      onClose();
      onCreated(r.data.id);
    },
  });
  const fe = (k: keyof CycleInput) => (f[k] ? errors[k] : undefined) ?? (isApiError(save.error) ? save.error.fieldError(k) : undefined);
  return (
    <BottomSheet visible onClose={onClose} title="Nuevo ciclo de pedidos">
      <View style={{ gap: 12 }}>
        <Input label="Nombre" value={f.name} onChangeText={(v) => set('name', v)} maxLength={255} error={fe('name')} testID="cycle-name" />
        <Input label="Abre (AAAA-MM-DD HH:MM)" value={f.opens_at} onChangeText={(v) => set('opens_at', v)} error={fe('opens_at')} testID="cycle-opens" />
        <Input label="Cierra (AAAA-MM-DD HH:MM)" value={f.closes_at} onChangeText={(v) => set('closes_at', v)} error={fe('closes_at')} testID="cycle-closes" />
        <Input label="Entrega (AAAA-MM-DD)" value={f.delivery_on} onChangeText={(v) => set('delivery_on', v)} error={fe('delivery_on')} testID="cycle-delivery" />
        <Input label="Notas" value={f.notes} onChangeText={(v) => set('notes', v)} multiline maxLength={2000} />
        <Button
          label="Crear ciclo"
          fullWidth
          disabled={Object.keys(errors).length > 0}
          loading={save.isPending}
          onPress={() => save.mutate({ ...f, opens_at: f.opens_at.trim(), closes_at: f.closes_at.trim(), delivery_on: f.delivery_on.trim() })}
          testID="cycle-save"
        />
      </View>
    </BottomSheet>
  );
}
