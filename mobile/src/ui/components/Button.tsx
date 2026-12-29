import { Ionicons } from '@expo/vector-icons';
import type { ComponentProps } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, View, type ViewStyle } from 'react-native';

import { useTheme } from '../theme/ThemeProvider';
import { MIN_TOUCH } from '../theme/tokens';
import { Text } from './Text';

/** primary: acción principal (teal). strong: acción de cierre (teal profundo). secondary: borde. */
export type ButtonVariant = 'primary' | 'strong' | 'secondary' | 'danger' | 'ghost';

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
  const inactive = disabled || loading;
  const palette = {
    primary: { bg: t.colors.primary, fg: t.colors.onPrimary, border: t.colors.primary },
    strong: { bg: t.colors.primaryStrong, fg: t.colors.onPrimaryStrong, border: t.colors.primaryStrong },
    secondary: { bg: t.colors.surface, fg: t.colors.text, border: t.colors.borderStrong },
    danger: { bg: t.colors.danger, fg: t.scheme === 'dark' ? '#1a0505' : '#ffffff', border: t.colors.danger },
    ghost: { bg: 'transparent', fg: t.colors.link, border: 'transparent' },
  }[variant];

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
          backgroundColor: palette.bg,
          borderColor: palette.border,
          borderRadius: t.radius.md,
          paddingHorizontal: t.spacing.lg,
          minHeight: size === 'lg' ? 56 : MIN_TOUCH,
          opacity: inactive ? 0.55 : pressed ? 0.85 : 1,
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
        <Text variant="label" style={{ color: palette.fg, fontSize: 15, fontWeight: variant === 'secondary' || variant === 'ghost' ? '600' : '700' }}>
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
