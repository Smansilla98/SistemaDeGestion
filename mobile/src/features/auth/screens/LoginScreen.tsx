import { Image, View } from 'react-native';

import { getEnv } from '@/core/config/env';
import type { SessionEndReason } from '@/services/api/client';
import { Card, Screen, Text, useTheme } from '@/ui';

import { LoginFormView } from '../components/LoginForm';
import { PrivacyLink } from '../components/PrivacyLink';
import { useLogin } from '../hooks/useAuth';
import { useSessionStore } from '../store/sessionStore';

const LOGO = require('../../../../assets/patuka/logo-negro.png') as number;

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
        {/* Logo negro de Patuka sobre papel (esta rama compila solo la variante Patuka). */}
        <Image
          source={LOGO}
          accessibilityRole="image"
          accessibilityLabel={`${brand.name} Espacio Cultural`}
          style={{ width: 200, height: 103 }}
          resizeMode="contain"
        />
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
