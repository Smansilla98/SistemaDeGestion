import { Pressable, View } from 'react-native';

import { Text, useTheme } from '@/ui';

import { TABLE_STATUS_LABEL, type Table } from '../api';
import { billLook, tableLook } from './TableCard';
import { pideCuenta } from '../status';

const BOX = 64;

/**
 * Plano del salón (posiciones de `tables/layout`), escalado al ancho disponible.
 * Con `onMove` las mesas se arrastran (editor de plano).
 */
export function TablePlan({
  tables,
  canvas,
  width,
  onPressTable,
  selectedId,
}: {
  tables: Table[];
  canvas: { width: number; height: number };
  width: number;
  onPressTable: (table: Table) => void;
  selectedId?: number | null;
}) {
  const t = useTheme();
  const scale = Math.min(1.6, width / Math.max(canvas.width, 1));
  return (
    <View
      accessibilityLabel="Plano del salón"
      style={{
        width: canvas.width * scale,
        height: canvas.height * scale,
        backgroundColor: t.colors.surfaceAlt,
        borderRadius: t.radius.lg,
        borderWidth: 1,
        borderColor: t.colors.border,
        alignSelf: 'center',
      }}
    >
      {tables.map((table) => {
        const look = pideCuenta(table) ? billLook(t) : tableLook(t, table.status);
        return (
        <Pressable
          key={table.id}
          testID={`plan-table-${table.id}`}
          accessibilityRole="button"
          accessibilityLabel={`Mesa ${table.number}, ${TABLE_STATUS_LABEL[table.status]}`}
          onPress={() => onPressTable(table)}
          style={{
            position: 'absolute',
            left: table.x * scale,
            top: table.y * scale,
            width: BOX * scale,
            height: BOX * scale,
            minWidth: 44,
            minHeight: 44,
            borderRadius: t.radius.md,
            borderWidth: selectedId === table.id ? 3 : 2,
            borderColor: selectedId === table.id ? t.colors.primaryStrong : look.border,
            backgroundColor: look.bg,
            alignItems: 'center',
            justifyContent: 'center',
            padding: 2,
          }}
        >
          <Text variant="label" numberOfLines={2} align="center" style={{ color: look.fg, fontWeight: '800', fontVariant: ['tabular-nums'] }}>
            {table.number}
          </Text>
        </Pressable>
        );
      })}
    </View>
  );
}
