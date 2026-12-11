import { Ionicons } from '@expo/vector-icons';
import type { ComponentProps } from 'react';
import { View } from 'react-native';

import { useTheme } from '../theme/ThemeProvider';
import { Text } from './Text';

export type StatusTone = 'success' | 'warning' | 'danger' | 'info' | 'neutral';

const ICONS: Record<StatusTone, ComponentProps<typeof Ionicons>['name']> = {
  success: 'checkmark-circle',
  warning: 'alert-circle',
  danger: 'close-circle',
  info: 'information-circle',
  neutral: 'ellipse',
};

/** Estado con ícono + texto (nunca solo color, accesibilidad). */
export function StatusIndicator({ label, tone = 'neutral' }: { label: string; tone?: StatusTone }) {
  const t = useTheme();
  const color = {
    success: t.colors.success,
    warning: t.colors.warning,
    danger: t.colors.danger,
    info: t.colors.info,
    neutral: t.colors.textMuted,
  }[tone];
  return (
    <View
      accessible
      accessibilityLabel={label}
      style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.xs }}
    >
      <Ionicons name={ICONS[tone]} size={16} color={color} />
      <Text variant="label" style={{ color }}>
        {label}
      </Text>
    </View>
  );
}
