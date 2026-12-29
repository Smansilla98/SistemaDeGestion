import { useQuery } from '@tanstack/react-query';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Share, Switch, View } from 'react-native';

import { usePermission } from '@/features/access/useCapabilities';
import { roleLabel } from '@/features/auth/roles';
import { useCurrentUser } from '@/features/auth/store/sessionStore';
import { isApiError } from '@/services/api/errors';
import { useApiMutation } from '@/services/query/useApiMutation';
import { Button, Card, ConfirmDialog, Input, Loader, Screen, Select, Text, useTheme } from '@/ui';

import { type AdminUser, type UserInput, usersApi } from '../api';

export function UserScreen() {
  const id = useLocalSearchParams<{ id: string }>().id;
  const isNew = id === 'new';
  const q = useQuery({ queryKey: ['users', 'detail', id], queryFn: () => usersApi.show(Number(id)), enabled: !isNew });
  if (!isNew && !q.data) return <Loader fullScreen />;
  return <UserForm key={q.data?.id ?? 'new'} user={q.data ?? null} />;
}

function UserForm({ user }: { user: AdminUser | null }) {
  const t = useTheme();
  const router = useRouter();
  const me = useCurrentUser();
  const canWrite = usePermission('users.write');
  const canPermissions = usePermission('permissions.write');
  const roles = useQuery({ queryKey: ['users', 'permission-modules'], queryFn: usersApi.modules, enabled: canWrite });
  const [f, setF] = useState<UserInput>({ name: user?.name ?? '', username: user?.username ?? '', email: user?.email ?? '', password: '', role: user?.role ?? 'MOZO', isActive: user?.is_active ?? true });
  const [confirm, setConfirm] = useState<'delete' | 'reset' | null>(null);
  const [tempPassword, setTempPassword] = useState<string | null>(null);
  const set = <K extends keyof UserInput>(k: K, v: UserInput[K]) => setF((p) => ({ ...p, [k]: v }));
  const save = useApiMutation(() => (user ? usersApi.update(user.id, f) : usersApi.create(f)), {
    invalidate: [['users']],
    success: user ? 'Usuario actualizado' : 'Usuario creado',
    onSuccess: () => router.back(),
  });
  const reset = useApiMutation(() => usersApi.resetPassword(user!.id), { onSuccess: (r) => setTempPassword(r.data.temporary_password) });
  const remove = useApiMutation(() => usersApi.remove(user!.id), { invalidate: [['users']], success: 'Usuario eliminado', onSuccess: () => router.back() });
  const fe = (k: string) => (isApiError(save.error) ? save.error.fieldError(k) : undefined);
  const isMe = user?.id === me.id;
  const roleOptions = (roles.data?.roles.length ? roles.data.roles : [f.role]).map((r) => ({ value: r, label: roleLabel(r) }));
  const valid = f.name.trim() && f.username.trim() && (user || (f.password ?? '').length >= 8);

  return (
    <Screen>
      <Input label="Nombre" value={f.name} onChangeText={(v) => set('name', v)} error={fe('name')} editable={canWrite} testID="user-name" />
      <Input label="Usuario" value={f.username} onChangeText={(v) => set('username', v)} autoCapitalize="none" error={fe('username')} editable={canWrite} />
      <Input label="Email (opcional)" value={f.email ?? ''} onChangeText={(v) => set('email', v)} autoCapitalize="none" keyboardType="email-address" error={fe('email')} editable={canWrite} />
      <Select label="Rol" value={f.role} options={roleOptions} onChange={(v) => set('role', v)} disabled={!canWrite || isMe} error={fe('role')} />
      {canWrite ? (
        <Input
          label={user ? 'Nueva contraseña (opcional)' : 'Contraseña'}
          value={f.password ?? ''}
          onChangeText={(v) => set('password', v)}
          secureTextEntry
          autoCapitalize="none"
          hint="Mínimo 8 caracteres"
          error={fe('password')}
        />
      ) : null}
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: t.spacing.sm }}>
        <Switch value={f.isActive} onValueChange={(v) => set('isActive', v)} disabled={!canWrite || isMe} accessibilityLabel="Usuario activo" />
        <Text>Activo (puede ingresar)</Text>
      </View>
      {canWrite ? <Button label="Guardar" icon="save-outline" fullWidth disabled={!valid} loading={save.isPending} onPress={() => save.mutate(undefined)} testID="user-save" /> : null}
      {user && canWrite ? (
        <Card>
          {canPermissions ? (
            <Button label="Permisos de este usuario" icon="key-outline" variant="secondary" onPress={() => router.push({ pathname: '/users/permissions', params: { userId: String(user.id) } })} />
          ) : null}
          {me.role === 'SUPERADMIN' ? <Button label="Generar contraseña temporal" icon="refresh-outline" variant="ghost" onPress={() => setConfirm('reset')} /> : null}
          {tempPassword ? (
            <View style={{ gap: t.spacing.xs }}>
              <Text>Contraseña temporal (se muestra una sola vez):</Text>
              <Text variant="title" selectable testID="temp-password">
                {tempPassword}
              </Text>
              <Button label="Compartir" icon="share-outline" variant="ghost" onPress={() => void Share.share({ message: `Usuario: ${user.username}\nContraseña temporal: ${tempPassword}` })} />
            </View>
          ) : null}
          {!isMe ? <Button label="Eliminar usuario" icon="trash-outline" variant="danger" onPress={() => setConfirm('delete')} /> : null}
        </Card>
      ) : null}
      <ConfirmDialog
        visible={confirm !== null}
        title={confirm === 'delete' ? 'Eliminar usuario' : 'Contraseña temporal'}
        message={confirm === 'delete' ? `Se elimina a ${user?.name}.` : `Se reemplaza la contraseña de ${user?.name} por una temporal.`}
        confirmLabel={confirm === 'delete' ? 'Eliminar' : 'Generar'}
        destructive={confirm === 'delete'}
        loading={remove.isPending || reset.isPending}
        onCancel={() => setConfirm(null)}
        onConfirm={() => (confirm === 'delete' ? remove : reset).mutate(undefined, { onSettled: () => setConfirm(null) })}
      />
    </Screen>
  );
}
