import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { FlatList, RefreshControl, View } from 'react-native';

import { formatDateTime } from '@/core/format/dates';
import { usePermission } from '@/features/access/useCapabilities';
import { Badge, Button, Card, EmptyState, QueryView, Text, useTheme } from '@/ui';

import { contactsApi } from '../api';

export function FormsScreen() {
  const t = useTheme();
  const router = useRouter();
  const canWrite = usePermission('contacts.write');
  const forms = useQuery({ queryKey: ['contacts', 'forms'], queryFn: contactsApi.forms });
  return (
    <View style={{ flex: 1, backgroundColor: t.colors.background }}>
      <QueryView query={forms}>
        {(list) => (
          <FlatList
            data={list}
            keyExtractor={(f) => String(f.id)}
            contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.sm, paddingBottom: 96 }}
            refreshControl={<RefreshControl refreshing={forms.isRefetching} onRefresh={() => void forms.refetch()} />}
            ListEmptyComponent={<EmptyState title="Sin formularios" message="Vinculá una planilla de Google Forms para importar respuestas." icon="document-attach-outline" />}
            renderItem={({ item }) => (
              <Card onPress={() => router.push({ pathname: '/forms/[id]', params: { id: String(item.id) } })} accessibilityLabel={item.name}>
                <Text variant="subtitle">{item.name}</Text>
                <Text variant="caption" tone="muted">
                  {item.target_label ?? item.target} · {item.last_synced_at ? `sincronizado ${formatDateTime(item.last_synced_at)}` : 'sin sincronizar'}
                </Text>
                <View style={{ flexDirection: 'row', gap: t.spacing.xs, flexWrap: 'wrap' }}>
                  <Badge label={`${item.imported_count} importadas`} tone="success" />
                  {item.pending_count ? <Badge label={`${item.pending_count} nuevas`} tone="info" /> : null}
                  {item.error_count ? <Badge label={`${item.error_count} con error`} tone="danger" /> : null}
                  {item.auto_sync ? <Badge label="Automático" /> : null}
                </View>
                {item.last_error ? <Text variant="caption" tone="danger">{item.last_error}</Text> : null}
              </Card>
            )}
          />
        )}
      </QueryView>
      {canWrite ? (
        <View style={{ position: 'absolute', right: t.spacing.lg, bottom: t.spacing.lg }}>
          <Button label="Vincular formulario" icon="add" onPress={() => router.push('/forms/new')} />
        </View>
      ) : null}
    </View>
  );
}
