import { View } from 'react-native';

import { formatCents } from '@/core/format/money';
import { Text, useTheme } from '@/ui';

export type BarRow = { label: string; value: number; display?: string; money?: boolean };

/** Barras horizontales simples y accesibles (sin librería de gráficos). */
export function BarList({ rows, empty = 'Sin datos.' }: { rows: BarRow[]; empty?: string }) {
  const t = useTheme();
  if (rows.length === 0) return <Text tone="muted">{empty}</Text>;
  const max = Math.max(...rows.map((r) => r.value), 1);
  return (
    <View style={{ gap: t.spacing.sm }}>
      {rows.map((r, i) => {
        const shown = r.display ?? (r.money ? formatCents(r.value) : String(r.value));
        return (
          <View key={`${r.label}-${i}`} accessible accessibilityLabel={`${r.label}: ${shown}`} style={{ gap: 2 }}>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
              <Text variant="caption" style={{ flex: 1 }} numberOfLines={1}>
                {r.label}
              </Text>
              <Text variant="caption" style={{ fontVariant: ['tabular-nums'] }}>
                {shown}
              </Text>
            </View>
            <View style={{ height: 8, borderRadius: 4, backgroundColor: t.colors.border }}>
              <View style={{ height: 8, borderRadius: 4, width: `${Math.max(2, (r.value / max) * 100)}%`, backgroundColor: t.colors.primary }} />
            </View>
          </View>
        );
      })}
    </View>
  );
}
