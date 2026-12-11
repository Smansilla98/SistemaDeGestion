import { useQuery } from '@tanstack/react-query';
import { type Href, useRouter } from 'expo-router';
import { FlatList, RefreshControl, View } from 'react-native';

import { formatDateTime } from '@/core/format/dates';
import { usePollInterval } from '@/services/query/polling';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Button, Card, EmptyState, QueryView, Text, useTheme } from '@/ui';

import { notificationsApi } from './api';
import { NOTIFICATIONS_ROUTE, routeForNotification } from './routes';
import { useModuleNotificationResolvers } from './usePushNavigation';

export function NotificationsScreen() {
  const t = useTheme();
  const router = useRouter();
  const resolvers = useModuleNotificationResolvers();
  const interval = usePollInterval(30_000);
  const q = useQuery({ queryKey: ['notifications'], queryFn: notificationsApi.list, refetchInterval: interval });
  const read = useApiMutation((id: string) => notificationsApi.read(id), { invalidate: [['notifications']], toastErrors: false });
  const readAll = useApiMutation(() => notificationsApi.readAll(), { invalidate: [['notifications']], success: 'Todas leídas' });
  const unread = (q.data ?? []).filter((n) => !n.read).length;

  return (
    <View style={{ flex: 1, backgroundColor: t.colors.background }}>
      <QueryView query={q}>
        {(list) => (
          <FlatList
            data={list}
            keyExtractor={(n) => n.id}
            contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.sm, maxWidth: 900, width: '100%', alignSelf: 'center' }}
            refreshControl={<RefreshControl refreshing={q.isRefetching} onRefresh={() => void q.refetch()} />}
            ListHeaderComponent={unread ? <Button label={`Marcar todas como leídas (${unread})`} icon="checkmark-done-outline" variant="secondary" loading={readAll.isPending} onPress={() => readAll.mutate(undefined)} /> : null}
            ListEmptyComponent={<EmptyState title="Sin notificaciones" icon="notifications-off-outline" />}
            renderItem={({ item }) => {
              const to = routeForNotification(item.data, resolvers);
              return (
                <Card
                  onPress={() => {
                    if (!item.read) read.mutate(item.id);
                    if (to !== NOTIFICATIONS_ROUTE) router.push(to as Href);
                  }}
                  accessibilityLabel={`${item.read ? '' : 'Nueva: '}${item.title ?? ''} ${item.message}`}
                  style={item.read ? undefined : { borderLeftWidth: 4, borderLeftColor: t.colors.primary }}
                >
                  {item.title ? <Text variant="subtitle">{item.title}</Text> : null}
                  <Text tone={item.read ? 'muted' : undefined}>{item.message}</Text>
                  <Text variant="caption" tone="muted">
                    {formatDateTime(item.createdAt)}
                  </Text>
                </Card>
              );
            }}
          />
        )}
      </QueryView>
    </View>
  );
}
