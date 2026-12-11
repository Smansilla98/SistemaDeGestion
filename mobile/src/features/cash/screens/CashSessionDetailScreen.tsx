import { useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { RefreshControl, ScrollView, View } from 'react-native';

import { formatDateTime, formatTime } from '@/core/format/dates';
import { usePermission } from '@/features/access/useCapabilities';
import { qk } from '@/services/query/keys';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Card, ConfirmDialog, ListRow, PriceDisplay, QueryView, Text, useTheme } from '@/ui';

import { cashApi, paymentLabel } from '../api';
import { useCashSessionDetail } from '../hooks';

export function CashSessionDetailScreen() {
  const t = useTheme();
  const id = Number(useLocalSearchParams<{ id: string }>().id);
  const detail = useCashSessionDetail(id);
  const canWrite = usePermission('cash.write');
  const [toDelete, setToDelete] = useState<number | null>(null);
  const del = useApiMutation((movementId: number) => cashApi.deleteMovement(movementId), { invalidate: [qk.cash], success: 'Movimiento eliminado' });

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
              <Text variant="title">{d.session.register}</Text>
              <Text variant="caption" tone="muted">
                {formatDateTime(d.session.openedAt)} → {d.session.closedAt ? formatDateTime(d.session.closedAt) : 'abierta'} · {d.session.user ?? ''}
              </Text>
              <Line label="Fondo inicial" cents={d.session.initialAmount} />
              <Line label="Ventas" cents={d.sales_total} />
              {d.ingresos ? <Line label="Ingresos" cents={d.ingresos} /> : null}
              {d.egresos ? <Line label="Egresos" cents={-d.egresos} /> : null}
              <Line label="Efectivo esperado" cents={d.expected_by_method?.EFECTIVO ?? d.expected_amount} />
              {d.session.finalAmount != null ? <Line label="Efectivo contado" cents={d.session.finalAmount} /> : null}
              {d.session.difference != null ? <Line label="Diferencia" cents={d.session.difference} /> : null}
              {d.session.notes ? <Text variant="caption">Notas: {d.session.notes}</Text> : null}
            </Card>
            {d.counts.length ? (
              <Card>
                <Text variant="subtitle">Arqueo</Text>
                {d.counts.map((c) => (
                  <ListRow key={c.payment_method} title={paymentLabel(c.payment_method)} subtitle={c.reason ? `Motivo: ${c.reason}` : null} right={<PriceDisplay cents={c.difference} />} />
                ))}
              </Card>
            ) : null}
            {d.payment_breakdown && Object.keys(d.payment_breakdown).length ? (
              <Card>
                <Text variant="subtitle">Por medio de pago</Text>
                {Object.entries(d.payment_breakdown).map(([m, v]) => (
                  <Line key={m} label={paymentLabel(m)} cents={v} />
                ))}
              </Card>
            ) : null}
            <Card>
              <Text variant="subtitle">Movimientos</Text>
              {d.movements.length === 0 ? <Text tone="muted">Sin ingresos ni egresos.</Text> : null}
              {d.movements.map((m) => (
                <ListRow
                  key={m.id}
                  title={`${m.type === 'INGRESO' ? 'Ingreso' : 'Egreso'} · ${m.description ?? ''}`}
                  subtitle={`${formatTime(m.created_at)} · ${paymentLabel(m.payment_method ?? 'EFECTIVO')}${canWrite && m.can_delete ? ' · tocá para borrar' : ''}`}
                  right={<PriceDisplay cents={m.type === 'EGRESO' ? -m.amount : m.amount} />}
                  onPress={canWrite && m.can_delete && d.session.status === 'ABIERTA' ? () => setToDelete(m.id) : undefined}
                />
              ))}
            </Card>
            <Card>
              <Text variant="subtitle">Cobros</Text>
              {d.payments.length === 0 ? <Text tone="muted">Sin cobros.</Text> : null}
              {d.payments.map((p) => (
                <ListRow key={p.id} title={`${p.order_number ?? ''}${p.table ? ` · Mesa ${p.table}` : ''}`} subtitle={`${formatTime(p.created_at)} · ${paymentLabel(p.payment_method)}`} right={<PriceDisplay cents={p.amount} />} />
              ))}
            </Card>
            <View />
            <ConfirmDialog
              visible={toDelete != null}
              title="Borrar movimiento"
              message="El movimiento deja de contar en la caja."
              confirmLabel="Borrar"
              destructive
              loading={del.isPending}
              onCancel={() => setToDelete(null)}
              onConfirm={() => toDelete && del.mutate(toDelete, { onSettled: () => setToDelete(null) })}
            />
          </>
        )}
      </QueryView>
    </ScrollView>
  );
}

function Line({ label, cents }: { label: string; cents: number }) {
  return (
    <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
      <Text tone="muted">{label}</Text>
      <PriceDisplay cents={cents} />
    </View>
  );
}
