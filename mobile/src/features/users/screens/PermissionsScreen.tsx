import { useQuery } from '@tanstack/react-query';
import { useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { ScrollView, Switch, View } from 'react-native';

import { roleLabel } from '@/features/auth/roles';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Badge, Button, Card, QueryView, Select, Text, useTheme } from '@/ui';

import { type PermissionModule, usersApi } from '../api';

/** Matriz de permisos: por rol (sin `userId`) o por usuario (con excepciones sobre su rol). */
export function PermissionsScreen() {
  const userId = Number(useLocalSearchParams<{ userId?: string }>().userId) || null;
  const modules = useQuery({ queryKey: ['users', 'permission-modules'], queryFn: usersApi.modules });
  const userMatrix = useQuery({ queryKey: ['users', 'matrix', userId], queryFn: () => usersApi.userMatrix(userId!), enabled: !!userId });
  const [role, setRole] = useState<string | null>(null);

  if (userId) {
    return (
      <QueryView query={userMatrix}>
        {(m) => (
          <Matrix
            key={`u${m.user.id}`}
            title={`${m.user.name} · ${roleLabel(m.user.role)}`}
            subtitle="Lo que difiere del rol queda como excepción de este usuario."
            modules={m.modules}
            actionLabels={m.action_labels}
            initial={m.matrix}
            overrides={Object.keys(m.overrides)}
            onSave={(v) => usersApi.saveUserPermissions(m.user.id, m.modules, v)}
          />
        )}
      </QueryView>
    );
  }
  return (
    <QueryView query={modules}>
      {(d) => {
        const current = role ?? d.roles[0] ?? 'MOZO';
        const values = Object.fromEntries(Object.entries(d.matrix_by_role).map(([perm, byRole]) => [perm, !!byRole[current]]));
        return (
          <Matrix
            key={`r${current}`}
            title="Permisos por rol"
            subtitle="Cambia lo que puede hacer todo el rol en esta organización."
            header={<Select label="Rol" value={current} options={d.roles.map((r) => ({ value: r, label: roleLabel(r) }))} onChange={setRole} />}
            modules={d.modules}
            actionLabels={d.action_labels}
            initial={values}
            onSave={(v) => usersApi.saveRolePermissions(current, d.modules, v)}
          />
        );
      }}
    </QueryView>
  );
}

function Matrix({
  title,
  subtitle,
  header,
  modules,
  actionLabels,
  initial,
  overrides = [],
  onSave,
}: {
  title: string;
  subtitle: string;
  header?: React.ReactNode;
  modules: PermissionModule[];
  actionLabels: Record<string, string>;
  initial: Record<string, boolean>;
  overrides?: string[];
  onSave: (v: Record<string, boolean>) => Promise<{ message?: string }>;
}) {
  const t = useTheme();
  const [values, setValues] = useState(initial);
  const dirty = Object.keys(values).some((k) => !!values[k] !== !!initial[k]);
  const save = useApiMutation(() => onSave(values), { invalidate: [['users']], success: (r) => r.message ?? 'Permisos guardados' });
  return (
    <ScrollView style={{ backgroundColor: t.colors.background }} contentContainerStyle={{ padding: t.spacing.lg, gap: t.spacing.md, maxWidth: 900, width: '100%', alignSelf: 'center' }}>
      <Text variant="title">{title}</Text>
      <Text tone="muted">{subtitle}</Text>
      {header}
      {modules.map((m) => (
        <Card key={m.key}>
          <Text variant="subtitle">{m.label}</Text>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: t.spacing.md }}>
            {m.actions.map((a) => {
              const key = `${m.key}.${a}`;
              return (
                <View key={key} style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.xs, minWidth: 150 }}>
                  <Switch value={!!values[key]} onValueChange={(v) => setValues((p) => ({ ...p, [key]: v }))} accessibilityLabel={`${m.label}: ${actionLabels[a] ?? a}`} testID={`perm-${key}`} />
                  <Text>{actionLabels[a] ?? a}</Text>
                  {overrides.includes(key) ? <Badge label="excepción" tone="warning" /> : null}
                </View>
              );
            })}
          </View>
        </Card>
      ))}
      <Button label="Guardar permisos" icon="save-outline" fullWidth disabled={!dirty} loading={save.isPending} onPress={() => save.mutate(undefined)} testID="perm-save" />
    </ScrollView>
  );
}
