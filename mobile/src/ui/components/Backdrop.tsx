import { LinearGradient } from 'expo-linear-gradient';
import { createContext, type ReactNode, useContext } from 'react';
import { View } from 'react-native';

import { useTheme } from '../theme/ThemeProvider';

/** true: el contenido está directamente sobre el degradé (texto claro). false: sobre una superficie blanca. */
const BackdropContext = createContext(false);

export function useOnBackdrop(): boolean {
  return useContext(BackdropContext);
}

/**
 * Fondo de pantalla de la marca. Lo ponen los navegadores alrededor de cada pantalla, así toda la app
 * comparte el degradé. Sin degradé configurado (otras marcas, oscuro) es un fondo liso.
 */
export function Backdrop({ children }: { children: ReactNode }) {
  const t = useTheme();
  if (!t.backdrop) return <View style={{ flex: 1, backgroundColor: t.colors.background }}>{children}</View>;
  return (
    <BackdropContext.Provider value={true}>
      <LinearGradient colors={t.backdrop.colors} locations={t.backdrop.locations} start={{ x: 0.2, y: 0 }} end={{ x: 0.8, y: 1 }} style={{ flex: 1 }}>
        {children}
      </LinearGradient>
    </BackdropContext.Provider>
  );
}

/** Marca que lo de adentro va sobre blanco (tarjetas, hojas, celdas): el texto vuelve a ser oscuro. */
export function Surface({ children }: { children: ReactNode }) {
  return <BackdropContext.Provider value={false}>{children}</BackdropContext.Provider>;
}

/** Colores de texto e íconos legibles según dónde esté el componente. */
export function useInk() {
  const { colors: c } = useTheme();
  if (!useOnBackdrop()) {
    return { text: c.text, muted: c.textMuted, link: c.link, danger: c.danger, success: c.success, warning: c.warning, info: c.info, alert: c.alertText, attention: c.attentionText, divider: c.divider };
  }
  return {
    text: '#ffffff',
    muted: '#d3ece8',
    link: '#ffffff',
    danger: '#fecdd3',
    success: '#a7f3d0',
    warning: '#fde68a',
    info: '#bae6fd',
    alert: '#fed7aa',
    attention: '#fde68a',
    divider: 'rgba(255,255,255,0.18)',
  };
}
