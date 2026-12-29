import { Ionicons } from '@expo/vector-icons';
import type { ComponentProps } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, View, type ViewStyle } from 'react-native';

import { useTheme } from '../theme/ThemeProvider';
import { MIN_TOUCH } from '../theme/tokens';
import { useOnBackdrop } from './Backdrop';
import { Text } from './Text';

/** primary: acción principal (teal). positive: alta nueva sobre el degradé (verde). strong: acción de cierre (teal profundo). secondary: borde. */
export type ButtonVariant = 'primary' | 'positive' | 'strong' | 'secondary' | 'danger' | 'ghost';

export type ButtonProps = {
  label: string;
  onPress: () => void;
  variant?: ButtonVariant;
  loading?: boolean;
  disabled?: boolean;
  icon?: ComponentProps<typeof Ionicons>['name'];
  fullWidth?: boolean;
  /** md: 48 de alto (por defecto). lg: 56, para acciones de caja. */
  size?: 'md' | 'lg';
  accessibilityHint?: string;
  testID?: string;
  style?: ViewStyle;
};

export function Button({
  label,
  onPress,
  variant = 'primary',
  loading = false,
  disabled = false,
  icon,
  fullWidth = false,
  size = 'md',
  accessibilityHint,
  testID,
  style,
}: ButtonProps) {
  const t = useTheme();
  const onBackdrop = useOnBackdrop();
  const inactive = disabled || loading;
  const palette = {
    primary: { bg: t.colors.primary, fg: t.colors.onPrimary, border: t.colors.primary },
    positive: { bg: '#047857', fg: '#ffffff', border: '#047857' },
    strong: { bg: t.colors.primaryStrong, fg: t.colors.onPrimaryStrong, border: t.colors.primaryStrong },
    secondary: { bg: t.colors.surface, fg: t.colors.text, border: onBackdrop ? t.colors.surface : t.colors.border },
    danger: { bg: t.colors.danger, fg: t.scheme === 'dark' ? '#1a0505' : '#ffffff', border: t.colors.danger },
    ghost: { bg: 'transparent', fg: onBackdrop ? '#ffffff' : t.colors.link, border: 'transparent' },
  }[variant];

  const solidOff = inactive && variant === 'primary' && t.scheme === 'light';

  return (
    <Pressable
      testID={testID}
      accessibilityRole="button"
      accessibilityLabel={label}
      accessibilityHint={accessibilityHint}
      accessibilityState={{ disabled: inactive, busy: loading }}
      disabled={inactive}
      onPress={onPress}
      style={({ pressed }) => [
        styles.base,
        {
          // Deshabilitado opaco: varios botones flotan sobre listas y un color translúcido no se lee.
          backgroundColor: solidOff ? '#7fa9a5' : palette.bg,
          borderColor: solidOff ? '#7fa9a5' : palette.border,
          borderRadius: variant === 'positive' ? t.radius.pill : size === 'lg' ? t.radius.lg : t.radius.md,
          paddingHorizontal: t.spacing.lg,
          minHeight: size === 'lg' ? 56 : MIN_TOUCH,
          opacity: solidOff ? 1 : inactive ? 0.55 : pressed ? 0.85 : 1,
          alignSelf: fullWidth ? 'stretch' : 'auto',
        },
        style,
      ]}
    >
      <View style={styles.content}>
        {loading ? (
          <ActivityIndicator color={palette.fg} accessibilityElementsHidden />
        ) : icon ? (
          <Ionicons name={icon} size={20} color={palette.fg} />
        ) : null}
        <Text variant="label" style={{ color: palette.fg, fontSize: 14, fontWeight: variant === 'secondary' || variant === 'ghost' ? '600' : '700' }}>
          {label}
        </Text>
      </View>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  base: { minHeight: MIN_TOUCH, borderWidth: 1, justifyContent: 'center' },
  content: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8 },
});
