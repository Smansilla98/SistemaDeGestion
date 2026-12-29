import type { BrandColors } from '@/core/brand/brands';

/**
 * Tokens del design system (ARCHITECTURE §8). La marca solo pisa primary/secondary/accent;
 * los colores de estado son del núcleo (contraste AA sobre surface).
 */

export type ColorScheme = 'light' | 'dark';

/** Roles de color: ninguna pantalla depende de un hex. El claro sigue el prototipo del cliente (dic/2026). */
export type ThemeColors = {
  background: string;
  /** Fondo de pantalla: transparente si la marca tiene degradé (lo pinta `Backdrop`). */
  screen: string;
  surface: string;
  /** Superficie apenas distinta (celdas de la hoja "Más", inputs deshabilitados). */
  surfaceAlt: string;
  border: string;
  /** Divisores internos de listas. */
  divider: string;
  /** Bordes de botón secundario, celdas libres, chips sin elegir. */
  borderStrong: string;
  text: string;
  textMuted: string;
  primary: string;
  onPrimary: string;
  /** Primario para usar como texto (en oscuro se aclara para llegar a AA). */
  link: string;
  /** Teal profundo: tarjeta de resumen, botón de cierre, chip elegido, avatar. */
  primaryStrong: string;
  onPrimaryStrong: string;
  onPrimaryStrongMuted: string;
  /** Pastilla de la pestaña activa y su contenido. */
  selectedBg: string;
  selectedFg: string;
  secondary: string;
  accent: string;
  /** Alerta naranja: poco stock, badges de conteo. */
  alert: string;
  onAlert: string;
  alertBg: string;
  alertBorder: string;
  alertText: string;
  /** Ámbar: "en curso", antigüedad, reservada. */
  attention: string;
  onAttention: string;
  attentionBg: string;
  attentionText: string;
  success: string;
  successBg: string;
  warning: string;
  warningBg: string;
  danger: string;
  dangerBg: string;
  info: string;
  infoBg: string;
  overlay: string;
  focus: string;
};

type BrandDerived = 'screen' | 'primary' | 'onPrimary' | 'link' | 'primaryStrong' | 'selectedBg' | 'selectedFg' | 'secondary' | 'accent' | 'focus';

const LIGHT: Omit<ThemeColors, BrandDerived> = {
  background: '#f1f5f9',
  surface: '#ffffff',
  surfaceAlt: '#f8fafc',
  border: '#e2e8f0',
  divider: '#eef2f6',
  borderStrong: '#cbd5e1',
  text: '#0f172a',
  textMuted: '#5b677a',
  onPrimaryStrong: '#ffffff',
  onPrimaryStrongMuted: '#bfe0dc',
  alert: '#c2410c',
  onAlert: '#ffffff',
  alertBg: '#fdf0ea',
  alertBorder: '#f3c9b8',
  alertText: '#8a3a12',
  attention: '#fbbf24',
  onAttention: '#0f172a',
  attentionBg: '#fef3c7',
  attentionText: '#92400e',
  success: '#047857',
  successBg: '#d1fae5',
  warning: '#92400e',
  warningBg: '#fef3c7',
  danger: '#be123c',
  dangerBg: '#ffe4e6',
  info: '#0369a1',
  infoBg: '#e0f2fe',
  overlay: 'rgba(2,6,23,0.55)',
};

const DARK: typeof LIGHT = {
  background: '#0f1514',
  surface: '#182120',
  surfaceAlt: '#1e2827',
  border: '#2c3836',
  divider: '#243030',
  borderStrong: '#3d4b49',
  text: '#e9efed',
  textMuted: '#a3b2ad',
  onPrimaryStrong: '#ffffff',
  onPrimaryStrongMuted: '#bfe0dc',
  alert: '#f97316',
  onAlert: '#1a0a02',
  alertBg: '#33190c',
  alertBorder: '#6b3418',
  alertText: '#fdba8c',
  attention: '#f2b544',
  onAttention: '#3d2600',
  attentionBg: '#3a2a0b',
  attentionText: '#fcd34d',
  success: '#86efac',
  successBg: '#123821',
  warning: '#fcd34d',
  warningBg: '#3a2a0b',
  danger: '#fca5a5',
  dangerBg: '#3b1414',
  info: '#93c5fd',
  infoBg: '#12233f',
  overlay: 'rgba(0,0,0,0.6)',
};

/** Aclara un color hex para usarlo como primario sobre fondo oscuro. */
export function lighten(hex: string, amount: number): string {
  const m = /^#?([0-9a-f]{6})$/i.exec(hex);
  if (!m) return hex;
  const n = parseInt(m[1]!, 16);
  const ch = (shift: number) => {
    const c = (n >> shift) & 0xff;
    return Math.round(c + (255 - c) * amount)
      .toString(16)
      .padStart(2, '0');
  };
  return `#${ch(16)}${ch(8)}${ch(0)}`;
}

/** Luminancia relativa (WCAG) para decidir texto claro u oscuro sobre un color. */
export function luminance(hex: string): number {
  const m = /^#?([0-9a-f]{6})$/i.exec(hex);
  if (!m) return 0;
  const n = parseInt(m[1]!, 16);
  const lin = (c: number) => {
    const s = c / 255;
    return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
  };
  return 0.2126 * lin((n >> 16) & 0xff) + 0.7152 * lin((n >> 8) & 0xff) + 0.0722 * lin(n & 0xff);
}

/** Oscurece un color hex mezclándolo con negro. */
export function darken(hex: string, amount: number): string {
  const m = /^#?([0-9a-f]{6})$/i.exec(hex);
  if (!m) return hex;
  const n = parseInt(m[1]!, 16);
  const ch = (shift: number) =>
    Math.round(((n >> shift) & 0xff) * (1 - amount))
      .toString(16)
      .padStart(2, '0');
  return `#${ch(16)}${ch(8)}${ch(0)}`;
}

export function buildColors(brand: BrandColors, scheme: ColorScheme): ThemeColors {
  const dark = scheme === 'dark';
  const base = dark ? DARK : LIGHT;
  // En oscuro, marcas muy oscuras (Patuka #111) se aclaran para que se vean.
  const primary = dark && luminance(brand.primary) < 0.08 ? lighten(brand.primary, 0.85) : brand.primary;
  const onPrimary = luminance(primary) > 0.45 ? '#111111' : brand.onPrimary;
  const primaryStrong = brand.primaryStrong ?? darken(brand.primary, 0.4);
  const primarySoft = brand.primarySoft ?? lighten(brand.primary, 0.82);
  return {
    ...base,
    screen: brand.backdrop && !dark ? 'transparent' : base.background,
    primary,
    onPrimary,
    link: dark ? lighten(primary, 0.45) : (brand.link ?? primary),
    // Sobre fondo oscuro, el teal profundo sigue funcionando como superficie destacada.
    primaryStrong: dark && luminance(primaryStrong) < 0.02 ? lighten(primaryStrong, 0.2) : primaryStrong,
    selectedBg: dark ? darken(primarySoft, 0.72) : primarySoft,
    selectedFg: dark ? primarySoft : primaryStrong,
    secondary: brand.secondary,
    accent: brand.accent,
    focus: primary,
  };
}

export const spacing = { xxs: 2, xs: 4, sm: 8, md: 12, lg: 16, xl: 24, xxl: 32 } as const;
/** Radios: chips 999, botones 12, bloques internos 16, tarjetas 22, hojas 24. */
export const radius = { sm: 8, md: 12, lg: 16, xl: 22, sheet: 24, pill: 999 } as const;
/** Sombra de las tarjetas blancas sobre el degradé. */
export const CARD_SHADOW = '0px 10px 25px -5px rgba(0,0,0,0.14), 0px 4px 10px -4px rgba(0,0,0,0.08)';
/** Escala del prototipo, un punto más grande para que se lea en el salón. */
export const fontSize = { xs: 11, sm: 13, md: 15, section: 15, lg: 16, xl: 20, xxl: 21, display: 36 } as const;
export const fontWeight = { regular: '400', medium: '500', semibold: '600', bold: '700', extrabold: '800' } as const;
/** Área táctil mínima (accesibilidad). */
export const MIN_TOUCH = 48;
/** Ancho desde el que se usan layouts de tablet. */
export const TABLET_BREAKPOINT = 768;

/**
 * Familias tipográficas cargadas con expo-font (ver `src/ui/theme/fonts.ts`). En RN cada peso de una
 * fuente propia es una familia distinta: `Text` elige la familia según el fontWeight pedido.
 */
export const FONT_FAMILY = {
  '400': 'Inter_400Regular',
  '500': 'Inter_500Medium',
  '600': 'Inter_600SemiBold',
  '700': 'Inter_700Bold',
  '800': 'Inter_800ExtraBold',
} as const;
export const LOGO_FONT_FAMILY = 'LobsterTwo_700Bold_Italic';

/** Familia de Inter para un fontWeight de RN (normal/bold/100-900). */
export function fontFamilyFor(weight: string | number | undefined): string {
  const w = weight === 'bold' ? 700 : weight === 'normal' || weight == null ? 400 : Number(weight);
  if (!Number.isFinite(w) || w < 450) return FONT_FAMILY['400'];
  if (w < 550) return FONT_FAMILY['500'];
  if (w < 650) return FONT_FAMILY['600'];
  if (w < 750) return FONT_FAMILY['700'];
  return FONT_FAMILY['800'];
}

export type Theme = {
  scheme: ColorScheme;
  colors: ThemeColors;
  spacing: typeof spacing;
  radius: typeof radius;
  fontSize: typeof fontSize;
  fontWeight: typeof fontWeight;
  /** true cuando Inter/Lobster Two están cargadas; si no, se usa la fuente del sistema. */
  customFonts: boolean;
  /** Degradé de fondo (solo en claro y si la marca lo define). */
  backdrop: BrandColors['backdrop'] | null;
  chrome: { statusBar: string; drawer: string };
};

export function buildTheme(brand: BrandColors, scheme: ColorScheme, customFonts = false): Theme {
  const colors = buildColors(brand, scheme);
  const backdrop = scheme === 'light' ? (brand.backdrop ?? null) : null;
  const chrome = backdrop && brand.chrome ? brand.chrome : { statusBar: colors.surface, drawer: colors.primaryStrong };
  return { scheme, colors, spacing, radius, fontSize, fontWeight, customFonts, backdrop, chrome };
}
