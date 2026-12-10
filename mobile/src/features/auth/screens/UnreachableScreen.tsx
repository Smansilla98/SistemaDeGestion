import { useState } from 'react';

import { getEnv } from '@/core/config/env';
import { Button, ErrorState, Screen } from '@/ui';

import { useAuthDeps, useLogout } from '../hooks/useAuth';
import { bootstrapSession } from '../services/authService';

/** Hay sesión guardada pero el servidor no respondió al validarla (sin red o caído). */
export function UnreachableScreen() {
  const deps = useAuthDeps();
  const logout = useLogout();
  const [retrying, setRetrying] = useState(false);
  const host = getEnv().apiUrl.replace(/^https?:\/\//, '');

  return (
    <Screen edges={['top', 'bottom']} maxWidth={480} contentStyle={{ justifyContent: 'center', flexGrow: 1 }}>
      <ErrorState
        title="No pudimos conectar con el servidor"
        message={`Revisá tu conexión. Servidor: ${host}`}
      />
      <Button
        label="Reintentar"
        icon="refresh"
        loading={retrying}
        onPress={async () => {
          setRetrying(true);
          try {
            await bootstrapSession(deps);
          } finally {
            setRetrying(false);
          }
        }}
        fullWidth
      />
      <Button label="Cerrar sesión" variant="ghost" onPress={() => logout.mutate()} loading={logout.isPending} />
    </Screen>
  );
}
