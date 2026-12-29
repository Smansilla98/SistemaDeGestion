import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { FlatList, RefreshControl, View } from 'react-native';

import { formatDateTime } from '@/core/format/dates';
import { normalizeSearch } from '@/features/catalog/api';
import { usePermission } from '@/features/access/useCapabilities';
import { roleLabel } from '@/features/auth/roles';
import { Badge, Button, Card, EmptyState, QueryView, SearchBar, Text, useTheme } from '@/ui';

import { usersApi } from '../api';

export function UsersScreen() {
  const t = useTheme();
  const router = useRouter();
  const canWrite = usePermission('users.write');
  const canPermissions = usePermission('permissions.write');
  const [search, setSearch] = useState('');
  const q = useQuery({ queryKey: ['users', 'list'], queryFn: usersApi.list });
  const needle = normalizeSearch(search);
  return (
    <View style={{ flex: 1, backgroundColor: t.colors.background }}>
      <QueryView query={q}>
        {(users) => (
          <FlatList
            data={users.filter((u) => !needle || normalizeSearch(`${u.name} ${u.username} ${roleLabel(u.role)}`).includes(needle))}
            keyExtractor={(u) => String(u.id)}
            contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.sm, paddingBottom: 96, maxWidth: 900, width: '100%', alignSelf: 'center' }}
            refreshControl={<RefreshControl refreshing={q.isRefetching} onRefresh={() => void q.refetch()} />}
            ListHeaderComponent={
              <View style={{ gap: t.spacing.sm }}>
                <SearchBar value={search} onChangeText={setSearch} placeholder="Buscar por nombre, usuario o rol" />
                {canPermissions ? <Button label="Permisos por rol" icon="key-outline" variant="secondary" onPress={() => router.push('/users/permissions')} /> : null}
              </View>
            }
            ListEmptyComponent={<EmptyState title="Sin usuarios" icon="people-outline" />}
            renderItem={({ item }) => (
              <Card onPress={() => router.push({ pathname: '/users/[id]', params: { id: String(item.id) } })} accessibilityLabel={`${item.name}, ${roleLabel(item.role)}`}>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
                  <Text variant="subtitle" style={{ flex: 1 }}>
                    {item.name}
                  </Text>
                  <Badge label={roleLabel(item.role)} tone="info" />
                  {!item.is_active ? <Badge label="Inactivo" tone="warning" /> : null}
                </View>
                <Text variant="caption" tone="muted">
                  @{item.username}
                  {item.last_login_at ? ` · último ingreso ${formatDateTime(item.last_login_at)}` : ' · nunca ingresó'}
                </Text>
              </Card>
            )}
          />
        )}
      </QueryView>
      {canWrite ? (
        <View style={{ position: 'absolute', right: t.spacing.lg, bottom: t.spacing.lg }}>
          <Button label="Nuevo usuario" icon="person-add-outline" onPress={() => router.push({ pathname: '/users/[id]', params: { id: 'new' } })} testID="user-new" />
        </View>
      ) : null}
    </View>
  );
}
