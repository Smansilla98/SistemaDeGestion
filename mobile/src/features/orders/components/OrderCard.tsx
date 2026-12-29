import { View } from 'react-native';

import { formatElapsed, formatTime, minutesSince } from '@/core/format/dates';
import { Badge, type BadgeTone, Card, PriceDisplay, Text, useTheme } from '@/ui';

import { ORDER_STATUS_LABEL, type Order, orderIsClosed } from '../api';

/** "Abierto hace 2 h 10 min" / "Abierto recién" / "Abierto hace 3 d" (un pedido olvidado no muestra "456 h"). */
export function orderAgeLabel(order: Order, now: number = Date.now()): string {
  const label = ORDER_STATUS_LABEL[order.status];
  const minutes = minutesSince(order.createdAt, now);
  if (minutes === null) return label;
  if (minutes < 1) return `${label} recién`;
  if (minutes >= 24 * 60) return `${label} hace ${Math.floor(minutes / (24 * 60))} d`;
  return `${label} hace ${formatElapsed(minutes)}`;
}

/** Dónde está el pedido: mesa, cliente o mostrador. */
export function orderPlace(order: Order): string {
  if (order.tableNumber) return `Mesa ${order.tableNumber}`;
  return order.customerName ?? (order.tableId ? 'Mesa' : 'Sin mesa');
}

export function OrderCard({ order, onPress, footer }: { order: Order; onPress: () => void; footer?: React.ReactNode }) {
  const t = useTheme();
  const where = orderPlace(order);
  const closed = orderIsClosed(order.status);
  const items = order.items.reduce((n, i) => n + i.quantity, 0);
  const chip = closed ? ORDER_STATUS_LABEL[order.status] : orderAgeLabel(order);
  const tone: BadgeTone = order.status === 'CANCELADO' ? 'danger' : closed ? 'neutral' : 'attention';
  const detail = [
    order.waiter ? `Mozo: ${order.waiter}` : null,
    `desde las ${formatTime(order.createdAt)}`,
    items ? `${items} ítem${items === 1 ? '' : 's'}` : null,
  ]
    .filter(Boolean)
    .join(' · ');
  return (
    <Card testID={`order-${order.id}`} onPress={onPress} accessibilityLabel={`Pedido ${order.number}, ${where}, ${chip}`} style={{ gap: t.spacing.md }}>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: t.spacing.sm }}>
        <Text variant="label" tone="muted" style={{ fontVariant: ['tabular-nums'] }} numberOfLines={1}>
          {order.number}
        </Text>
        <Badge label={chip} tone={tone} />
      </View>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-end', gap: t.spacing.sm }}>
        <View style={{ flex: 1, gap: 2 }}>
          <Text variant="subtitle" numberOfLines={1}>
            {where}
          </Text>
          <Text variant="label" tone="muted" style={{ fontWeight: '400' }} numberOfLines={2}>
            {detail}
          </Text>
        </View>
        <PriceDisplay cents={order.total} variant="title" />
      </View>
      {footer}
    </Card>
  );
}
