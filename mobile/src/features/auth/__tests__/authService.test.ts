import { QueryClient } from '@tanstack/react-query';

import { createMemoryTokenStore } from '@/core/session/tokenStore';
import { createApiClient } from '@/services/api/client';
import { authEndpoints } from '@/services/api/endpoints/auth';
import { fixture, jsonResponse, makeJwt } from '@/test/helpers';

import { bootstrapSession, handleRefreshedPayload, login, logout, selectBranch } from '../services/authService';
import { useSessionStore } from '../store/sessionStore';

type Envelope = { success: true; data: Record<string, unknown> };

function withTokens(name: string, access: string, refresh: string): Envelope {
  const f = fixture<Envelope>(name);
  return { ...f, data: { ...f.data, access_token: access, refresh_token: refresh } };
}

function setup(routes: Record<string, () => Response>, tokens?: { accessToken?: string; refreshToken?: string }) {
  const seen: string[] = [];
  const fetchImpl = (async (input: RequestInfo | URL, init?: RequestInit) => {
    const key = `${init?.method ?? 'GET'} ${new URL(String(input)).pathname.replace(/^\/api/, '')}`;
    seen.push(key);
    const handler = routes[key];
    if (!handler) throw new TypeError('Network request failed');
    return handler();
  }) as typeof fetch;
  const tokenStore = createMemoryTokenStore(tokens);
  const queryClient = new QueryClient();
  const api = createApiClient({ baseUrl: 'http://api.test/api', tokenStore, fetchImpl });
  const unregisterPush = jest.fn(async () => undefined);
  return { deps: { auth: authEndpoints(api), tokenStore, queryClient, unregisterPush }, tokenStore, queryClient, seen, unregisterPush };
}

beforeEach(() => {
  useSessionStore.setState({ status: 'booting', user: null, lastUser: null, endReason: null });
});

describe('login', () => {
  it('guarda tokens y, con varias sucursales, pasa a needsBranch', async () => {
    const access = makeJwt(3600);
    const { deps, tokenStore } = setup({ 'POST /auth/login': () => jsonResponse({ body: withTokens('login_admin_200', access, 'refresh-admin-000000000000000000000') }) });
    const user = await login(deps, ' admin ', 'admin123');
    expect(user.role).toBe('ADMIN');
    expect(useSessionStore.getState().status).toBe('needsBranch');
    expect(await tokenStore.getAccessToken()).toBe(access);
    expect(await tokenStore.getRefreshToken()).toBe('refresh-admin-000000000000000000000');
  });

  it('con una sola sucursal entra directo', async () => {
    const { deps } = setup({ 'POST /auth/login': () => jsonResponse({ body: withTokens('login_mozo_200', makeJwt(3600), 'r'.repeat(64)) }) });
    await login(deps, 'mozo', 'mozo123');
    expect(useSessionStore.getState().status).toBe('signedIn');
  });

  it('credenciales inválidas: no guarda nada', async () => {
    const { deps, tokenStore } = setup({ 'POST /auth/login': () => jsonResponse({ status: 401, body: fixture('login_invalid_401') }) });
    await expect(login(deps, 'admin', 'mala')).rejects.toMatchObject({ code: 'INVALID_CREDENTIALS' });
    expect(await tokenStore.getAccessToken()).toBeNull();
    expect(useSessionStore.getState().user).toBeNull();
  });
});

describe('selectBranch', () => {
  it('manda el refresh actual, guarda los tokens nuevos y limpia la caché de la sucursal anterior', async () => {
    const newAccess = makeJwt(3600);
    let body: unknown;
    const { deps, tokenStore, queryClient } = setup(
      {
        'POST /auth/select-branch': () => jsonResponse({ body: withTokens('select_branch_200', newAccess, 'refresh-sucursal-2-0000000000000000') }),
      },
      { accessToken: makeJwt(3600), refreshToken: 'refresh-viejo-00000000000000000000' },
    );
    const origFetch = deps.auth.selectBranch;
    deps.auth.selectBranch = (id, rt) => {
      body = { id, rt };
      return origFetch(id, rt);
    };
    queryClient.setQueryData(['r', 1, 'tables'], ['algo']);
    const user = await selectBranch(deps, 2);
    expect(body).toEqual({ id: 2, rt: 'refresh-viejo-00000000000000000000' });
    expect(user.restaurant_id).toBe(2);
    expect(useSessionStore.getState().status).toBe('signedIn');
    expect(await tokenStore.getAccessToken()).toBe(newAccess);
    expect(queryClient.getQueryData(['r', 1, 'tables'])).toBeUndefined();
  });

  it('sucursal ajena → BRANCH_FORBIDDEN y la sesión sigue igual', async () => {
    const access = makeJwt(3600);
    const { deps, tokenStore } = setup(
      { 'POST /auth/select-branch': () => jsonResponse({ status: 403, body: fixture('select_branch_forbidden_403') }) },
      { accessToken: access, refreshToken: 'r'.repeat(40) },
    );
    await expect(selectBranch(deps, 999)).rejects.toMatchObject({ code: 'BRANCH_FORBIDDEN' });
    expect(await tokenStore.getAccessToken()).toBe(access);
  });
});

describe('logout', () => {
  it('desregistra push, revoca el refresh y limpia todo', async () => {
    const { deps, tokenStore, seen, unregisterPush } = setup(
      { 'POST /auth/logout': () => jsonResponse({ body: fixture('logout_200') }) },
      { accessToken: makeJwt(3600), refreshToken: 'r'.repeat(40) },
    );
    useSessionStore.getState().setUser(fixture<Envelope>('login_mozo_200').data.user as never);
    await logout(deps);
    expect(unregisterPush).toHaveBeenCalled();
    expect(seen).toContain('POST /auth/logout');
    expect(await tokenStore.getRefreshToken()).toBeNull();
    expect(useSessionStore.getState().status).toBe('signedOut');
  });

  it('sin red igual cierra la sesión local', async () => {
    const { deps, tokenStore } = setup({}, { accessToken: makeJwt(3600), refreshToken: 'r'.repeat(40) });
    await logout(deps);
    expect(await tokenStore.getAccessToken()).toBeNull();
    expect(useSessionStore.getState().status).toBe('signedOut');
  });
});

describe('bootstrapSession', () => {
  it('sin tokens → signedOut', async () => {
    const { deps } = setup({});
    expect(await bootstrapSession(deps)).toBe('signedOut');
    expect(useSessionStore.getState().status).toBe('signedOut');
  });

  it('con tokens válidos restaura el usuario con /auth/me', async () => {
    const { deps } = setup({ 'GET /auth/me': () => jsonResponse({ body: fixture('me_admin_200') }) }, { accessToken: makeJwt(3600), refreshToken: 'r'.repeat(40) });
    expect(await bootstrapSession(deps)).toBe('restored');
    expect(useSessionStore.getState().user?.username).toBe('admin');
  });

  it('sin red → unreachable, conserva los tokens', async () => {
    const { deps, tokenStore } = setup({}, { accessToken: makeJwt(3600), refreshToken: 'r'.repeat(40) });
    expect(await bootstrapSession(deps)).toBe('offline');
    expect(useSessionStore.getState().status).toBe('unreachable');
    expect(await tokenStore.getRefreshToken()).toBe('r'.repeat(40));
  });

  it('refresh revocado → signedOut con motivo', async () => {
    const { deps } = setup(
      {
        'GET /auth/me': () => jsonResponse({ status: 401, body: fixture('me_invalid_token_401') }),
        'POST /auth/refresh': () => jsonResponse({ status: 401, body: fixture('refresh_reuse_401') }),
      },
      { accessToken: makeJwt(3600), refreshToken: 'r'.repeat(40) },
    );
    expect(await bootstrapSession(deps)).toBe('signedOut');
    expect(useSessionStore.getState().endReason).toBe('expired');
  });
});

describe('handleRefreshedPayload', () => {
  it('actualiza permisos/módulos del usuario tras un refresh', () => {
    handleRefreshedPayload(withTokens('refresh_200', makeJwt(3600), 'r'.repeat(40)).data);
    expect(useSessionStore.getState().user?.restaurant_id).toBe(2);
  });
  it('ignora payloads inválidos', () => {
    handleRefreshedPayload({ foo: 1 });
    expect(useSessionStore.getState().user).toBeNull();
  });
});
