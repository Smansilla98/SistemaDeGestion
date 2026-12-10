import { useEffect, useRef } from 'react';

import { createAuthDeps } from '@/features/auth/hooks/useAuth';
import { bootstrapSession, handleRefreshedPayload } from '@/features/auth/services/authService';
import { useSessionStore } from '@/features/auth/store/sessionStore';
import { setSessionListeners } from '@/services/api/instance';
import { queryClient } from '@/services/query/queryClient';

/**
 * Conecta el cliente HTTP con el estado de sesión y restaura la sesión guardada al abrir la app.
 */
export function useSessionBootstrap(): void {
  const started = useRef(false);

  useEffect(() => {
    setSessionListeners({
      onSessionEnded: (reason) => {
        queryClient.clear();
        useSessionStore.getState().signOut(reason);
      },
      onRefreshed: handleRefreshedPayload,
    });
  }, []);

  useEffect(() => {
    if (started.current) return;
    started.current = true;
    void bootstrapSession(createAuthDeps());
  }, []);
}
