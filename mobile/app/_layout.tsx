import { Stack } from 'expo-router';
import * as SplashScreen from 'expo-splash-screen';
import { StatusBar } from 'expo-status-bar';
import { useEffect } from 'react';

import { AppProviders } from '@/bootstrap/AppProviders';
import { useSessionBootstrap } from '@/bootstrap/useSessionBootstrap';
import { useSessionStore } from '@/features/auth/store/sessionStore';
import { configureNotificationHandler } from '@/features/notifications/push';
import { UpdateRequiredScreen } from '@/features/update/UpdateRequiredScreen';
import { useUpdateRequired } from '@/features/update/minVersion';
import { Backdrop, useTheme } from '@/ui';

void SplashScreen.preventAutoHideAsync().catch(() => undefined);
configureNotificationHandler();

function RootNavigator() {
  const t = useTheme();
  const status = useSessionStore((s) => s.status);
  useSessionBootstrap();
  const update = useUpdateRequired();

  useEffect(() => {
    if (status !== 'booting') void SplashScreen.hideAsync().catch(() => undefined);
  }, [status]);

  if (update.required) {
    return (
      <Backdrop>
        <UpdateRequiredScreen min={update.min} />
      </Backdrop>
    );
  }

  return (
    <>
      {/* Con degradé, arriba siempre hay teal oscuro: íconos claros. */}
      <StatusBar style={t.scheme === 'dark' || t.backdrop ? 'light' : 'dark'} />
      <Stack
        screenLayout={({ children }) => <Backdrop>{children}</Backdrop>}
      >
        {/* Mientras arranca se muestra el splash nativo sobre login. */}
        <Stack.Protected guard={status === 'signedOut' || status === 'booting'}>
          <Stack.Screen name="login" options={{ headerShown: false }} />
        </Stack.Protected>
        <Stack.Protected guard={status === 'unreachable'}>
          <Stack.Screen name="unreachable" options={{ headerShown: false }} />
        </Stack.Protected>
        <Stack.Protected guard={status === 'needsBranch'}>
          <Stack.Screen name="select-branch" options={{ headerShown: false }} />
        </Stack.Protected>
        <Stack.Protected guard={status === 'signedIn'}>
          <Stack.Screen name="(app)" options={{ headerShown: false }} />
        </Stack.Protected>
      </Stack>
    </>
  );
}

export default function RootLayout() {
  return (
    <AppProviders>
      <RootNavigator />
    </AppProviders>
  );
}
