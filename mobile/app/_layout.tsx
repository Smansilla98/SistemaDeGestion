import { Lato_400Regular, Lato_700Bold, useFonts } from '@expo-google-fonts/lato';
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
import { useTheme } from '@/ui';

void SplashScreen.preventAutoHideAsync().catch(() => undefined);
configureNotificationHandler();

function RootNavigator() {
  const t = useTheme();
  const status = useSessionStore((s) => s.status);
  useSessionBootstrap();
  const update = useUpdateRequired();
  // Lato (tipografía de marca). Si falla la carga se sigue con la del sistema.
  const [fontsLoaded, fontError] = useFonts({ Lato_400Regular, Lato_700Bold });
  const fontsReady = fontsLoaded || !!fontError;

  useEffect(() => {
    if (status !== 'booting' && fontsReady) void SplashScreen.hideAsync().catch(() => undefined);
  }, [status, fontsReady]);

  if (update.required) return <UpdateRequiredScreen min={update.min} />;

  return (
    <>
      <StatusBar style={t.scheme === 'dark' ? 'light' : 'dark'} />
      <Stack
        screenOptions={{
          headerStyle: { backgroundColor: t.colors.surface },
          headerTintColor: t.colors.text,
          headerTitleStyle: { fontFamily: t.fontFamily.bold },
          contentStyle: { backgroundColor: t.colors.background },
          headerBackButtonDisplayMode: 'minimal',
        }}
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
