import { Text as RNText, type TextProps as RNTextProps, StyleSheet, type TextStyle } from 'react-native';

import { useTheme } from '../theme/ThemeProvider';
import { fontFamilyFor, type fontSize as FontSizes, LOGO_FONT_FAMILY, type Theme } from '../theme/tokens';

/**
 * - display: cifra destacada (40/800), p. ej. "Vendido".
 * - h1: título de pantalla (28/800).
 * - title: título de tarjeta o diálogo (22/700).
 * - section: encabezado de sección (17/700).
 * - subtitle: dato principal de una fila o tarjeta (18/700).
 * - body (16), label (14/600), caption (13, secundario), logo (Lobster Two).
 */
export type TextVariant = 'display' | 'h1' | 'title' | 'section' | 'subtitle' | 'body' | 'label' | 'caption' | 'logo';
type Tone = 'default' | 'muted' | 'primary' | 'danger' | 'success' | 'onPrimary' | 'alert' | 'attention';

const VARIANTS: Record<
  TextVariant,
  { size: keyof typeof FontSizes | number; weight: TextStyle['fontWeight']; letterSpacing?: number; header?: boolean }
> = {
  display: { size: 'display', weight: '800', letterSpacing: -0.8 },
  h1: { size: 'xxl', weight: '800', letterSpacing: -0.5, header: true },
  title: { size: 'xl', weight: '700', header: true },
  section: { size: 'section', weight: '700', header: true },
  subtitle: { size: 'lg', weight: '700' },
  body: { size: 'md', weight: '400' },
  label: { size: 'sm', weight: '600' },
  caption: { size: 13, weight: '400' },
  logo: { size: 26, weight: '700' },
};

export type TextProps = RNTextProps & { variant?: TextVariant; tone?: Tone; align?: TextStyle['textAlign'] };

/** Familia/peso para componentes que no usan `Text` (inputs). */
export function fontStyle(t: Theme, weight: TextStyle['fontWeight'] = '400'): TextStyle {
  return t.customFonts ? { fontFamily: fontFamilyFor(weight) } : { fontWeight: weight };
}

/**
 * Texto con tokens. No fija allowFontScaling=false: respeta el tamaño de fuente del sistema.
 * Con Figtree cargada, el peso se resuelve eligiendo la familia (en Android `fontWeight` sobre una
 * fuente propia no cambia de archivo), por eso se quita `fontWeight` del estilo final.
 */
export function Text({ variant = 'body', tone = 'default', align, style, ...rest }: TextProps) {
  const t = useTheme();
  const v = VARIANTS[variant];
  const color = {
    default: t.colors.text,
    muted: t.colors.textMuted,
    primary: t.colors.link,
    danger: t.colors.danger,
    success: t.colors.success,
    onPrimary: t.colors.onPrimary,
    alert: t.colors.alertText,
    attention: t.colors.attentionText,
  }[tone];
  const base: TextStyle = {
    color,
    fontSize: typeof v.size === 'number' ? v.size : t.fontSize[v.size],
    fontWeight: v.weight,
    letterSpacing: v.letterSpacing,
    textAlign: align,
  };
  const flat = StyleSheet.flatten([base, style]);
  let final: TextStyle = flat;
  if (variant === 'logo') {
    final = t.customFonts ? { ...flat, fontFamily: LOGO_FONT_FAMILY, fontWeight: undefined } : { ...flat, fontStyle: 'italic' };
  } else if (t.customFonts && !flat.fontFamily) {
    final = { ...flat, fontFamily: fontFamilyFor(flat.fontWeight), fontWeight: undefined };
  }
  return <RNText accessibilityRole={v.header ? 'header' : undefined} style={final} {...rest} />;
}
