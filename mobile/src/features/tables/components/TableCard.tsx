import { View } from 'react-native';

import { Card, StatusIndicator, Text, useTheme } from '@/ui';

import { TABLE_STATUS_LABEL, type Table } from '../api';
import { TABLE_TONE } from '../status';

export function TableCard({ table, onPress }: { table: Table; onPress: () => void }) {
  const t = useTheme();
  const status = TABLE_STATUS_LABEL[table.status];
  const accent = { LIBRE: t.colors.success, OCUPADA: t.colors.danger, RESERVADA: t.colors.warning, CERRADA: t.colors.border }[table.status];
  return (
    <Card
      testID={`table-${table.id}`}
      onPress={onPress}
      accessibilityLabel={`Mesa ${table.number}, ${status}${table.waiter ? `, atiende ${table.waiter}` : ''}`}
      style={{ flex: 1, borderLeftWidth: 5, borderLeftColor: accent, minHeight: 104 }}
    >
      <Text variant="title" numberOfLines={1}>
        {table.number}
      </Text>
      <StatusIndicator label={status} tone={TABLE_TONE[table.status]} />
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.xs }}>
        <Text variant="caption" tone="muted" numberOfLines={1} style={{ flex: 1 }}>
          {table.waiter ?? table.sector ?? ''}
        </Text>
        {table.capacity ? (
          <Text variant="caption" tone="muted">
            {table.capacity} lug.
          </Text>
        ) : null}
      </View>
    </Card>
  );
}
