/**
 * Pruebas de las funciones de API de la app contra un backend real (no corre en Jest).
 * Uso: API_URL=http://127.0.0.1:8799/api npx tsx scripts/e2e/<archivo>.ts
 */
import { createApiClient } from '@/services/api/client';
import { authEndpoints } from '@/services/api/endpoints/auth';
import { __setHttpClient } from '@/services/api/http';
import { createMemoryTokenStore } from '@/core/session/tokenStore';
import { isApiError } from '@/services/api/errors';

(globalThis as { __DEV__?: boolean }).__DEV__ = true;

export const store = createMemoryTokenStore();
export const client = createApiClient({ baseUrl: process.env.API_URL!, tokenStore: store, deviceName: 'e2e' });
__setHttpClient(client);
export const auth = authEndpoints(client);

let failures = 0;
export function ok(name: string, cond: boolean, detail = ''): void {
  if (!cond) failures += 1;
  console.log(`${cond ? 'OK  ' : 'FAIL'} ${name}${detail ? ` — ${detail}` : ''}`);
}
export async function expectError(name: string, fn: () => Promise<unknown>, code: string): Promise<void> {
  try {
    await fn();
    ok(name, false, 'no falló');
  } catch (e) {
    ok(name, isApiError(e) && e.code === code, isApiError(e) ? `${e.status} ${e.code} "${e.message}"` : String(e));
  }
}
export async function loginAs(username: string, password: string) {
  const { data } = await auth.login(username, password);
  await store.setTokens({ accessToken: data.access_token, refreshToken: data.refresh_token });
  return data.user;
}
/** Clave tipo ULID sin expo-crypto (Node). */
export function ulid(): string {
  const A = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
  let out = Date.now().toString(32).toUpperCase().padStart(10, '0');
  for (let i = 0; i < 16; i += 1) out += A[Math.floor(Math.random() * 32)];
  return out.slice(0, 26);
}

export function done(): void {
  console.log(failures ? `${failures} FALLAS` : 'TODO OK');
  if (failures) process.exitCode = 1;
}
