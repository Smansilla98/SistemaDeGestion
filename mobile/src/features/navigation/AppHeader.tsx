import { Ionicons } from '@expo/vector-icons';
import { useRouter } from 'expo-router';
import type { ComponentProps } from 'react';
import { Pressable, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { getEnv } from '@/core/config/env';
import { NotificationsBell } from '@/features/notifications/NotificationsBell';
import { CARD_SHADOW } from '@/ui/theme/tokens';
import { Text, useTheme } from '@/ui';

import { useCurrentUser } from '../auth/store/sessionStore';

function HeaderButton({ icon, label, onPress, testID }: { icon: ComponentProps<typeof Ionicons>['name']; label: string; onPress: () => void; testID?: string }) {
  const t = useTheme();
  return (
    <Pressable
      testID={testID}
      accessibilityRole="button"
      accessibilityLabel={label}
      onPress={onPress}
      style={({ pressed }) => ({ width: 44, height: 44, borderRadius: t.radius.md, alignItems: 'center', justifyContent: 'center', backgroundColor: pressed ? t.colors.background : 'transparent' })}
    >
      <Ionicons name={icon} size={23} color={t.colors.text} />
    </Pressable>
  );
}

/** Encabezado de las pestañas: menú, logo con la sección actual, buscador, avisos y cuenta. */
export function AppHeader({ title, onMenu, onSearch }: { title: string; onMenu: () => void; onSearch: () => void }) {
  const t = useTheme();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const user = useCurrentUser();
  const first = user.name.trim().split(' ')[0] ?? '';
  return (
    <View style={{ backgroundColor: t.chrome.statusBar, paddingTop: insets.top, zIndex: 1 }}>
      <View style={{ minHeight: 60, flexDirection: 'row', alignItems: 'center', gap: 4, paddingLeft: 8, paddingRight: 14, backgroundColor: t.colors.surface, boxShadow: CARD_SHADOW }}>
        <HeaderButton icon="menu" label="Abrir menú" onPress={onMenu} testID="open-menu" />
        <View style={{ flex: 1, paddingVertical: 6 }}>
          <Text variant="logo" numberOfLines={1} style={{ color: t.colors.primary, fontSize: 23, lineHeight: 28 }}>
            {getEnv().brand.name}
          </Text>
          <Text variant="caption" tone="muted" accessibilityRole="header" numberOfLines={1} style={{ fontWeight: '600' }}>
            {title}
          </Text>
        </View>
        <HeaderButton icon="search" label="Buscar módulo" onPress={onSearch} testID="open-search" />
        <NotificationsBell />
        <Pressable
          testID="open-profile"
          accessibilityRole="button"
          accessibilityLabel={`Cuenta de ${first}`}
          onPress={() => router.push('/profile')}
          hitSlop={6}
          style={({ pressed }) => ({ width: 36, height: 36, marginLeft: 4, borderRadius: 18, backgroundColor: t.colors.primary, alignItems: 'center', justifyContent: 'center', opacity: pressed ? 0.8 : 1 })}
        >
          <Text style={{ color: t.colors.onPrimary, fontSize: 15, fontWeight: '700' }}>{first.charAt(0).toUpperCase() || '?'}</Text>
        </Pressable>
      </View>
    </View>
  );
}
