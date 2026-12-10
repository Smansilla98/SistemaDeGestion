import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { FlatList, RefreshControl, View } from 'react-native';

import { Badge, Card, EmptyState, QueryView, Text, useTheme } from '@/ui';

import { WORKSHOP_STATUS, workshopsApi } from '../api';

export function WorkshopsScreen() {
  const t = useTheme();
  const router = useRouter();
  const list = useQuery({ queryKey: ['workshops', 'list'], queryFn: workshopsApi.list });
  return (
    <View style={{ flex: 1, backgroundColor: t.colors.background }}>
      <QueryView query={list} loadingLabel="Cargando talleres…">
        {(rows) => (
          <FlatList
            data={rows}
            keyExtractor={(w) => String(w.id)}
            contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.sm, maxWidth: 900, width: '100%', alignSelf: 'center' }}
            refreshControl={<RefreshControl refreshing={list.isRefetching} onRefresh={() => void list.refetch()} />}
            ListEmptyComponent={<EmptyState title="Sin talleres" message="No tenés talleres asignados." icon="school-outline" />}
            renderItem={({ item }) => (
              <Card testID={`workshop-${item.id}`} onPress={() => router.push({ pathname: '/workshops/[id]', params: { id: String(item.id) } })} accessibilityLabel={`${item.name}, ${WORKSHOP_STATUS[item.status] ?? item.status}`}>
                <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.sm }}>
                  <Text variant="subtitle" style={{ flex: 1 }}>
                    {item.name}
                  </Text>
                  <Badge label={WORKSHOP_STATUS[item.status] ?? item.status} tone={item.status === 'EN_CURSO' ? 'success' : item.status === 'ABIERTO' ? 'info' : 'neutral'} />
                </View>
                <Text variant="caption" tone="muted">
                  {[item.teacher, item.room].filter(Boolean).join(' · ')}
                </Text>
                {item.schedules.length ? <Text variant="caption">{item.schedules.join(' · ')}</Text> : null}
                <Text variant="caption" tone="muted">
                  {item.active_count} inscriptos{item.capacity ? ` de ${item.capacity}` : ''}
                </Text>
              </Card>
            )}
          />
        )}
      </QueryView>
    </View>
  );
}
