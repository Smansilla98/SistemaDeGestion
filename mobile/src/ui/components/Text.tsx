import { Text as RNText, type TextProps as RNTextProps, StyleSheet, type TextStyle } from 'react-native';

import { useTheme } from '../theme/ThemeProvider';
import { fontFor, type fontSize as FontSizes } from '../theme/tokens';

export type TextVariant = 'title' | 'subtitle' | 'body' | 'label' | 'caption';
type Tone = 'default' | 'muted' | 'primary' | 'danger' | 'success' | 'onPrimary';

const VARIANTS: Record<TextVariant, { size: keyof typeof FontSizes; weight: TextStyle['fontWeight'] }> = {
  title: { size: 'xl', weight: '700' },
  subtitle: { size: 'lg', weight: '600' },
  body: { size: 'md', weight: '400' },
  label: { size: 'sm', weight: '600' },
  caption: { size: 'xs', weight: '400' },
};

export type TextProps = RNTextProps & { variant?: TextVariant; tone?: Tone; align?: TextStyle['textAlign'] };

/** Texto con tokens. No fija allowFontScaling=false: respeta el tamaño de fuente del sistema. */
export function Text({ variant = 'body', tone = 'default', align, style, ...rest }: TextProps) {
  const t = useTheme();
  const v = VARIANTS[variant];
  const color = {
    default: t.colors.text,
    muted: t.colors.textMuted,
    primary: t.colors.primary,
    danger: t.colors.danger,
    success: t.colors.success,
    onPrimary: t.colors.onPrimary,
  }[tone];
  // El peso puede venir pisado por `style` (p. ej. fontWeight: '600'): se traduce a la familia de Lato.
  const flat = StyleSheet.flatten(style) ?? {};
  const font = flat.fontFamily ? null : fontFor(flat.fontWeight ?? v.weight);
  return (
    <RNText
      accessibilityRole={variant === 'title' ? 'header' : undefined}
      style={[{ color, fontSize: t.fontSize[v.size], fontWeight: v.weight, textAlign: align }, style, font]}
      {...rest}
    />
  );
}
