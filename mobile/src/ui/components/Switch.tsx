import { Platform, Switch as RNSwitch, type SwitchProps } from 'react-native';

import { useTheme } from '../theme/ThemeProvider';

/**
 * Interruptor con los colores de la marca. El Switch de React Native usa el color del sistema
 * (verde azulado en Android/web), que no pertenece a ninguna paleta: encendido va en el
 * primario de la marca y apagado con el borde de campos, que cumple 3:1 sobre blanco.
 */
export function Switch({ trackColor, thumbColor, ...props }: SwitchProps) {
  const t = useTheme();
  return (
    <RNSwitch
      trackColor={trackColor ?? { true: t.colors.primary, false: t.colors.fieldBorder }}
      thumbColor={thumbColor ?? (Platform.OS === 'ios' ? undefined : '#ffffff')}
      ios_backgroundColor={t.colors.fieldBorder}
      {...(Platform.OS === 'web' ? ({ activeThumbColor: '#ffffff' } as object) : {})}
      {...props}
    />
  );
}
