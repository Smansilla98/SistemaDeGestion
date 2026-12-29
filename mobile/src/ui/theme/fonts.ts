import { Figtree_400Regular } from '@expo-google-fonts/figtree/400Regular';
import { Figtree_500Medium } from '@expo-google-fonts/figtree/500Medium';
import { Figtree_600SemiBold } from '@expo-google-fonts/figtree/600SemiBold';
import { Figtree_700Bold } from '@expo-google-fonts/figtree/700Bold';
import { Figtree_800ExtraBold } from '@expo-google-fonts/figtree/800ExtraBold';
import { LobsterTwo_700Bold_Italic } from '@expo-google-fonts/lobster-two/700Bold_Italic';
import { useFonts } from 'expo-font';

import { FONT_FAMILY, LOGO_FONT_FAMILY } from './tokens';

/** Solo los pesos que usa el diseño (Figtree 400–800 y el logo), no la familia entera. */
const FONT_MAP = {
  [FONT_FAMILY['400']]: Figtree_400Regular,
  [FONT_FAMILY['500']]: Figtree_500Medium,
  [FONT_FAMILY['600']]: Figtree_600SemiBold,
  [FONT_FAMILY['700']]: Figtree_700Bold,
  [FONT_FAMILY['800']]: Figtree_800ExtraBold,
  [LOGO_FONT_FAMILY]: LobsterTwo_700Bold_Italic,
};

/**
 * Carga las fuentes del diseño. `ready` es true también si fallan: la app sigue con la fuente del
 * sistema (no se bloquea el arranque por tipografía); `loaded` dice si se pueden usar.
 */
export function useAppFonts(): { ready: boolean; loaded: boolean } {
  const [loaded, error] = useFonts(FONT_MAP);
  return { ready: loaded || !!error, loaded };
}
