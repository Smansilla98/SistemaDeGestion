import { authPayloadSchema, logoutResultSchema, userSchema } from '@/features/auth/schemas/auth';

import type { ApiClient } from '../client';

/** Endpoints de auth y sucursal (API_CONTRACTS §1). */
export function authEndpoints(api: ApiClient) {
  return {
    /** POST /auth/login — sin Bearer; throttle 15/min por IP. */
    login: (username: string, password: string, signal?: AbortSignal) =>
      api.request('/auth/login', {
        method: 'POST',
        auth: false,
        body: { username, password },
        schema: authPayloadSchema,
        signal,
      }),

    /** GET /auth/me — permiso auth.me (todos). */
    me: (signal?: AbortSignal) => api.request('/auth/me', { schema: userSchema, signal }),

    /** POST /auth/select-branch — tokens nuevos atados a la sucursal; revoca el refresh indicado. */
    selectBranch: (restaurantId: number, refreshToken: string | null) =>
      api.request('/auth/select-branch', {
        method: 'POST',
        body: { restaurant_id: restaurantId, refresh_token: refreshToken },
        schema: authPayloadSchema,
      }),

    /** POST /auth/logout — revoca el refresh token; el access token vive hasta su exp. */
    logout: (refreshToken: string | null) =>
      api.request('/auth/logout', {
        method: 'POST',
        auth: false,
        body: { refresh_token: refreshToken },
        schema: logoutResultSchema,
        timeoutMs: 8000,
      }),
  };
}
