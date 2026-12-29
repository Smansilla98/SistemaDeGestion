import { Inter_400Regular } from '@expo-google-fonts/inter/400Regular';
import { Inter_500Medium } from '@expo-google-fonts/inter/500Medium';
import { Inter_600SemiBold } from '@expo-google-fonts/inter/600SemiBold';
import { Inter_700Bold } from '@expo-google-fonts/inter/700Bold';
import { Inter_800ExtraBold } from '@expo-google-fonts/inter/800ExtraBold';
import { LobsterTwo_700Bold_Italic } from '@expo-google-fonts/lobster-two/700Bold_Italic';
import { useFonts } from 'expo-font';

import { FONT_FAMILY, LOGO_FONT_FAMILY } from './tokens';

/** Solo los pesos que usa el diseño (Inter 400–800 y el logo), no la familia entera. */
const FONT_MAP = {
  [FONT_FAMILY['400']]: Inter_400Regular,
  [FONT_FAMILY['500']]: Inter_500Medium,
  [FONT_FAMILY['600']]: Inter_600SemiBold,
  [FONT_FAMILY['700']]: Inter_700Bold,
  [FONT_FAMILY['800']]: Inter_800ExtraBold,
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
