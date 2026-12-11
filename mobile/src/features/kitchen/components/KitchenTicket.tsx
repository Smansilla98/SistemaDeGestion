import { Pressable, View } from 'react-native';

import { formatElapsed } from '@/core/format/dates';
import { Badge, Button, Card, Text, useTheme } from '@/ui';

import type { KitchenItem, KitchenItemStatus, KitchenOrder } from '../api';

const ITEM_LABEL: Record<string, string> = { EN_PREPARACION: 'Preparando', LISTO: 'Listo', ENTREGADO: 'Entregado', PENDIENTE: 'Pendiente' };

/** Comanda: lugar, espera, ítems tocables (avanzan de estado) y acción principal según la columna. */
export function KitchenTicket({
  order,
  minutes,
  canDeliver,
  busy,
  onItem,
  onTake,
  onAllReady,
  onDeliver,
}: {
  order: KitchenOrder;
  minutes: number | null;
  canDeliver: boolean;
  busy: boolean;
  onItem: (item: KitchenItem, next: KitchenItemStatus) => void;
  onTake: () => void;
  onAllReady: () => void;
  onDeliver: () => void;
}) {
  const t = useTheme();
  const late = minutes != null && minutes >= 25 ? 'danger' : minutes != null && minutes >= 15 ? 'warning' : 'neutral';
  return (
    <Card testID={`ticket-${order.id}`} style={{ borderTopWidth: 4, borderTopColor: late === 'danger' ? t.colors.danger : late === 'warning' ? t.colors.warning : t.colors.primary }}>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', gap: t.spacing.sm }}>
        <View style={{ flex: 1 }}>
          <Text variant="title" numberOfLines={1}>
            {order.place}
          </Text>
          <Text variant="caption" tone="muted">
            {order.number}
            {order.sector ? ` · ${order.sector}` : ''}
            {order.waiter ? ` · ${order.waiter}` : ''}
          </Text>
        </View>
        <Badge label={formatElapsed(minutes)} tone={late === 'neutral' ? 'info' : late} />
      </View>
      {order.observations ? (
        <Text style={{ fontWeight: '700' }} tone="danger">
          ⚠ {order.observations}
        </Text>
      ) : null}
      {order.items.map((i) => {
        const next: KitchenItemStatus | null = i.status === 'LISTO' ? null : i.status === 'ENTREGADO' ? null : 'LISTO';
        return (
          <Pressable
            key={i.id}
            testID={`ticket-item-${i.id}`}
            accessibilityRole="button"
            accessibilityState={{ disabled: !next }}
            accessibilityLabel={`${i.quantity} ${i.name}, ${ITEM_LABEL[i.status] ?? i.status}${next ? '. Tocá para marcar listo' : ''}`}
            disabled={!next || busy}
            onPress={() => next && onItem(i, next)}
            style={{
              flexDirection: 'row',
              gap: t.spacing.sm,
              alignItems: 'center',
              paddingVertical: t.spacing.xs,
              minHeight: 44,
              opacity: i.status === 'LISTO' || i.status === 'ENTREGADO' ? 0.55 : 1,
            }}
          >
            <Text variant="subtitle" style={{ minWidth: 34 }}>
              {i.quantity}×
            </Text>
            <View style={{ flex: 1 }}>
              <Text style={{ fontWeight: '600', textDecorationLine: i.status === 'LISTO' || i.status === 'ENTREGADO' ? 'line-through' : 'none' }}>{i.name}</Text>
              {i.modifiers.length ? <Text variant="caption">{i.modifiers.join(', ')}</Text> : null}
              {i.observations ? (
                <Text variant="caption" tone="danger">
                  {i.observations}
                </Text>
              ) : null}
            </View>
            <Badge label={ITEM_LABEL[i.status] ?? i.status} tone={i.status === 'LISTO' ? 'success' : 'warning'} />
          </Pressable>
        );
      })}
      {order.status === 'ENVIADO' ? <Button testID={`ticket-take-${order.id}`} label="Tomar comanda" icon="hand-left-outline" onPress={onTake} disabled={busy} fullWidth /> : null}
      {order.status === 'EN_PREPARACION' ? <Button testID={`ticket-ready-${order.id}`} label="Todo listo" icon="checkmark-done" onPress={onAllReady} disabled={busy} fullWidth /> : null}
      {order.status === 'LISTO' && canDeliver ? (
        <Button testID={`ticket-deliver-${order.id}`} label="Entregado" icon="restaurant-outline" variant="secondary" onPress={onDeliver} disabled={busy} fullWidth />
      ) : null}
    </Card>
  );
}
