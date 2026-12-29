import * as Device from 'expo-device';
import * as Notifications from 'expo-notifications';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

import { getEnv } from '@/core/config/env';
import { api } from '@/services/api/instance';

/**
 * Registro de push con `POST /devices` (contrato: token ≤512, platform ios|android|web, app_version ≤32).
 * Es best effort: en emuladores, Expo Go en Android (sin push remoto desde SDK 53) o sin projectId EAS
 * no se registra y la app sigue funcionando.
 */

const TOKEN_KEY = 'push.expo_token';

export type PushRegistration = { status: 'registered'; token: string } | { status: 'skipped'; reason: string };

export function configureNotificationHandler(): void {
  Notifications.setNotificationHandler({
    handleNotification: async () => ({
      shouldPlaySound: true,
      shouldSetBadge: false,
      shouldShowBanner: true,
      shouldShowList: true,
    }),
  });
}

export async function registerPushDevice(): Promise<PushRegistration> {
  if (!Device.isDevice) return { status: 'skipped', reason: 'emulador' };
  const { easProjectId, appVersion } = getEnv();
  if (!easProjectId) return { status: 'skipped', reason: 'sin projectId EAS' };

  try {
    if (Platform.OS === 'android') {
      await Notifications.setNotificationChannelAsync('default', {
        name: 'Avisos',
        importance: Notifications.AndroidImportance.HIGH,
      });
    }
    const current = await Notifications.getPermissionsAsync();
    const status = current.granted ? 'granted' : (await Notifications.requestPermissionsAsync()).status;
    if (status !== 'granted') return { status: 'skipped', reason: 'permiso denegado' };

    const { data: token } = await Notifications.getExpoPushTokenAsync({ projectId: easProjectId });
    const platform = Platform.OS === 'ios' ? 'ios' : Platform.OS === 'android' ? 'android' : 'web';
    await api.devices.register(token, platform, appVersion);
    await SecureStore.setItemAsync(TOKEN_KEY, token).catch(() => undefined);
    return { status: 'registered', token };
  } catch (error) {
    return { status: 'skipped', reason: error instanceof Error ? error.message : 'error' };
  }
}

/** Se llama al cerrar sesión, antes de revocar tokens (necesita Bearer). */
export async function unregisterPushDevice(): Promise<void> {
  const token = await SecureStore.getItemAsync(TOKEN_KEY).catch(() => null);
  if (!token) return;
  try {
    await api.devices.unregister(token);
  } catch {
    // Sin red el servidor sigue teniendo el token: se invalida en el teléfono para que no lleguen avisos ajenos.
    await Notifications.unregisterForNotificationsAsync().catch(() => undefined);
  } finally {
    await SecureStore.deleteItemAsync(TOKEN_KEY).catch(() => undefined);
  }
}
