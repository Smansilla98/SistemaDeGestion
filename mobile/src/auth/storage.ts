import * as SecureStore from 'expo-secure-store';

const ACCESS = 'cx_access_token';
const REFRESH = 'cx_refresh_token';

/**
 * Los tokens viven solo en SecureStore (Keystore/Keychain). Nunca se guardan en texto plano:
 * si el almacenamiento seguro falla, la sesión no se guarda y el usuario ve el error.
 */
async function getItem(key: string): Promise<string | null> {
  try {
    return await SecureStore.getItemAsync(key);
  } catch {
    return null; // sin acceso al almacenamiento seguro: se pide volver a iniciar sesión
  }
}

async function setItem(key: string, value: string): Promise<void> {
  try {
    await SecureStore.setItemAsync(key, value);
  } catch {
    throw new Error('No se pudo guardar la sesión de forma segura en este dispositivo.');
  }
}

async function deleteItem(key: string): Promise<void> {
  try {
    await SecureStore.deleteItemAsync(key);
  } catch {
    // Si no se puede borrar, la próxima lectura devuelve null o un token que el servidor rechaza.
  }
}

export async function getAccessToken(): Promise<string | null> {
  return getItem(ACCESS);
}

export async function getRefreshToken(): Promise<string | null> {
  return getItem(REFRESH);
}

export async function setTokens(access: string, refresh: string): Promise<void> {
  await setItem(ACCESS, access);
  await setItem(REFRESH, refresh);
}

export async function clearTokens(): Promise<void> {
  await deleteItem(ACCESS);
  await deleteItem(REFRESH);
}
