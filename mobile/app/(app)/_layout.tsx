import { Ionicons } from '@expo/vector-icons';
import { Stack, useRouter } from 'expo-router';
import { useEffect } from 'react';
import { Pressable } from 'react-native';

import { getEnv } from '@/core/config/env';
import { registerPushDevice } from '@/features/notifications/push';
import { useSessionStore } from '@/features/auth/store/sessionStore';
import { useTheme } from '@/ui';

/** Grupo protegido: solo con sesión iniciada y sucursal elegida (guard en app/_layout.tsx). */
export default function AppLayout() {
  const t = useTheme();
  const router = useRouter();
  const userId = useSessionStore((s) => s.user?.id);
  const branchId = useSessionStore((s) => s.user?.restaurant_id);

  // Push: una vez por usuario y sucursal (el dispositivo queda asociado a la sucursal actual).
  useEffect(() => {
    if (userId) void registerPushDevice();
  }, [userId, branchId]);

  return (
    <Stack
      screenOptions={{
        headerStyle: { backgroundColor: t.colors.surface },
        headerTintColor: t.colors.text,
        contentStyle: { backgroundColor: t.colors.background },
        headerBackButtonDisplayMode: 'minimal',
      }}
    >
      <Stack.Screen
        name="index"
        options={{
          title: getEnv().brand.name,
          headerRight: () => (
            <Pressable
              testID="open-profile"
              accessibilityRole="button"
              accessibilityLabel="Mi perfil"
              hitSlop={12}
              onPress={() => router.push('/profile')}
              style={{ padding: t.spacing.xs }}
            >
              <Ionicons name="person-circle-outline" size={30} color={t.colors.primary} />
            </Pressable>
          ),
        }}
      />
      <Stack.Screen name="profile" options={{ title: 'Mi perfil' }} />
      <Stack.Screen name="switch-branch" options={{ title: 'Sucursal', presentation: 'modal' }} />
      <Stack.Screen name="feature/[id]" options={{ title: '' }} />
    </Stack>
  );
}
