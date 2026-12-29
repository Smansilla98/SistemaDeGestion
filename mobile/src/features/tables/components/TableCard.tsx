import { Pressable } from 'react-native';

import { formatElapsed, minutesSince } from '@/core/format/dates';
import { formatCents } from '@/core/format/money';
import { type Theme, Text, useTheme } from '@/ui';

import { TABLE_STATUS_LABEL, type Table, type TableStatus } from '../api';

/** Colores de cada estado de mesa (celda y leyenda). El estado siempre va también como texto. */
export function tableLook(t: Theme, status: TableStatus): { bg: string; fg: string; border: string } {
  switch (status) {
    case 'OCUPADA':
      return { bg: t.colors.link, fg: t.scheme === 'dark' ? '#06281f' : t.colors.onPrimary, border: t.colors.link };
    case 'RESERVADA':
      return { bg: t.colors.attentionBg, fg: t.colors.attentionText, border: t.colors.attention };
    case 'CERRADA':
      return { bg: t.colors.surfaceAlt, fg: t.colors.textMuted, border: t.colors.border };
    default:
      return { bg: t.scheme === 'dark' ? t.colors.successBg : '#ecfdf5', fg: t.scheme === 'dark' ? t.colors.success : '#065f46', border: t.scheme === 'dark' ? t.colors.success : '#a7f3d0' };
  }
}

/** Colores de una mesa que pidió la cuenta (ámbar del diseño). */
export function billLook(t: Theme): { bg: string; fg: string; border: string } {
  return { bg: t.colors.attention, fg: t.colors.onAttention, border: t.colors.attention };
}

/** Lo que muestra la celda bajo el número: monto si pidió la cuenta, tiempo si está ocupada, si no el estado. */
export function tableDetail(table: Table, now: number = Date.now()): string {
  if (table.status === 'OCUPADA' && table.billRequestedAt) {
    return table.openTotal != null && table.openTotal > 0 ? formatCents(table.openTotal) : 'Pide la cuenta';
  }
  if (table.status === 'OCUPADA' && table.occupiedSince) {
    return formatElapsed(minutesSince(table.occupiedSince, now));
  }
  return TABLE_STATUS_LABEL[table.status];
}

/** Celda cuadrada de la grilla del salón: número grande y detalle. */
export function TableCard({ table, onPress }: { table: Table; onPress: () => void }) {
  const t = useTheme();
  const pideCuenta = table.status === 'OCUPADA' && table.billRequestedAt !== null;
  const status = pideCuenta ? 'pide la cuenta' : TABLE_STATUS_LABEL[table.status];
  const look = pideCuenta ? billLook(t) : tableLook(t, table.status);
  const detail = tableDetail(table);
  return (
    <Pressable
      testID={`table-${table.id}`}
      accessibilityRole="button"
      accessibilityLabel={`Mesa ${table.number}, ${status}${detail !== status && detail !== TABLE_STATUS_LABEL[table.status] ? `, ${detail}` : ''}${table.waiter ? `, atiende ${table.waiter}` : ''}`}
      onPress={onPress}
      style={({ pressed }) => ({
        flex: 1,
        aspectRatio: 1,
        maxHeight: 110,
        borderRadius: t.radius.lg,
        borderWidth: 1,
        borderColor: look.border,
        backgroundColor: look.bg,
        alignItems: 'center',
        justifyContent: 'center',
        paddingHorizontal: t.spacing.xs,
        opacity: pressed ? 0.8 : 1,
      })}
    >
      {/* Un nombre ("Barra 1") va más chico y en dos líneas; un número, grande. */}
      <Text numberOfLines={table.number.length > 3 ? 2 : 1} align="center" adjustsFontSizeToFit minimumFontScale={0.7} style={{ color: look.fg, fontSize: table.number.length > 3 ? 13 : 18, fontWeight: '800', fontVariant: ['tabular-nums'] }}>
        {table.number}
      </Text>
      <Text numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.8} style={{ color: look.fg, fontSize: 11, fontWeight: '600', marginTop: 2, fontVariant: ['tabular-nums'] }}>
        {detail}
      </Text>
    </Pressable>
  );
}
