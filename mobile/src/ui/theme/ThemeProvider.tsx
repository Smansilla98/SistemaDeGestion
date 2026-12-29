import { createContext, type ReactNode, useContext, useMemo } from 'react';
import { useColorScheme } from 'react-native';

import type { BrandColors } from '@/core/brand/brands';

import { buildTheme, type ColorScheme, type Theme } from './tokens';

const ThemeContext = createContext<Theme | null>(null);

export function ThemeProvider({
  brandColors,
  scheme,
  customFonts = false,
  children,
}: {
  brandColors: BrandColors;
  /** Fuerza un esquema (tests); por defecto sigue al sistema. */
  scheme?: ColorScheme;
  /** Figtree/Lobster Two cargadas (ver `useAppFonts`). */
  customFonts?: boolean;
  children: ReactNode;
}) {
  const system = useColorScheme();
  const resolved: ColorScheme = scheme ?? (system === 'dark' ? 'dark' : 'light');
  const theme = useMemo(() => buildTheme(brandColors, resolved, customFonts), [brandColors, resolved, customFonts]);
  return <ThemeContext.Provider value={theme}>{children}</ThemeContext.Provider>;
}

export function useTheme(): Theme {
  const theme = useContext(ThemeContext);
  if (!theme) throw new Error('useTheme fuera de ThemeProvider');
  return theme;
}
