import * as Device from 'expo-device';
import { Platform } from 'react-native';

import { getEnv } from '@/core/config/env';
import { createSecureTokenStore } from '@/core/session/secureTokenStore';
import type { TokenStore } from '@/core/session/tokenStore';

import { type ApiClient, createApiClient, type SessionEndReason } from './client';
import { authEndpoints } from './endpoints/auth';
import { deviceEndpoints } from './endpoints/devices';

/**
 * Instancia única del cliente para la app. Los listeners de sesión los registra la feature de auth
 * (así `services/` no depende de `features/`).
 */

type SessionListeners = {
  onSessionEnded?: (reason: SessionEndReason) => void;
  onRefreshed?: (payload: unknown) => void;
};

const listeners: SessionListeners = {};
let client: ApiClient | null = null;
let tokenStore: TokenStore | null = null;

export function setSessionListeners(next: SessionListeners): void {
  listeners.onSessionEnded = next.onSessionEnded;
  listeners.onRefreshed = next.onRefreshed;
}

export function getTokenStore(): TokenStore {
  if (!tokenStore) tokenStore = createSecureTokenStore();
  return tokenStore;
}

function deviceName(): string {
  const model = Device.modelName ?? Device.deviceName ?? 'dispositivo';
  return `${Platform.OS} ${model}`.slice(0, 120);
}

export function getApiClient(): ApiClient {
  if (!client) {
    client = createApiClient({
      baseUrl: getEnv().apiUrl,
      tokenStore: getTokenStore(),
      deviceName: deviceName(),
      onSessionEnded: (reason) => listeners.onSessionEnded?.(reason),
      onRefreshed: (payload) => listeners.onRefreshed?.(payload),
    });
  }
  return client;
}

/** Endpoints agrupados por dominio. */
export const api = {
  get auth() {
    return authEndpoints(getApiClient());
  },
  get devices() {
    return deviceEndpoints(getApiClient());
  },
};
