import { Stack, useRouter, useSegments } from 'expo-router';
import type { Href } from 'expo-router';
import { useEffect } from 'react';
import { ActivityIndicator, StatusBar, Text, View } from 'react-native';
import { GestureHandlerRootView } from 'react-native-gesture-handler';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import * as SplashScreen from 'expo-splash-screen';
import { AuthProvider, useAuth } from '../src/auth/AuthContext';
import { homeHrefForRole } from '../src/auth/permissions';
import { colors, font, gradients } from '../src/theme';
import { AppTopbar } from '../src/ui/AppTopbar';
import { useOutfitFonts } from '../src/ui/fonts';
import { MosaicBackground, LinearGradientFallback } from '../src/ui/gradient';

SplashScreen.preventAutoHideAsync().catch(() => {});

const stackHeader = {
  headerShown: true,
  headerStyle: { backgroundColor: colors.teal900 },
  headerTintColor: '#fff',
  headerTitleStyle: { fontFamily: font.semibold },
};

function AuthGate({ children }: { children: React.ReactNode }) {
  const { user, loading } = useAuth();
  const segments = useSegments();
  const router = useRouter();
  const fontsReady = useOutfitFonts();

  useEffect(() => {
    if (loading || !fontsReady) return;
    SplashScreen.hideAsync().catch(() => {});
    const inAuth = segments[0] === 'login';
    const inBranch = (segments[0] as string) === 'branch';
    if (!user) {
      if (!inAuth) router.replace('/login');
      return;
    }
    // Quien opera más de una sucursal elige antes de entrar a cualquier pantalla.
    if (user.requires_branch_selection) {
      if (!inBranch) router.replace('/branch' as Href);
      return;
    }
    if (inAuth) router.replace(homeHrefForRole(user));
  }, [user, loading, fontsReady, segments, router]);

  if (loading || !fontsReady) {
    return (
      <LinearGradientFallback
        colors={gradients.mosaic}
        style={{ flex: 1, justifyContent: 'center', alignItems: 'center', gap: 12 }}
      >
        <View
          style={{
            width: 48,
            height: 48,
            borderRadius: 12,
            backgroundColor: colors.teal500,
            alignItems: 'center',
            justifyContent: 'center',
          }}
        >
          <Text style={{ color: '#fff', fontSize: 20, fontWeight: '800' }}>C</Text>
        </View>
        <Text style={{ color: '#fff', fontSize: 28, fontWeight: '800', letterSpacing: -0.5 }}>
          Conurbania
        </Text>
        <ActivityIndicator color="#fff" size="large" />
        <Text style={{ color: colors.teal200, fontSize: 13 }}>Cargando…</Text>
      </LinearGradientFallback>
    );
  }

  return <>{children}</>;
}

function Shell({ children }: { children: React.ReactNode }) {
  const { user } = useAuth();
  const segments = useSegments();
  const onLogin = segments[0] === 'login' || (segments[0] as string) === 'branch';

  return (
    <MosaicBackground>
      {user && !onLogin ? <AppTopbar /> : null}
      <View style={{ flex: 1 }}>{children}</View>
    </MosaicBackground>
  );
}

export default function RootLayout() {
  return (
    <GestureHandlerRootView style={{ flex: 1 }}>
      <SafeAreaProvider>
        <StatusBar barStyle="dark-content" backgroundColor={colors.white} />
        <AuthProvider>
          <AuthGate>
            <Shell>
              <Stack
                screenOptions={{
                  headerShown: false,
                  headerTitleStyle: { fontFamily: font.bold },
                  contentStyle: { backgroundColor: 'transparent' },
                }}
              >
                <Stack.Screen name="login" />
                <Stack.Screen name="branch" />
                <Stack.Screen name="stock/reset" />
                <Stack.Screen name="(tabs)" />
                <Stack.Screen name="order/[id]" options={{ ...stackHeader, title: 'Pedido' }} />
                <Stack.Screen name="table/[id]" options={{ ...stackHeader, title: 'Mesa' }} />
                <Stack.Screen name="tables/map" />
                <Stack.Screen name="tables/edit" />
                <Stack.Screen name="tables/reserve" />
                <Stack.Screen name="cash/[id]" options={{ ...stackHeader, title: 'Sesión de caja' }} />
                <Stack.Screen name="workshop/[id]" />
                <Stack.Screen name="workshop/attendance" />
                <Stack.Screen name="workshop/enrollments" />
                <Stack.Screen name="workshop/evaluations" />
                <Stack.Screen name="forms/index" />
                <Stack.Screen name="forms/new" />
                <Stack.Screen name="forms/[id]" />
                <Stack.Screen name="quick-sale" />
                <Stack.Screen name="radio/index" />
                <Stack.Screen name="products/index" />
                <Stack.Screen name="products/new" />
                <Stack.Screen name="products/[id]" />
                <Stack.Screen name="users/index" />
                <Stack.Screen name="users/new" />
                <Stack.Screen name="users/[id]" />
                <Stack.Screen name="admin/index" />
                <Stack.Screen name="admin/categories" />
                <Stack.Screen name="admin/sectors" />
                <Stack.Screen name="admin/discounts" />
                <Stack.Screen name="admin/clients" />
                <Stack.Screen name="admin/reports" />
                <Stack.Screen name="admin/events" />
                <Stack.Screen name="admin/recurring" />
                <Stack.Screen name="admin/expenses" />
                <Stack.Screen name="admin/notifications" />
                <Stack.Screen name="admin/permissions" />
              </Stack>
            </Shell>
          </AuthGate>
        </AuthProvider>
      </SafeAreaProvider>
    </GestureHandlerRootView>
  );
}
