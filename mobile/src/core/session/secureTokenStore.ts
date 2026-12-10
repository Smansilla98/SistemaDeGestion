import * as SecureStore from 'expo-secure-store';

import type { TokenStore } from './tokenStore';

/**
 * Tokens SOLO en SecureStore (Keychain / Keystore). Nunca en AsyncStorage ni en memoria persistida
 * (ADR-05). Si el almacenamiento seguro falla al guardar, el login falla con un mensaje claro.
 */

const ACCESS_KEY = 'session.access_token';
const REFRESH_KEY = 'session.refresh_token';
/** Claves de la app anterior (v1): se migran una vez para no desloguear a nadie al actualizar. */
const LEGACY_ACCESS_KEY = 'cx_access_token';
const LEGACY_REFRESH_KEY = 'cx_refresh_token';

export class SecureStorageError extends Error {
  constructor() {
    super('No se pudo guardar la sesión de forma segura en este dispositivo.');
    this.name = 'SecureStorageError';
  }
}

async function read(key: string): Promise<string | null> {
  try {
    return await SecureStore.getItemAsync(key);
  } catch {
    return null;
  }
}

async function remove(key: string): Promise<void> {
  try {
    await SecureStore.deleteItemAsync(key);
  } catch {
    // Si no se puede borrar, el servidor rechazará el token igual.
  }
}

/** Store con caché en memoria del access token para no leer Keychain en cada request. */
export function createSecureTokenStore(): TokenStore {
  let access: string | null | undefined;
  let refresh: string | null | undefined;
  let migrated = false;

  async function migrateLegacy(): Promise<void> {
    if (migrated) return;
    migrated = true;
    const [current, legacyAccess, legacyRefresh] = await Promise.all([
      read(REFRESH_KEY),
      read(LEGACY_ACCESS_KEY),
      read(LEGACY_REFRESH_KEY),
    ]);
    if (!current && legacyAccess && legacyRefresh) {
      try {
        await SecureStore.setItemAsync(ACCESS_KEY, legacyAccess);
        await SecureStore.setItemAsync(REFRESH_KEY, legacyRefresh);
      } catch {
        return;
      }
    }
    if (legacyAccess || legacyRefresh) {
      await Promise.all([remove(LEGACY_ACCESS_KEY), remove(LEGACY_REFRESH_KEY)]);
    }
  }

  return {
    async getAccessToken() {
      if (access !== undefined) return access;
      await migrateLegacy();
      access = await read(ACCESS_KEY);
      return access;
    },
    async getRefreshToken() {
      if (refresh !== undefined) return refresh;
      await migrateLegacy();
      refresh = await read(REFRESH_KEY);
      return refresh;
    },
    async setTokens({ accessToken, refreshToken }) {
      try {
        await SecureStore.setItemAsync(ACCESS_KEY, accessToken);
        await SecureStore.setItemAsync(REFRESH_KEY, refreshToken);
      } catch {
        access = null;
        refresh = null;
        throw new SecureStorageError();
      }
      access = accessToken;
      refresh = refreshToken;
    },
    async clear() {
      access = null;
      refresh = null;
      await Promise.all([remove(ACCESS_KEY), remove(REFRESH_KEY)]);
    },
  };
}
