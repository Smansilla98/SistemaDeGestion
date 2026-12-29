import { View } from 'react-native';

import { getEnv } from '@/core/config/env';
import type { SessionEndReason } from '@/services/api/client';
import { Card, Screen, Text, useTheme } from '@/ui';

import { LoginFormView } from '../components/LoginForm';
import { PrivacyLink } from '../components/PrivacyLink';
import { useLogin } from '../hooks/useAuth';
import { useSessionStore } from '../store/sessionStore';

const NOTICES: Record<SessionEndReason, string> = {
  expired: 'Tu sesión venció. Volvé a ingresar.',
  disabled: 'Tu cuenta fue desactivada. Hablá con la administración.',
  invalid_user: 'Tu usuario ya no está activo. Hablá con la administración.',
};

export function LoginScreen() {
  const t = useTheme();
  const { brand } = getEnv();
  const login = useLogin();
  const endReason = useSessionStore((s) => s.endReason);

  return (
    <Screen edges={['top', 'bottom']} maxWidth={480} contentStyle={{ justifyContent: 'center', flexGrow: 1 }}>
      <View style={{ alignItems: 'center', gap: t.spacing.sm, marginBottom: t.spacing.md }}>
        {/* Marca sin assets de otras variantes en el bundle: inicial sobre el color de la marca. */}
        <View
          accessible={false}
          style={{
            width: 80,
            height: 80,
            borderRadius: t.radius.lg,
            backgroundColor: t.colors.primary,
            alignItems: 'center',
            justifyContent: 'center',
          }}
        >
          <Text variant="title" tone="onPrimary" style={{ fontSize: 36 }}>
            {brand.name.charAt(0)}
          </Text>
        </View>
        <Text variant="logo" align="center" style={{ fontSize: 40, lineHeight: 50, color: t.backdrop ? '#ffffff' : t.colors.primary }}>
          {brand.name}
        </Text>
        <Text tone="muted" align="center">
          Ingresá con tu usuario del sistema.
        </Text>
      </View>
      <Card>
        <LoginFormView
          submitting={login.isPending}
          notice={endReason ? NOTICES[endReason] : null}
          onSubmit={async (values) => {
            await login.mutateAsync(values);
          }}
        />
      </Card>
      <PrivacyLink />
    </Screen>
  );
}
