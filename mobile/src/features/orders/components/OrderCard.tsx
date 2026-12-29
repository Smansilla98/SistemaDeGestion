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

/** Tarjeta de pedido. En curso va en ámbar; `inner` es el bloque gris de "Pedidos recientes". */
export function OrderCard({ order, onPress, footer, variant }: { order: Order; onPress: () => void; footer?: React.ReactNode; variant?: 'inner' }) {
  const t = useTheme();
  const where = orderPlace(order);
  const closed = orderIsClosed(order.status);
  const items = order.items.reduce((n, i) => n + i.quantity, 0);
  const chip = closed ? ORDER_STATUS_LABEL[order.status] : orderAgeLabel(order);
  const tone: BadgeTone = order.status === 'CANCELADO' ? 'danger' : closed ? 'neutral' : 'attention';
  const detail = [order.waiter ? `Mozo: ${order.waiter}` : null, formatTime(order.createdAt), items ? `${items} ítem${items === 1 ? '' : 's'}` : null].filter(Boolean).join(' · ');
  return (
    <Card variant={variant ?? (closed ? 'inner' : 'attention')} testID={`order-${order.id}`} onPress={onPress} accessibilityLabel={`Pedido ${order.number}, ${where}, ${chip}`} style={{ gap: 6 }}>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: t.spacing.sm }}>
        <Text variant="label" tone="primary" style={{ flexShrink: 1, fontWeight: '800', fontVariant: ['tabular-nums'] }} numberOfLines={1}>
          {order.number}
        </Text>
        <Badge label={chip} tone={tone} />
      </View>
      <Text variant="body" style={{ fontWeight: '700' }} numberOfLines={1}>
        {where}
      </Text>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: t.spacing.sm, marginTop: 4, paddingTop: 10, borderTopWidth: 1, borderTopColor: t.colors.border }}>
        <Text variant="caption" tone="muted" style={{ flex: 1 }} numberOfLines={2}>
          {detail}
        </Text>
        <PriceDisplay cents={order.total} variant="subtitle" />
      </View>
      {footer ? <View style={{ marginTop: 6 }}>{footer}</View> : null}
    </Card>
  );
}
