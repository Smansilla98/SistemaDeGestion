import type { ReactNode } from 'react';
import { Pressable, View, type ViewStyle } from 'react-native';

import { useTheme } from '../theme/ThemeProvider';

/**
 * default: superficie con borde (sin sombra). hero: teal profundo para el resumen del día.
 * dashed: estado vacío dentro de una sección. alert: aviso naranja (poco stock).
 */
export type CardVariant = 'default' | 'hero' | 'dashed' | 'alert';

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
    default: { backgroundColor: t.colors.surface, borderColor: t.colors.border },
    hero: { backgroundColor: t.colors.primaryStrong, borderColor: t.colors.primaryStrong, borderRadius: t.radius.xl, padding: 20 },
    dashed: { backgroundColor: t.colors.surface, borderColor: t.colors.borderStrong, borderStyle: 'dashed', padding: 20, alignItems: 'center' },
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
        {children}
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
      {children}
    </Pressable>
  );
}
