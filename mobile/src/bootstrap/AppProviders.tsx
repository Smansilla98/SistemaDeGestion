import { focusManager } from '@tanstack/react-query';
import { PersistQueryClientProvider } from '@tanstack/react-query-persist-client';
import { type ReactNode, useEffect } from 'react';
import { AppState, type AppStateStatus } from 'react-native';
import { SafeAreaProvider } from 'react-native-safe-area-context';

import { getEnv } from '@/core/config/env';
import { startOfflineSync } from '@/features/offline/offlineQueue';
import { startNetworkListener } from '@/services/offline/network';
import { PERSIST_MAX_AGE, queryPersister, shouldPersistQuery } from '@/services/query/persist';
import { queryClient } from '@/services/query/queryClient';
import { ThemeProvider, ToastProvider } from '@/ui';
import { useAppFonts } from '@/ui/theme/fonts';

/** TanStack Query: "foco" = app en primer plano (pausa los refetch en background). */
function useAppStateFocus() {
  useEffect(() => {
    const sub = AppState.addEventListener('change', (status: AppStateStatus) => {
      focusManager.setFocused(status === 'active');
    });
    return () => sub.remove();
  }, []);
}

/** Red del sistema → TanStack Query, y envío de la cola offline al recuperar la red. */
function useNetworkAndOfflineSync() {
  useEffect(() => {
    const stopNet = startNetworkListener();
    const stopSync = startOfflineSync(queryClient);
    return () => {
      stopNet();
      stopSync();
    };
  }, []);
}

export function AppProviders({ children }: { children: ReactNode }) {
  useAppStateFocus();
  useNetworkAndOfflineSync();
  const { brand, variant, appVersion } = getEnv();
  const fonts = useAppFonts();
  // El splash nativo sigue visible mientras cargan las fuentes (evita el salto de tipografía).
  if (!fonts.ready) return null;
  return (
    <SafeAreaProvider>
      <PersistQueryClientProvider
        client={queryClient}
        persistOptions={{ persister: queryPersister, maxAge: PERSIST_MAX_AGE, buster: `${variant}-${appVersion}`, dehydrateOptions: { shouldDehydrateQuery: shouldPersistQuery } }}
      >
        <ThemeProvider brandColors={brand.colors} scheme={brand.appearance === 'light' ? 'light' : undefined} customFonts={fonts.loaded}>
          <ToastProvider>{children}</ToastProvider>
        </ThemeProvider>
      </PersistQueryClientProvider>
    </SafeAreaProvider>
  );
}
