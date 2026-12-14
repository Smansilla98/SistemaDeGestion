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
  /** Borde de campos editables (>= 3:1 sobre surface, WCAG 1.4.11). */
  fieldBorder: string;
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

/**
 * "Papel y tinta" (igual que la web, resources/css/components/paper-ink.css): fondo papel cálido,
 * superficies blancas y texto en grafito. El negro de marca queda para la acción principal.
 *   texto #1f1f1f (14.9:1 sobre papel) · secundario #5f5b55 (6.1:1) · borde de campo #948e83 (3.3:1)
 * Estados con los tonos de la web: verde #2d6a4f, ámbar #9a5b13, rojo #b3261e; info en grafito.
 */
const LIGHT: Omit<ThemeColors, 'primary' | 'onPrimary' | 'secondary' | 'accent' | 'focus'> = {
  background: '#f5f3ef',
  surface: '#ffffff',
  surfaceAlt: '#f0ede7',
  border: '#e3ded5',
  fieldBorder: '#948e83',
  text: '#1f1f1f',
  textMuted: '#5f5b55',
  success: '#2d6a4f',
  successBg: '#e6efe9',
  warning: '#9a5b13',
  warningBg: '#f7efe3',
  danger: '#b3261e',
  dangerBg: '#f8e9e8',
  info: '#3d3a36',
  infoBg: '#eeeae3',
  overlay: 'rgba(31,27,20,0.45)',
};

const DARK: typeof LIGHT = {
  background: '#0a0a0a',
  surface: '#161616',
  surfaceAlt: '#212121',
  border: '#333333',
  fieldBorder: '#7a7a7a',
  text: '#f2f2f2',
  textMuted: '#a6a6a6',
  success: '#8fd1ae',
  successBg: '#14301f',
  warning: '#f0b870',
  warningBg: '#36250d',
  danger: '#f4a29b',
  dangerBg: '#3b1512',
  info: '#cfcfcf',
  infoBg: '#2a2a2a',
  overlay: 'rgba(0,0,0,0.65)',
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

/**
 * Tipografía de marca: Lato (igual que la web). Lato no tiene 500/600, así que ≥600 usa la negrita.
 * Con familia propia se fija fontWeight 'normal': si no, Android/iOS sintetizan una negrita encima.
 */
export const fontFamily = { regular: 'Lato_400Regular', bold: 'Lato_700Bold' } as const;

export function fontFor(weight: string | number | undefined): { fontFamily: string; fontWeight: 'normal' } {
  const w = weight === 'bold' ? 700 : Number(weight ?? 400);
  return { fontFamily: w >= 600 ? fontFamily.bold : fontFamily.regular, fontWeight: 'normal' };
}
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
  fontFamily: typeof fontFamily;
};

export function buildTheme(brand: BrandColors, scheme: ColorScheme): Theme {
  return { scheme, colors: buildColors(brand, scheme), spacing, radius, fontSize, fontWeight, fontFamily };
}
