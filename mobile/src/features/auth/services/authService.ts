import type { QueryClient } from '@tanstack/react-query';

import type { TokenStore } from '@/core/session/tokenStore';
import type { authEndpoints } from '@/services/api/endpoints/auth';
import { isApiError } from '@/services/api/errors';

import { type AuthPayload, authPayloadSchema, type SessionUser } from '../schemas/auth';
import { useSessionStore } from '../store/sessionStore';

/**
 * Casos de uso de sesión. Reciben sus dependencias (para testear sin red ni SecureStore).
 */
export type AuthDeps = {
  auth: ReturnType<typeof authEndpoints>;
  tokenStore: TokenStore;
  queryClient: QueryClient;
  /** Desregistra el push del dispositivo (best effort, antes de revocar tokens). */
  unregisterPush?: () => Promise<void>;
  /** Olvida los ETag del cliente HTTP (las respuestas guardadas son de otra sesión o sucursal). */
  clearHttpCache?: () => void;
};

function resetCaches(deps: AuthDeps): void {
  deps.queryClient.clear();
  deps.clearHttpCache?.();
}

async function applyAuthPayload(deps: AuthDeps, payload: AuthPayload): Promise<SessionUser> {
  await deps.tokenStore.setTokens({ accessToken: payload.access_token, refreshToken: payload.refresh_token });
  useSessionStore.getState().setUser(payload.user);
  return payload.user;
}

export async function login(deps: AuthDeps, username: string, password: string): Promise<SessionUser> {
  const { data } = await deps.auth.login(username.trim(), password);
  resetCaches(deps);
  return applyAuthPayload(deps, data);
}

/**
 * Arranque: si hay tokens guardados, valida con /auth/me (el cliente renueva el access token si hace falta).
 * Sin red se mantiene la sesión guardada pero sin usuario: se reintenta.
 */
export async function bootstrapSession(deps: AuthDeps): Promise<'signedOut' | 'restored' | 'offline'> {
  const [access, refresh] = await Promise.all([deps.tokenStore.getAccessToken(), deps.tokenStore.getRefreshToken()]);
  if (!access && !refresh) {
    useSessionStore.getState().signOut();
    return 'signedOut';
  }
  try {
    const { data } = await deps.auth.me();
    useSessionStore.getState().setUser(data);
    return 'restored';
  } catch (error) {
    if (isApiError(error) && error.isTransient) {
      useSessionStore.getState().setStatus('unreachable');
      return 'offline';
    }
    await deps.tokenStore.clear();
    useSessionStore.getState().signOut(isApiError(error) && error.kind === 'unauthorized' ? 'expired' : null);
    return 'signedOut';
  }
}

/** Elige o cambia la sucursal: el servidor devuelve tokens nuevos atados a ella. */
export async function selectBranch(deps: AuthDeps, restaurantId: number): Promise<SessionUser> {
  const refreshToken = await deps.tokenStore.getRefreshToken();
  const { data } = await deps.auth.selectBranch(restaurantId, refreshToken);
  // Todo lo cacheado es de la sucursal anterior.
  resetCaches(deps);
  return applyAuthPayload(deps, data);
}

/** Cierra sesión: el cierre local nunca falla aunque no haya red. */
export async function logout(deps: AuthDeps): Promise<void> {
  try {
    await deps.unregisterPush?.();
  } catch {
    // best effort
  }
  const refreshToken = await deps.tokenStore.getRefreshToken();
  try {
    await deps.auth.logout(refreshToken);
  } catch {
    // Sin red o token ya revocado: igual se cierra localmente.
  }
  await deps.tokenStore.clear();
  resetCaches(deps);
  useSessionStore.getState().signOut();
}

/** Payload de un refresh exitoso: actualiza el usuario (permisos/módulos pueden haber cambiado). */
export function handleRefreshedPayload(payload: unknown): void {
  const parsed = authPayloadSchema.safeParse(payload);
  if (parsed.success) useSessionStore.getState().setUser(parsed.data.user);
}
