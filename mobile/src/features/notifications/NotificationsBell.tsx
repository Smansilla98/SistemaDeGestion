import { Ionicons } from '@expo/vector-icons';
import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { Pressable, View } from 'react-native';

import { usePollInterval } from '@/services/query/polling';
import { Text, useTheme } from '@/ui';

import { notificationsApi } from './api';

/** Campana del encabezado con el número de notificaciones sin leer. */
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
      hitSlop={12}
      onPress={() => router.push('/notifications')}
      style={{ padding: t.spacing.xs }}
    >
      <Ionicons name={unread ? 'notifications' : 'notifications-outline'} size={26} color={t.colors.primary} />
      {unread ? (
        <View style={{ position: 'absolute', top: 0, right: 0, minWidth: 18, height: 18, borderRadius: 9, backgroundColor: t.colors.danger, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 4 }}>
          <Text variant="caption" style={{ color: '#fff', fontSize: 11 }}>
            {unread > 9 ? '9+' : unread}
          </Text>
        </View>
      ) : null}
    </Pressable>
  );
}
