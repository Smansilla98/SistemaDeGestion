import type { ReactNode } from 'react';
import { Pressable, View, type ViewStyle } from 'react-native';

import { useTheme } from '../theme/ThemeProvider';
import { CARD_SHADOW } from '../theme/tokens';
import { Surface } from './Backdrop';

/**
 * default: tarjeta blanca redondeada con sombra. inner: bloque gris claro dentro de una tarjeta.
 * attention: pedido en curso (ámbar). dashed: estado vacío. alert: aviso naranja.
 */
export type CardVariant = 'default' | 'inner' | 'attention' | 'dashed' | 'alert';

export type CardProps = {
  children: ReactNode;
  variant?: CardVariant;
  onPress?: () => void;
  accessibilityLabel?: string;
  accessibilityHint?: string;
  style?: ViewStyle;
  testID?: string;
};

export function Card({ children, variant = 'default', onPress, accessibilityLabel, accessibilityHint, style, testID }: CardProps) {
  const t = useTheme();
  const look: Record<CardVariant, ViewStyle> = {
    default: { backgroundColor: t.colors.surface, borderColor: t.colors.surface, borderRadius: t.radius.xl, boxShadow: CARD_SHADOW },
    inner: { backgroundColor: t.colors.surfaceAlt, borderColor: t.colors.divider, padding: 14 },
    attention: { backgroundColor: t.scheme === 'dark' ? t.colors.attentionBg : '#fffbf0', borderColor: t.scheme === 'dark' ? t.colors.attention : '#fde68a', padding: 14 },
    dashed: { backgroundColor: t.colors.surfaceAlt, borderColor: t.colors.borderStrong, borderStyle: 'dashed', padding: 20, alignItems: 'center' },
    alert: { backgroundColor: t.colors.alertBg, borderColor: t.colors.alertBorder },
  };
  const base: ViewStyle = {
    borderWidth: 1,
    borderRadius: t.radius.lg,
    padding: t.spacing.lg,
    gap: t.spacing.sm,
    ...look[variant],
  };
  if (!onPress) {
    return (
      <View
        testID={testID}
        accessible={accessibilityLabel ? true : undefined}
        accessibilityLabel={accessibilityLabel}
        style={[base, style]}
      >
        <Surface>{children}</Surface>
      </View>
    );
  }
  return (
    <Pressable
      testID={testID}
      accessibilityRole="button"
      accessibilityLabel={accessibilityLabel}
      accessibilityHint={accessibilityHint}
      onPress={onPress}
      style={({ pressed }) => [base, { opacity: pressed ? 0.85 : 1 }, style]}
    >
      <Surface>{children}</Surface>
    </Pressable>
  );
}
