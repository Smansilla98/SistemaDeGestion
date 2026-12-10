import type { BrandColors } from '@/core/brand/brands';

/**
 * Tokens del design system (ARCHITECTURE §8). La marca solo pisa primary/secondary/accent;
 * los colores de estado son del núcleo (contraste AA sobre surface).
 */

export type ColorScheme = 'light' | 'dark';

export type ThemeColors = {
  background: string;
  surface: string;
  surfaceAlt: string;
  border: string;
  text: string;
  textMuted: string;
  primary: string;
  onPrimary: string;
  secondary: string;
  accent: string;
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

const LIGHT: Omit<ThemeColors, 'primary' | 'onPrimary' | 'secondary' | 'accent' | 'focus'> = {
  background: '#f4f6f6',
  surface: '#ffffff',
  surfaceAlt: '#eef1f1',
  border: '#d5dcdb',
  text: '#131a18',
  textMuted: '#55635f',
  success: '#166534',
  successBg: '#dcfce7',
  warning: '#92400e',
  warningBg: '#fef3c7',
  danger: '#b91c1c',
  dangerBg: '#fee2e2',
  info: '#1d4ed8',
  infoBg: '#dbeafe',
  overlay: 'rgba(0,0,0,0.45)',
};

const DARK: typeof LIGHT = {
  background: '#0d1210',
  surface: '#161d1b',
  surfaceAlt: '#1f2826',
  border: '#2f3b38',
  text: '#eef3f1',
  textMuted: '#a3b2ad',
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

export function buildColors(brand: BrandColors, scheme: ColorScheme): ThemeColors {
  const base = scheme === 'dark' ? DARK : LIGHT;
  // En oscuro, marcas muy oscuras (Patuka #111) se aclaran para que se vean.
  const primary = scheme === 'dark' && luminance(brand.primary) < 0.08 ? lighten(brand.primary, 0.85) : brand.primary;
  const onPrimary = luminance(primary) > 0.45 ? '#111111' : brand.onPrimary;
  return {
    ...base,
    primary,
    onPrimary,
    secondary: brand.secondary,
    accent: brand.accent,
    focus: primary,
  };
}

export const spacing = { xxs: 2, xs: 4, sm: 8, md: 12, lg: 16, xl: 24, xxl: 32 } as const;
export const radius = { sm: 6, md: 10, lg: 16, pill: 999 } as const;
export const fontSize = { xs: 12, sm: 14, md: 16, lg: 18, xl: 22, xxl: 28 } as const;
export const fontWeight = { regular: '400', medium: '500', semibold: '600', bold: '700' } as const;
/** Área táctil mínima (accesibilidad). */
export const MIN_TOUCH = 48;
/** Ancho desde el que se usan layouts de tablet. */
export const TABLET_BREAKPOINT = 768;

export type Theme = {
  scheme: ColorScheme;
  colors: ThemeColors;
  spacing: typeof spacing;
  radius: typeof radius;
  fontSize: typeof fontSize;
  fontWeight: typeof fontWeight;
};

export function buildTheme(brand: BrandColors, scheme: ColorScheme): Theme {
  return { scheme, colors: buildColors(brand, scheme), spacing, radius, fontSize, fontWeight };
}
