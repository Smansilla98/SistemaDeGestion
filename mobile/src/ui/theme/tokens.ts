import type { BrandColors } from '@/core/brand/brands';

/**
 * Tokens del design system (ARCHITECTURE §8). La marca solo pisa primary/secondary/accent;
 * los colores de estado son del núcleo (contraste AA sobre surface).
 */

export type ColorScheme = 'light' | 'dark';

/**
 * Roles de color. El claro sigue el diseño aprobado (lienzo "Conurbania — app móvil", dic/2026);
 * el oscuro usa los mismos roles con valores propios, así ninguna pantalla depende de un hex.
 */
export type ThemeColors = {
  background: string;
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

type BrandDerived = 'primary' | 'onPrimary' | 'link' | 'primaryStrong' | 'selectedBg' | 'selectedFg' | 'secondary' | 'accent' | 'focus';

const LIGHT: Omit<ThemeColors, BrandDerived> = {
  background: '#f2f4f3',
  surface: '#ffffff',
  surfaceAlt: '#f7f9f8',
  border: '#dde3e1',
  divider: '#e8edeb',
  borderStrong: '#c9d2cf',
  text: '#15201f',
  textMuted: '#5b6866',
  onPrimaryStrong: '#ffffff',
  onPrimaryStrongMuted: '#bfe0dc',
  alert: '#c2410c',
  onAlert: '#ffffff',
  alertBg: '#fdf0ea',
  alertBorder: '#f3c9b8',
  alertText: '#8a3a12',
  attention: '#f2b544',
  onAttention: '#3d2600',
  attentionBg: '#fdf1dc',
  attentionText: '#7a4a00',
  success: '#166534',
  successBg: '#dcfce7',
  warning: '#92400e',
  warningBg: '#fef3c7',
  danger: '#b91c1c',
  dangerBg: '#fee2e2',
  info: '#1d4ed8',
  infoBg: '#dbeafe',
  overlay: 'rgba(21,32,31,0.45)',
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
    primary,
    onPrimary,
    link: dark ? lighten(primary, 0.45) : primary,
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
/** Radios: chips 999, botones 12, tarjetas 16, tarjeta de resumen 20, hojas 24. */
export const radius = { sm: 8, md: 12, lg: 16, xl: 20, sheet: 24, pill: 999 } as const;
/** Escala: mínimo 12, secundario 14, cuerpo 16, sección 17, título 28, cifra destacada 40. */
export const fontSize = { xs: 12, sm: 14, md: 16, section: 17, lg: 18, xl: 22, xxl: 28, display: 40 } as const;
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
  '400': 'Figtree_400Regular',
  '500': 'Figtree_500Medium',
  '600': 'Figtree_600SemiBold',
  '700': 'Figtree_700Bold',
  '800': 'Figtree_800ExtraBold',
} as const;
export const LOGO_FONT_FAMILY = 'LobsterTwo_700Bold_Italic';

/** Familia de Figtree para un fontWeight de RN (normal/bold/100-900). */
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
  /** true cuando Figtree/Lobster Two están cargadas; si no, se usa la fuente del sistema. */
  customFonts: boolean;
};

export function buildTheme(brand: BrandColors, scheme: ColorScheme, customFonts = false): Theme {
  return { scheme, colors: buildColors(brand, scheme), spacing, radius, fontSize, fontWeight, customFonts };
}
