import { Ionicons } from '@expo/vector-icons';
import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { Pressable, View } from 'react-native';

import { usePollInterval } from '@/services/query/polling';
import { useTheme } from '@/ui';

import { notificationsApi } from './api';

/** Campana del encabezado: punto naranja si hay notificaciones sin leer (el número va en accesibilidad). */
export function NotificationsBell() {
  const t = useTheme();
  const router = useRouter();
  const interval = usePollInterval(30_000);
  const q = useQuery({ queryKey: ['notifications'], queryFn: notificationsApi.list, refetchInterval: interval, retry: false });
  const unread = (q.data ?? []).filter((n) => !n.read).length;
  return (
    <Pressable
      testID="open-notifications"
      accessibilityRole="button"
      accessibilityLabel={unread ? `Notificaciones, ${unread} sin leer` : 'Notificaciones'}
      onPress={() => router.push('/notifications')}
      style={({ pressed }) => ({ width: 44, height: 44, borderRadius: t.radius.md, alignItems: 'center', justifyContent: 'center', opacity: pressed ? 0.7 : 1 })}
    >
      <Ionicons name="notifications-outline" size={23} color={t.colors.text} />
      {unread ? (
        <View
          testID="notifications-dot"
          style={{ position: 'absolute', top: 10, right: 10, width: 10, height: 10, borderRadius: 5, backgroundColor: t.colors.alert, borderWidth: 2, borderColor: t.colors.surface }}
        />
      ) : null}
    </Pressable>
  );
}
