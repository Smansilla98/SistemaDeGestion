import { focusManager, onlineManager, QueryClientProvider } from '@tanstack/react-query';
import { type ReactNode, useEffect } from 'react';
import { AppState, type AppStateStatus } from 'react-native';
import { SafeAreaProvider } from 'react-native-safe-area-context';

import { getEnv } from '@/core/config/env';
import { queryClient } from '@/services/query/queryClient';
import { ThemeProvider, ToastProvider } from '@/ui';

/** TanStack Query: "foco" = app en primer plano (pausa los refetch en background). */
function useAppStateFocus() {
  useEffect(() => {
    const sub = AppState.addEventListener('change', (status: AppStateStatus) => {
      focusManager.setFocused(status === 'active');
    });
    return () => sub.remove();
  }, []);
}

// Sin listener de red nativo (expo-network no hace falta en E2): se asume online y los errores de red
// se manejan por reintento. La cola offline llega en la Etapa 9.
onlineManager.setOnline(true);

export function AppProviders({ children }: { children: ReactNode }) {
  useAppStateFocus();
  const { brand } = getEnv();
  return (
    <SafeAreaProvider>
      <QueryClientProvider client={queryClient}>
        <ThemeProvider brandColors={brand.colors}>
          <ToastProvider>{children}</ToastProvider>
        </ThemeProvider>
      </QueryClientProvider>
    </SafeAreaProvider>
  );
}
