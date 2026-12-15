import { createMemoryTokenStore } from '@/core/session/tokenStore';
import { createApiClient } from '@/services/api/client';
import { __setHttpClient } from '@/services/api/http';

import { jsonResponse, makeJwt } from './helpers';

export type FakeCall = { url: string; method: string; path: string; query: Record<string, string>; headers: Record<string, string>; body: unknown };
type Handler = (call: FakeCall) => { status?: number; body: unknown; headers?: Record<string, string> };

/**
 * Servidor falso para probar los clientes de cada feature (`http.*`) sin red: rutea por "MÉTODO /path",
 * registra las llamadas (cuerpo, query y headers) y conecta el cliente único con `__setHttpClient`.
 */
export function installFakeApi(routes: Record<string, Handler>) {
  const calls: FakeCall[] = [];
  const fetchImpl = (async (input: RequestInfo | URL, init?: RequestInit) => {
    const u = new URL(String(input));
    const call: FakeCall = {
      url: u.toString(),
      method: init?.method ?? 'GET',
      path: u.pathname.replace(/^\/api/, ''),
      query: Object.fromEntries(u.searchParams.entries()),
      headers: (init?.headers ?? {}) as Record<string, string>,
      body: init?.body ? JSON.parse(String(init.body)) : undefined,
    };
    calls.push(call);
    const handler = routes[`${call.method} ${call.path}`];
    if (!handler) return jsonResponse({ status: 404, body: { success: false, message: 'Ruta no encontrada', code: 'NOT_FOUND' } });
    return jsonResponse(handler(call));
  }) as typeof fetch;
  const client = createApiClient({
    baseUrl: 'http://api.test/api',
    tokenStore: createMemoryTokenStore({ accessToken: makeJwt(3600), refreshToken: 'refresh-token-de-prueba-000000000000' }),
    fetchImpl,
  });
  __setHttpClient(client);
  return { calls, restore: () => __setHttpClient(null) };
}
