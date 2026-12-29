import { View } from 'react-native';

import { getEnv } from '@/core/config/env';
import type { SessionEndReason } from '@/services/api/client';
import { BrandEmblem, BrandWordmark } from '@/features/navigation/BrandLogo';
import { Card, Screen, useTheme } from '@/ui';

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
      <View style={{ alignItems: 'center', marginBottom: t.spacing.md }}>
        {brand.id === 'conurbania' ? <BrandEmblem size={220} color={t.backdrop ? '#ffffff' : t.colors.primary} /> : <BrandWordmark height={60} color={t.colors.text} />}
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
