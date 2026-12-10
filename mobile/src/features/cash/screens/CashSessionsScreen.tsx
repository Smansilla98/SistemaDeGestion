import { useRouter } from 'expo-router';
import { FlatList, RefreshControl } from 'react-native';

import { formatDateTime } from '@/core/format/dates';
import { Badge, Card, EmptyState, PriceDisplay, QueryView, Text, useTheme } from '@/ui';

import { useCashSessions } from '../hooks';

export function CashSessionsScreen() {
  const t = useTheme();
  const router = useRouter();
  const sessions = useCashSessions();
  return (
    <QueryView query={sessions}>
      {(list) => (
        <FlatList
          style={{ backgroundColor: t.colors.background }}
          contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.sm }}
          data={list}
          keyExtractor={(s) => String(s.id)}
          refreshControl={<RefreshControl refreshing={sessions.isRefetching} onRefresh={() => void sessions.refetch()} />}
          ListEmptyComponent={<EmptyState title="Sin cajas" message="Todavía no se abrió ninguna caja." icon="wallet-outline" />}
          renderItem={({ item }) => (
            <Card onPress={() => router.push({ pathname: '/cash/sessions/[id]', params: { id: String(item.id) } })} accessibilityLabel={`${item.register}, ${formatDateTime(item.openedAt)}`}>
              <Text variant="subtitle">
                {item.register} · {formatDateTime(item.openedAt)}
              </Text>
              <Text variant="caption" tone="muted">
                {item.user ?? ''}
                {item.closedAt ? ` · cerrada ${formatDateTime(item.closedAt)}` : ''}
              </Text>
              <Badge label={item.status === 'ABIERTA' ? 'Abierta' : 'Cerrada'} tone={item.status === 'ABIERTA' ? 'success' : 'neutral'} />
              {item.finalAmount != null ? <PriceDisplay cents={item.finalAmount} /> : null}
            </Card>
          )}
        />
      )}
    </QueryView>
  );
}
