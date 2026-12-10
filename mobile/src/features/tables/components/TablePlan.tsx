import { Pressable, View } from 'react-native';

import { Text, useTheme } from '@/ui';

import { TABLE_STATUS_LABEL, type Table } from '../api';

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
  const color = (s: Table['status']) => ({ LIBRE: t.colors.success, OCUPADA: t.colors.danger, RESERVADA: t.colors.warning, CERRADA: t.colors.textMuted })[s];
  const bg = (s: Table['status']) => ({ LIBRE: t.colors.successBg, OCUPADA: t.colors.dangerBg, RESERVADA: t.colors.warningBg, CERRADA: t.colors.surfaceAlt })[s];
  return (
    <View
      accessibilityLabel="Plano del salón"
      style={{
        width: canvas.width * scale,
        height: canvas.height * scale,
        backgroundColor: t.colors.surface,
        borderRadius: t.radius.md,
        borderWidth: 1,
        borderColor: t.colors.border,
        alignSelf: 'center',
      }}
    >
      {tables.map((table) => (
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
            borderColor: selectedId === table.id ? t.colors.primary : color(table.status),
            backgroundColor: bg(table.status),
            alignItems: 'center',
            justifyContent: 'center',
            padding: 2,
          }}
        >
          <Text variant="label" numberOfLines={2} align="center" style={{ color: t.colors.text }}>
            {table.number}
          </Text>
        </Pressable>
      ))}
    </View>
  );
}
