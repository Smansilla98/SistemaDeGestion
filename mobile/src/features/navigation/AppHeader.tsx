import { useRouter } from 'expo-router';
import { Pressable, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { getEnv } from '@/core/config/env';
import { NotificationsBell } from '@/features/notifications/NotificationsBell';
import { Text, useTheme } from '@/ui';

import { useCurrentUser } from '../auth/store/sessionStore';

/**
 * Encabezado de las pestañas: logo a la izquierda; avisos y cuenta a la derecha.
 * (El diseño muestra también "Buscar": no hay búsqueda global en la API, así que no se agrega un botón muerto.)
 */
export function AppHeader() {
  const t = useTheme();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const user = useCurrentUser();
  const first = user.name.trim().split(' ')[0] ?? '';
  return (
    <View
      style={{
        paddingTop: insets.top,
        backgroundColor: t.colors.surface,
        borderBottomWidth: 1,
        borderBottomColor: t.colors.border,
      }}
    >
      <View style={{ height: 60, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingLeft: 20, paddingRight: 12 }}>
        <Text variant="logo" accessibilityRole="header" style={{ color: t.colors.primary, lineHeight: 32 }} numberOfLines={1}>
          {getEnv().brand.name}
        </Text>
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 4 }}>
          <NotificationsBell />
          <Pressable
            testID="open-profile"
            accessibilityRole="button"
            accessibilityLabel={`Cuenta de ${first}`}
            onPress={() => router.push('/profile')}
            hitSlop={4}
            style={({ pressed }) => ({
              width: 36,
              height: 36,
              marginLeft: 4,
              borderRadius: 18,
              backgroundColor: t.colors.primaryStrong,
              alignItems: 'center',
              justifyContent: 'center',
              opacity: pressed ? 0.8 : 1,
            })}
          >
            <Text style={{ color: t.colors.onPrimaryStrong, fontSize: 15, fontWeight: '700' }}>{first.charAt(0).toUpperCase() || '?'}</Text>
          </Pressable>
        </View>
      </View>
    </View>
  );
}
