import { PrivacyLink } from '@/features/auth/components/PrivacyLink';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';

import { getEnv } from '@/core/config/env';
import { isApiError } from '@/services/api/errors';
import { errorMessage, useApiMutation } from '@/services/query/useApiMutation';
import { Badge, Button, Card, ConfirmDialog, Screen, Text, useTheme, useToast } from '@/ui';

import { useLogout } from '../../auth/hooks/useAuth';
import { canTestPush, notificationsApi, testPushErrorMessage } from '../../notifications/api';
import { roleLabel } from '../../auth/roles';
import { useCurrentUser } from '../../auth/store/sessionStore';

function Row({ label, value }: { label: string; value: string }) {
  const t = useTheme();
  return (
    <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: t.spacing.md, paddingVertical: t.spacing.xs }}>
      <Text tone="muted">{label}</Text>
      <Text style={{ flexShrink: 1, textAlign: 'right' }}>{value}</Text>
    </View>
  );
}

/** Perfil / usuario actual: datos de `auth/me`, sucursal, módulos habilitados, cambio de sucursal y logout. */
export function ProfileScreen() {
  const t = useTheme();
  const router = useRouter();
  const toast = useToast();
  const user = useCurrentUser();
  const logout = useLogout();
  const [confirm, setConfirm] = useState(false);
  const env = getEnv();
  const testPush = useApiMutation(() => notificationsApi.testPush(), {
    toastErrors: false,
    success: (r) => `Aviso de prueba enviado a ${r.data.queued} ${r.data.queued === 1 ? 'dispositivo' : 'dispositivos'}. Puede tardar unos segundos.`,
  });
  const runTestPush = () =>
    testPush.mutate(undefined, {
      onError: (e) => toast.show(testPushErrorMessage(isApiError(e) ? e.code : undefined, errorMessage(e)), 'danger'),
    });

  const activeModules = Object.entries(user.modules)
    .filter(([, on]) => on)
    .map(([key]) => key);

  return (
    <Screen>
      <Card>
        <Text variant="title">{user.name}</Text>
        <View style={{ flexDirection: 'row', gap: t.spacing.xs }}>
          <Badge label={roleLabel(user.role)} tone="primary" />
          {!user.is_active ? <Badge label="Inactivo" tone="danger" /> : null}
        </View>
        <Row label="Usuario" value={user.username} />
        {user.email ? <Row label="Email" value={user.email} /> : null}
      </Card>

      <Card>
        <Text variant="subtitle">Sucursal</Text>
        <Row label="Operando en" value={user.restaurant_name ?? `#${user.restaurant_id ?? '—'}`} />
        <Row label="Sucursales disponibles" value={String(user.branches.length)} />
        {user.branches.length > 1 ? (
          <Button
            testID="profile-switch-branch"
            label="Cambiar de sucursal"
            icon="swap-horizontal-outline"
            variant="secondary"
            onPress={() => router.push('/switch-branch')}
            fullWidth
          />
        ) : null}
      </Card>

      <Card>
        <Text variant="subtitle">Accesos</Text>
        <Text tone="muted" variant="caption">
          Módulos habilitados en esta sucursal
        </Text>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: t.spacing.xs }}>
          {activeModules.length ? activeModules.map((m) => <Badge key={m} label={m} />) : <Text tone="muted">Ninguno</Text>}
        </View>
        <Row label="Permisos" value={`${user.permissions.length}`} />
      </Card>

      <Card>
        <Text variant="subtitle">App</Text>
        <Row label="Versión" value={`${env.appVersion} (${env.appEnv})`} />
        <Row label="Servidor" value={env.apiUrl.replace(/^https?:\/\//, '')} />
        {canTestPush(user.role) ? (
          <Button
            testID="profile-test-push"
            label="Probar notificaciones"
            icon="notifications-outline"
            variant="secondary"
            onPress={runTestPush}
            loading={testPush.isPending}
            fullWidth
          />
        ) : null}
      </Card>

      <PrivacyLink />
      <Button
        testID="profile-logout"
        label="Cerrar sesión"
        icon="log-out-outline"
        variant="danger"
        onPress={() => setConfirm(true)}
        fullWidth
      />
      <ConfirmDialog
        visible={confirm}
        title="Cerrar sesión"
        message="Vas a tener que volver a ingresar con tu usuario y contraseña."
        confirmLabel="Cerrar sesión"
        destructive
        loading={logout.isPending}
        onCancel={() => setConfirm(false)}
        onConfirm={async () => {
          await logout.mutateAsync();
          setConfirm(false);
          toast.show('Sesión cerrada.', 'info');
        }}
      />
    </Screen>
  );
}
