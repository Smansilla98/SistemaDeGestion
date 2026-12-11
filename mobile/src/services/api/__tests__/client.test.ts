import { z } from 'zod';

import { createMemoryTokenStore } from '@/core/session/tokenStore';
import { userSchema } from '@/features/auth/schemas/auth';
import { fixture, jsonResponse, makeJwt } from '@/test/helpers';

import { buildUrl, createApiClient } from '../client';
import { isApiError } from '../errors';

type Call = { url: string; method: string; headers: Record<string, string>; body: unknown };

/** Servidor falso: rutea por path y registra las llamadas. */
function fakeServer(routes: Record<string, (call: Call) => Response | Promise<Response>>) {
  const calls: Call[] = [];
  const fetchImpl = jest.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
    const url = String(input);
    const call: Call = {
      url,
      method: init?.method ?? 'GET',
      headers: (init?.headers ?? {}) as Record<string, string>,
      body: init?.body ? JSON.parse(String(init.body)) : undefined,
    };
    calls.push(call);
    const path = new URL(url).pathname.replace(/^\/api/, '');
    const handler = routes[`${call.method} ${path}`];
    if (!handler) return jsonResponse({ status: 404, body: { success: false, message: 'Ruta no encontrada', code: 'NOT_FOUND' } });
    return handler(call);
  }) as unknown as typeof fetch;
  return { fetchImpl, calls };
}

const meFixture = fixture<{ data: unknown }>('me_admin_200');
const refreshFixture = fixture<{ data: Record<string, unknown> }>('refresh_200');
const BASE = 'http://api.test/api';

function refreshResponse(access: string) {
  return jsonResponse({ body: { ...refreshFixture, data: { ...refreshFixture.data, access_token: access, refresh_token: 'nuevo-refresh-token-0000000000000000000000' } } });
}

describe('buildUrl', () => {
  it('arma query string y omite vacíos', () => {
    expect(buildUrl(BASE, '/tables', { sector_id: 2, sort: undefined, all: true, q: '' })).toBe('http://api.test/api/tables?sector_id=2&all=1');
  });
});

describe('createApiClient', () => {
  it('desenvuelve el sobre y parsea con Zod (fixture real de /auth/me)', async () => {
    const valid = makeJwt(3600);
    const { fetchImpl, calls } = fakeServer({ 'GET /auth/me': () => jsonResponse({ body: meFixture }) });
    const api = createApiClient({ baseUrl: BASE, tokenStore: createMemoryTokenStore({ accessToken: valid, refreshToken: 'r'.repeat(64) }), fetchImpl, deviceName: 'android test' });
    const res = await api.request('/auth/me', { schema: userSchema });
    expect(res.data.username).toBe('admin');
    expect(res.data.branches).toHaveLength(2);
    expect(calls[0]!.headers.Authorization).toBe(`Bearer ${valid}`);
    expect(calls[0]!.headers['X-Device-Name']).toBe('android test');
    expect(calls[0]!.headers.Accept).toBe('application/json');
    expect(calls[0]!.headers['X-Api-Format']).toBe('2');
  });

  it('GET condicional: manda If-None-Match y ante 304 devuelve los datos anteriores', async () => {
    let n = 0;
    const { fetchImpl, calls } = fakeServer({
      'GET /auth/me': () => {
        n += 1;
        return n === 1
          ? jsonResponse({ body: meFixture, headers: { ETag: '"abc"' } })
          : new Response(null, { status: 304, headers: { ETag: '"abc"' } });
      },
    });
    const api = createApiClient({ baseUrl: BASE, tokenStore: createMemoryTokenStore({ accessToken: makeJwt(3600) }), fetchImpl });
    const first = await api.request('/auth/me', { schema: userSchema, conditional: true });
    const second = await api.request('/auth/me', { schema: userSchema, conditional: true });
    expect(calls[0]!.headers['If-None-Match']).toBeUndefined();
    expect(calls[1]!.headers['If-None-Match']).toBe('"abc"');
    expect(first.notModified).toBe(false);
    expect(second.notModified).toBe(true);
    expect(second.data).toBe(first.data);

    api.clearConditionalCache();
    await api.request('/auth/me', { schema: userSchema, conditional: true }).catch(() => undefined);
    expect(calls[2]!.headers['If-None-Match']).toBeUndefined();
  });

  it('sin conditional no se manda If-None-Match aunque haya ETag', async () => {
    const { fetchImpl, calls } = fakeServer({ 'GET /auth/me': () => jsonResponse({ body: meFixture, headers: { ETag: '"abc"' } }) });
    const api = createApiClient({ baseUrl: BASE, tokenStore: createMemoryTokenStore({ accessToken: makeJwt(3600) }), fetchImpl });
    await api.request('/auth/me', { schema: userSchema });
    await api.request('/auth/me', { schema: userSchema });
    expect(calls[1]!.headers['If-None-Match']).toBeUndefined();
  });

  it('refresh single-flight: 10 requests concurrentes que reciben 401 disparan UN solo refresh', async () => {
    const stale = makeJwt(3600); // el servidor lo rechaza aunque no esté vencido (p. ej. revocado)
    const fresh = makeJwt(3600) + 'x';
    let refreshCount = 0;
    const { fetchImpl, calls } = fakeServer({
      'GET /auth/me': (c) =>
        c.headers.Authorization === `Bearer ${fresh}`
          ? jsonResponse({ body: meFixture })
          : jsonResponse({ status: 401, body: { success: false, message: 'Token inválido o expirado', code: 'INVALID_TOKEN' } }),
      'POST /auth/refresh': async () => {
        refreshCount += 1;
        await new Promise((r) => setTimeout(r, 20));
        return refreshResponse(fresh);
      },
    });
    const store = createMemoryTokenStore({ accessToken: stale, refreshToken: 'viejo-refresh-000000000000000000000000' });
    const onRefreshed = jest.fn();
    const api = createApiClient({ baseUrl: BASE, tokenStore: store, fetchImpl, onRefreshed });

    const results = await Promise.all(Array.from({ length: 10 }, () => api.request('/auth/me', { schema: userSchema })));

    expect(refreshCount).toBe(1);
    expect(results.every((r) => r.data.id === 1)).toBe(true);
    expect(await store.getAccessToken()).toBe(fresh);
    expect(onRefreshed).toHaveBeenCalledTimes(1);
    expect(calls.filter((c) => c.url.endsWith('/auth/refresh'))[0]!.body).toEqual({ refresh_token: 'viejo-refresh-000000000000000000000000' });
  });

  it('refresh proactivo: con el access token vencido, N requests hacen un solo refresh antes de llamar', async () => {
    const expired = makeJwt(-10);
    const fresh = makeJwt(3600);
    let refreshCount = 0;
    const { fetchImpl, calls } = fakeServer({
      'GET /auth/me': () => jsonResponse({ body: meFixture }),
      'POST /auth/refresh': () => {
        refreshCount += 1;
        return refreshResponse(fresh);
      },
    });
    const api = createApiClient({ baseUrl: BASE, tokenStore: createMemoryTokenStore({ accessToken: expired, refreshToken: 'r'.repeat(40) }), fetchImpl });
    await Promise.all(Array.from({ length: 5 }, () => api.request('/auth/me', { schema: userSchema })));
    expect(refreshCount).toBe(1);
    // Ninguna request salió con el token vencido.
    expect(calls.filter((c) => c.url.endsWith('/auth/me')).every((c) => c.headers.Authorization === `Bearer ${fresh}`)).toBe(true);
  });

  it('refresh rechazado (INVALID_REFRESH real) → borra tokens y avisa fin de sesión', async () => {
    const { fetchImpl } = fakeServer({
      'GET /auth/me': () => jsonResponse({ status: 401, body: fixture('me_invalid_token_401') }),
      'POST /auth/refresh': () => jsonResponse({ status: 401, body: fixture('refresh_reuse_401') }),
    });
    const store = createMemoryTokenStore({ accessToken: makeJwt(3600), refreshToken: 'r'.repeat(40) });
    const onSessionEnded = jest.fn();
    const api = createApiClient({ baseUrl: BASE, tokenStore: store, fetchImpl, onSessionEnded });
    await expect(api.request('/auth/me', { schema: userSchema })).rejects.toMatchObject({ kind: 'unauthorized' });
    expect(onSessionEnded).toHaveBeenCalledWith('expired');
    expect(await store.getRefreshToken()).toBeNull();
  });

  it('refresh con 5xx NO cierra la sesión (error transitorio)', async () => {
    const { fetchImpl } = fakeServer({
      'GET /auth/me': () => jsonResponse({ status: 401, body: { success: false, code: 'INVALID_TOKEN', message: 'x' } }),
      'POST /auth/refresh': () => jsonResponse({ status: 503, body: { success: false, message: 'Mantenimiento' } }),
    });
    const store = createMemoryTokenStore({ accessToken: makeJwt(3600), refreshToken: 'r'.repeat(40) });
    const onSessionEnded = jest.fn();
    const api = createApiClient({ baseUrl: BASE, tokenStore: store, fetchImpl, onSessionEnded });
    const err = await api.request('/auth/me', { schema: userSchema }).catch((e: unknown) => e);
    expect(isApiError(err) && err.kind).toBe('server');
    expect(onSessionEnded).not.toHaveBeenCalled();
    expect(await store.getRefreshToken()).toBe('r'.repeat(40));
  });

  it('401 USER_INVALID termina la sesión sin intentar refresh', async () => {
    const { fetchImpl, calls } = fakeServer({
      'GET /auth/me': () => jsonResponse({ status: 401, body: { success: false, message: 'Usuario inválido', code: 'USER_INVALID' } }),
    });
    const onSessionEnded = jest.fn();
    const api = createApiClient({ baseUrl: BASE, tokenStore: createMemoryTokenStore({ accessToken: makeJwt(3600), refreshToken: 'r'.repeat(40) }), fetchImpl, onSessionEnded });
    await expect(api.request('/auth/me', { schema: userSchema })).rejects.toMatchObject({ code: 'USER_INVALID' });
    expect(onSessionEnded).toHaveBeenCalledWith('invalid_user');
    expect(calls.some((c) => c.url.endsWith('/auth/refresh'))).toBe(false);
  });

  it('sin tokens → unauthorized sin pegarle a la red', async () => {
    const { fetchImpl } = fakeServer({});
    const api = createApiClient({ baseUrl: BASE, tokenStore: createMemoryTokenStore(), fetchImpl });
    await expect(api.request('/auth/me', { schema: userSchema })).rejects.toMatchObject({ kind: 'unauthorized', code: 'MISSING_TOKEN' });
    expect(fetchImpl).not.toHaveBeenCalled();
  });

  it('auth:false no manda Bearer ni intenta refresh ante 401 (login)', async () => {
    const { fetchImpl, calls } = fakeServer({ 'POST /auth/login': () => jsonResponse({ status: 401, body: fixture('login_invalid_401') }) });
    const api = createApiClient({ baseUrl: BASE, tokenStore: createMemoryTokenStore(), fetchImpl });
    await expect(api.request('/auth/login', { method: 'POST', auth: false, body: {}, schema: z.unknown() })).rejects.toMatchObject({
      code: 'INVALID_CREDENTIALS',
    });
    expect(calls).toHaveLength(1);
    expect(calls[0]!.headers.Authorization).toBeUndefined();
  });

  it('Idempotency-Key se manda y se detecta Idempotent-Replayed', async () => {
    const { fetchImpl, calls } = fakeServer({
      'POST /tables/1/pay': () =>
        jsonResponse({ body: { success: true, data: { session_id: 1, change: 500 }, message: 'Mesa cobrada' }, headers: { 'Idempotent-Replayed': 'true' } }),
    });
    const api = createApiClient({ baseUrl: BASE, tokenStore: createMemoryTokenStore({ accessToken: makeJwt(3600) }), fetchImpl });
    const res = await api.request('/tables/1/pay', {
      method: 'POST',
      body: { payments: [] },
      idempotencyKey: '01JABCDEFGHJKMNPQRSTVWXYZ0',
      schema: z.object({ session_id: z.number(), change: z.number() }),
    });
    expect(calls[0]!.headers['Idempotency-Key']).toBe('01JABCDEFGHJKMNPQRSTVWXYZ0');
    expect(res.replayed).toBe(true);
    expect(res.message).toBe('Mesa cobrada');
  });

  it('meta de paginación', async () => {
    const { fetchImpl } = fakeServer({
      'GET /orders': () => jsonResponse({ body: { success: true, data: [], meta: { current_page: 1, per_page: 15, total: 0, last_page: 1, from: null, to: null } } }),
    });
    const api = createApiClient({ baseUrl: BASE, tokenStore: createMemoryTokenStore({ accessToken: makeJwt(3600) }), fetchImpl });
    const res = await api.request('/orders', { schema: z.array(z.unknown()) });
    expect(res.meta?.last_page).toBe(1);
  });

  it('respuesta con forma inesperada → invalid_response', async () => {
    const { fetchImpl } = fakeServer({ 'GET /auth/me': () => jsonResponse({ body: { success: true, data: { id: 'no-numero' } } }) });
    const warn = jest.spyOn(console, 'warn').mockImplementation(() => undefined);
    const api = createApiClient({ baseUrl: BASE, tokenStore: createMemoryTokenStore({ accessToken: makeJwt(3600) }), fetchImpl });
    await expect(api.request('/auth/me', { schema: userSchema })).rejects.toMatchObject({ kind: 'invalid_response' });
    warn.mockRestore();
  });

  it('timeout', async () => {
    const fetchImpl = ((_: RequestInfo | URL, init?: RequestInit) =>
      new Promise((_r, reject) => {
        init?.signal?.addEventListener('abort', () => reject(new Error('aborted')));
      })) as typeof fetch;
    const api = createApiClient({ baseUrl: BASE, tokenStore: createMemoryTokenStore(), fetchImpl, timeoutMs: 30 });
    await expect(api.request('/health', { auth: false, schema: z.unknown() })).rejects.toMatchObject({ kind: 'timeout' });
  });

  it('cancelación con AbortSignal', async () => {
    const fetchImpl = ((_: RequestInfo | URL, init?: RequestInit) =>
      new Promise((_r, reject) => {
        init?.signal?.addEventListener('abort', () => reject(new Error('aborted')));
      })) as typeof fetch;
    const api = createApiClient({ baseUrl: BASE, tokenStore: createMemoryTokenStore(), fetchImpl });
    const controller = new AbortController();
    const p = api.request('/health', { auth: false, schema: z.unknown(), signal: controller.signal });
    controller.abort();
    await expect(p).rejects.toMatchObject({ kind: 'aborted' });
  });

  it('error de red', async () => {
    const fetchImpl = (() => Promise.reject(new TypeError('Network request failed'))) as typeof fetch;
    const api = createApiClient({ baseUrl: BASE, tokenStore: createMemoryTokenStore(), fetchImpl });
    const err = await api.request('/health', { auth: false, schema: z.unknown() }).catch((e: unknown) => e);
    expect(isApiError(err) && err.kind).toBe('network');
    expect(isApiError(err) && err.isTransient).toBe(true);
  });
});
