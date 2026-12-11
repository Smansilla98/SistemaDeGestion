import { View } from 'react-native';

import { formatTime } from '@/core/format/dates';
import { Card, PriceDisplay, StatusIndicator, Text, useTheme } from '@/ui';

import { ORDER_STATUS_LABEL, type Order } from '../api';
import { ORDER_TONE } from '../status';

export function OrderCard({ order, onPress, footer }: { order: Order; onPress: () => void; footer?: React.ReactNode }) {
  const t = useTheme();
  const where = order.tableNumber ? `Mesa ${order.tableNumber}` : (order.customerName ?? 'Sin mesa');
  const items = order.items.reduce((n, i) => n + i.quantity, 0);
  return (
    <Card testID={`order-${order.id}`} onPress={onPress} accessibilityLabel={`Pedido ${order.number}, ${where}, ${ORDER_STATUS_LABEL[order.status]}`}>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
        <View style={{ flex: 1, gap: 2 }}>
          <Text variant="subtitle" numberOfLines={1}>
            {where}
          </Text>
          <Text variant="caption" tone="muted">
            {order.number} · {formatTime(order.createdAt)}
            {order.waiter ? ` · ${order.waiter}` : ''}
            {items ? ` · ${items} ítem${items === 1 ? '' : 's'}` : ''}
          </Text>
        </View>
        <View style={{ alignItems: 'flex-end', gap: 2 }}>
          <PriceDisplay cents={order.total} variant="subtitle" />
          <StatusIndicator label={ORDER_STATUS_LABEL[order.status]} tone={ORDER_TONE[order.status]} />
        </View>
      </View>
      {footer}
    </Card>
  );
}
