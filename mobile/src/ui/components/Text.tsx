import { Text as RNText, type TextProps as RNTextProps, StyleSheet, type TextStyle } from 'react-native';

import { useTheme } from '../theme/ThemeProvider';
import { fontFamilyFor, type fontSize as FontSizes, LOGO_FONT_FAMILY, type Theme } from '../theme/tokens';
import { useInk } from './Backdrop';

/**
 * - display: cifra destacada (36/800), p. ej. "Vendido hoy".
 * - h1: título de pantalla (21/700).
 * - title: cifra o título de tarjeta (20/800).
 * - section: encabezado de tarjeta (15/700).
 * - subtitle: dato principal de una fila o tarjeta (16/700).
 * - overline: rótulo en mayúsculas ("MESAS DISPONIBLES").
 * - body (15), label (13/600), caption (12, secundario), logo (Lobster Two).
 *
 * El color se adapta solo: claro sobre el degradé, oscuro dentro de una tarjeta.
 */
export type TextVariant = 'display' | 'h1' | 'title' | 'section' | 'subtitle' | 'body' | 'label' | 'caption' | 'overline' | 'logo';
type Tone = 'default' | 'muted' | 'primary' | 'danger' | 'success' | 'onPrimary' | 'alert' | 'attention';

const VARIANTS: Record<
  TextVariant,
  { size: keyof typeof FontSizes | number; weight: TextStyle['fontWeight']; letterSpacing?: number; header?: boolean; uppercase?: boolean }
> = {
  display: { size: 'display', weight: '800', letterSpacing: -0.8 },
  h1: { size: 'xxl', weight: '700', letterSpacing: -0.4, header: true },
  title: { size: 'xl', weight: '800', letterSpacing: -0.3, header: true },
  section: { size: 'section', weight: '700', header: true },
  subtitle: { size: 'lg', weight: '700' },
  body: { size: 'md', weight: '400' },
  label: { size: 'sm', weight: '600' },
  caption: { size: 12, weight: '400' },
  overline: { size: 'xs', weight: '700', letterSpacing: 0.6, uppercase: true },
  logo: { size: 26, weight: '700' },
};

export type TextProps = RNTextProps & { variant?: TextVariant; tone?: Tone; align?: TextStyle['textAlign'] };

/** Familia/peso para componentes que no usan `Text` (inputs). */
export function fontStyle(t: Theme, weight: TextStyle['fontWeight'] = '400'): TextStyle {
  return t.customFonts ? { fontFamily: fontFamilyFor(weight) } : { fontWeight: weight };
}

/**
 * Texto con tokens. No fija allowFontScaling=false: respeta el tamaño de fuente del sistema.
 * Con Inter cargada, el peso se resuelve eligiendo la familia (en Android `fontWeight` sobre una
 * fuente propia no cambia de archivo), por eso se quita `fontWeight` del estilo final.
 */
export function Text({ variant = 'body', tone = 'default', align, style, ...rest }: TextProps) {
  const t = useTheme();
  const ink = useInk();
  const v = VARIANTS[variant];
  const color = {
    default: ink.text,
    muted: ink.muted,
    primary: ink.link,
    danger: ink.danger,
    success: ink.success,
    onPrimary: t.colors.onPrimary,
    alert: ink.alert,
    attention: ink.attention,
  }[tone];
  const base: TextStyle = {
    color,
    fontSize: typeof v.size === 'number' ? v.size : t.fontSize[v.size],
    fontWeight: v.weight,
    letterSpacing: v.letterSpacing,
    textAlign: align,
    ...(v.uppercase ? { textTransform: 'uppercase' } : null),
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
