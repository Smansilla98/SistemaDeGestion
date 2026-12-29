import { Ionicons } from '@expo/vector-icons';
import type { NativeStackHeaderProps } from 'expo-router';
import { Pressable, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { getEnv } from '@/core/config/env';
import { CARD_SHADOW } from '@/ui/theme/tokens';
import { Text, useTheme } from '@/ui';

/** Encabezado de las pantallas internas: mismo blanco y franja teal que las pestañas, con "volver". */
export function StackHeader({ navigation, options, back }: Pick<NativeStackHeaderProps, 'navigation' | 'options' | 'back'>) {
  const t = useTheme();
  const insets = useSafeAreaInsets();
  const modal = options.presentation === 'modal';
  return (
    <View style={{ backgroundColor: t.chrome.statusBar, paddingTop: insets.top, zIndex: 1 }}>
      <View style={{ minHeight: 60, flexDirection: 'row', alignItems: 'center', gap: 4, paddingLeft: back ? 8 : 16, paddingRight: 14, backgroundColor: t.colors.surface, boxShadow: CARD_SHADOW }}>
        {back ? (
          <Pressable
            testID="header-back"
            accessibilityRole="button"
            accessibilityLabel={modal ? 'Cerrar' : 'Volver'}
            onPress={() => navigation.goBack()}
            style={({ pressed }) => ({ width: 44, height: 44, borderRadius: t.radius.md, alignItems: 'center', justifyContent: 'center', backgroundColor: pressed ? t.colors.background : 'transparent' })}
          >
            <Ionicons name={modal ? 'close' : 'arrow-back'} size={23} color={t.colors.text} />
          </Pressable>
        ) : null}
        <View style={{ flex: 1, paddingVertical: 6 }}>
          <Text variant="logo" numberOfLines={1} style={{ color: t.colors.primary, fontSize: 17, lineHeight: 21 }}>
            {getEnv().brand.name}
          </Text>
          <Text accessibilityRole="header" numberOfLines={1} style={{ fontSize: 16, fontWeight: '700' }}>
            {options.title ?? ''}
          </Text>
        </View>
      </View>
    </View>
  );
}
