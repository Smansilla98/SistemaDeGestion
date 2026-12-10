import { z, type ZodType } from 'zod';

import { secondsUntilExpiry } from '@/core/session/jwt';
import type { TokenStore } from '@/core/session/tokenStore';

import { ApiError, defaultMessage, errorFromResponse } from './errors';

/**
 * Cliente HTTP único de la app (ARCHITECTURE §3):
 * - sobre `{success, data, message, meta}` de `app/Core/ApiResponse.php`
 * - timeout y cancelación con AbortController
 * - errores tipados (`ApiError`)
 * - refresh single-flight: N requests con el token vencido disparan UN solo `POST /auth/refresh`
 * - refresh proactivo si al access token le quedan menos de `refreshSkewSeconds`
 * - header `Idempotency-Key` opcional y detección de `Idempotent-Replayed`
 */

export type HttpMethod = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

export type SessionEndReason = 'expired' | 'disabled' | 'invalid_user';

export type ApiClientConfig = {
  baseUrl: string;
  tokenStore: TokenStore;
  fetchImpl?: typeof fetch;
  timeoutMs?: number;
  deviceName?: string;
  refreshSkewSeconds?: number;
  now?: () => number;
  /** Se llama cuando la sesión ya no se puede renovar (tokens borrados). */
  onSessionEnded?: (reason: SessionEndReason) => void;
  /** Se llama con el payload completo de cada refresh exitoso (trae `user` actualizado). */
  onRefreshed?: (payload: unknown) => void;
};

export type QueryParams = Record<string, string | number | boolean | null | undefined>;

export type RequestOptions<T> = {
  method?: HttpMethod;
  body?: unknown;
  query?: QueryParams;
  schema: ZodType<T>;
  signal?: AbortSignal;
  timeoutMs?: number;
  /** Default true: manda Bearer y maneja refresh. */
  auth?: boolean;
  idempotencyKey?: string;
  headers?: Record<string, string>;
  /**
   * GET condicional (polling): manda `If-None-Match` con el ETag de la última respuesta de esa URL
   * y, si el servidor contesta 304, devuelve la misma respuesta anterior con `notModified: true`.
   */
  conditional?: boolean;
};

export const paginationMetaSchema = z.object({
  current_page: z.number(),
  per_page: z.number(),
  total: z.number(),
  last_page: z.number(),
  from: z.number().nullable().optional(),
  to: z.number().nullable().optional(),
});
export type PaginationMeta = z.infer<typeof paginationMetaSchema>;

export type ApiResult<T> = {
  data: T;
  message: string | undefined;
  meta: PaginationMeta | undefined;
  /** true si el servidor devolvió una respuesta guardada por idempotencia. */
  replayed: boolean;
  status: number;
  /** true si fue un 304: los datos son los mismos de la respuesta anterior. */
  notModified: boolean;
};

const successEnvelopeSchema = z
  .object({
    success: z.literal(true),
    data: z.unknown(),
    message: z.string().optional(),
    meta: paginationMetaSchema.optional(),
  })
  .passthrough();

const refreshPayloadSchema = z
  .object({ access_token: z.string().min(10), refresh_token: z.string().min(10) })
  .passthrough();

/** Códigos de 401 que se resuelven renovando el access token. */
const REFRESHABLE_401 = new Set(['INVALID_TOKEN', 'MISSING_TOKEN', 'UNAUTHENTICATED']);

export type ApiClient = {
  request<T>(path: string, options: RequestOptions<T>): Promise<ApiResult<T>>;
  /** Renueva la sesión (single-flight). Devuelve true si quedó renovada. */
  refreshSession(): Promise<boolean>;
  /** Olvida los ETag guardados (al cerrar sesión o cambiar de sucursal). */
  clearConditionalCache(): void;
  readonly baseUrl: string;
};

export function buildUrl(baseUrl: string, path: string, query?: QueryParams): string {
  const base = baseUrl.replace(/\/$/, '');
  const p = path.startsWith('/') ? path : `/${path}`;
  const qs = Object.entries(query ?? {})
    .filter(([, v]) => v !== undefined && v !== null && v !== '')
    .map(([k, v]) => `${encodeURIComponent(k)}=${encodeURIComponent(typeof v === 'boolean' ? (v ? '1' : '0') : String(v))}`)
    .join('&');
  return `${base}${p}${qs ? `?${qs}` : ''}`;
}

export function createApiClient(config: ApiClientConfig): ApiClient {
  const fetchImpl = config.fetchImpl ?? fetch;
  const defaultTimeout = config.timeoutMs ?? 15000;
  const skew = config.refreshSkewSeconds ?? 120;
  const now = config.now ?? Date.now;
  let refreshInFlight: Promise<boolean> | null = null;
  const etags = new Map<string, { etag: string; result: ApiResult<unknown> }>();

  async function endSession(reason: SessionEndReason): Promise<void> {
    etags.clear();
    await config.tokenStore.clear();
    config.onSessionEnded?.(reason);
  }

  async function rawFetch(
    url: string,
    init: { method: HttpMethod; headers: Record<string, string>; body?: string },
    signal: AbortSignal | undefined,
    timeoutMs: number,
  ): Promise<{ res: Response; json: unknown }> {
    const controller = new AbortController();
    let timedOut = false;
    const timer = setTimeout(() => {
      timedOut = true;
      controller.abort();
    }, timeoutMs);
    const onAbort = () => controller.abort();
    if (signal?.aborted) controller.abort();
    signal?.addEventListener('abort', onAbort);

    try {
      const res = await fetchImpl(url, { ...init, signal: controller.signal });
      const text = await res.text();
      let json: unknown = null;
      if (text) {
        try {
          json = JSON.parse(text);
        } catch {
          json = null;
        }
      }
      return { res, json };
    } catch {
      if (timedOut) throw new ApiError({ kind: 'timeout', message: defaultMessage('timeout') });
      if (signal?.aborted) throw new ApiError({ kind: 'aborted', message: defaultMessage('aborted') });
      throw new ApiError({ kind: 'network', message: defaultMessage('network') });
    } finally {
      clearTimeout(timer);
      signal?.removeEventListener('abort', onAbort);
    }
  }

  function baseHeaders(extra?: Record<string, string>): Record<string, string> {
    return {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      // Formato uniforme v2: fechas ISO con zona, is_*/has_* booleanos, payment_breakdown objeto.
      'X-Api-Format': '2',
      ...(config.deviceName ? { 'X-Device-Name': config.deviceName } : {}),
      ...extra,
    };
  }

  async function doRefresh(): Promise<boolean> {
    const refreshToken = await config.tokenStore.getRefreshToken();
    if (!refreshToken) {
      await endSession('expired');
      return false;
    }
    const { res, json } = await rawFetch(
      buildUrl(config.baseUrl, '/auth/refresh'),
      { method: 'POST', headers: baseHeaders(), body: JSON.stringify({ refresh_token: refreshToken }) },
      undefined,
      defaultTimeout,
    );

    if (res.status === 401 || res.status === 403 || res.status === 422) {
      const err = errorFromResponse(res.status, json, res.headers);
      await endSession(err.code === 'ACCOUNT_DISABLED' ? 'disabled' : 'expired');
      return false;
    }
    if (!res.ok) {
      // 429 / 5xx: no se cierra la sesión, se informa el error transitorio.
      throw errorFromResponse(res.status, json, res.headers);
    }
    const envelope = successEnvelopeSchema.safeParse(json);
    const payload = envelope.success ? refreshPayloadSchema.safeParse(envelope.data.data) : null;
    if (!payload?.success) {
      await endSession('expired');
      return false;
    }
    await config.tokenStore.setTokens({
      accessToken: payload.data.access_token,
      refreshToken: payload.data.refresh_token,
    });
    config.onRefreshed?.(payload.data);
    return true;
  }

  function refreshSession(): Promise<boolean> {
    if (!refreshInFlight) {
      refreshInFlight = doRefresh().finally(() => {
        refreshInFlight = null;
      });
    }
    return refreshInFlight;
  }

  async function currentAccessToken(): Promise<string> {
    let token = await config.tokenStore.getAccessToken();
    if (!token) {
      const hasRefresh = await config.tokenStore.getRefreshToken();
      if (!hasRefresh || !(await refreshSession())) {
        throw new ApiError({ kind: 'unauthorized', status: 401, code: 'MISSING_TOKEN', message: defaultMessage('unauthorized') });
      }
      token = await config.tokenStore.getAccessToken();
    } else {
      const left = secondsUntilExpiry(token, now());
      if (left !== null && left < skew) {
        try {
          await refreshSession();
        } catch (e) {
          // Sin red para renovar: si el token todavía sirve, se sigue con él.
          if (left <= 0) throw e;
        }
        token = await config.tokenStore.getAccessToken();
      }
    }
    if (!token) {
      throw new ApiError({ kind: 'unauthorized', status: 401, code: 'MISSING_TOKEN', message: defaultMessage('unauthorized') });
    }
    return token;
  }

  async function request<T>(path: string, options: RequestOptions<T>): Promise<ApiResult<T>> {
    const method = options.method ?? 'GET';
    const auth = options.auth ?? true;
    const url = buildUrl(config.baseUrl, path, options.query);
    const body = options.body === undefined ? undefined : JSON.stringify(options.body);
    const conditional = options.conditional === true && method === 'GET';

    const attempt = async (): Promise<{ res: Response; json: unknown }> => {
      const headers = baseHeaders(options.headers);
      if (auth) headers.Authorization = `Bearer ${await currentAccessToken()}`;
      if (options.idempotencyKey) headers['Idempotency-Key'] = options.idempotencyKey;
      const cached = conditional ? etags.get(url) : undefined;
      if (cached) headers['If-None-Match'] = cached.etag;
      return rawFetch(url, { method, headers, body }, options.signal, options.timeoutMs ?? defaultTimeout);
    };

    let { res, json } = await attempt();

    if (res.status === 401 && auth) {
      const err = errorFromResponse(401, json, res.headers);
      if (err.code === 'USER_INVALID') {
        await endSession('invalid_user');
        throw err;
      }
      if (err.code === undefined || REFRESHABLE_401.has(err.code)) {
        const renewed = await refreshSession();
        if (!renewed) throw err;
        ({ res, json } = await attempt());
        if (res.status === 401) {
          await endSession('expired');
          throw errorFromResponse(401, json, res.headers);
        }
      }
    }

    if (res.status === 304) {
      const cached = etags.get(url);
      if (conditional && cached) return { ...(cached.result as ApiResult<T>), notModified: true, status: 304 };
      throw new ApiError({ kind: 'invalid_response', status: 304, message: defaultMessage('invalid_response') });
    }

    if (!res.ok) throw errorFromResponse(res.status, json, res.headers);

    const envelope = successEnvelopeSchema.safeParse(json);
    if (!envelope.success) {
      if (json && typeof json === 'object' && (json as { success?: unknown }).success === false) {
        throw errorFromResponse(res.status === 200 ? 422 : res.status, json, res.headers);
      }
      throw new ApiError({ kind: 'invalid_response', status: res.status, message: defaultMessage('invalid_response') });
    }

    const parsed = options.schema.safeParse(envelope.data.data);
    if (!parsed.success) {
      if (__DEV__) {
        console.warn(`[api] ${method} ${path}: respuesta inesperada`, parsed.error.issues.slice(0, 5));
      }
      throw new ApiError({ kind: 'invalid_response', status: res.status, message: defaultMessage('invalid_response') });
    }

    const result: ApiResult<T> = {
      data: parsed.data,
      message: envelope.data.message,
      meta: envelope.data.meta,
      replayed: res.headers.get('idempotent-replayed') === 'true',
      status: res.status,
      notModified: false,
    };
    const etag = res.headers.get('etag');
    if (conditional && etag) etags.set(url, { etag, result });
    return result;
  }

  return { request, refreshSession, clearConditionalCache: () => etags.clear(), baseUrl: config.baseUrl };
}
