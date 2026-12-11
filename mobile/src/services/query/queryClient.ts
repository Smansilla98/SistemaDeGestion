import { QueryClient } from '@tanstack/react-query';

import { isApiError } from '@/services/api/errors';

/**
 * Política de datos (ARCHITECTURE §5):
 * - GET: hasta 2 reintentos solo para errores transitorios (red, timeout, 5xx, 429), con backoff + jitter.
 * - Mutaciones: sin reintento automático (las idempotentes se reintentan a mano con la misma clave).
 * - 401/403/404/422: nunca se reintentan.
 */

export const MAX_QUERY_RETRIES = 2;

export function shouldRetryQuery(failureCount: number, error: unknown): boolean {
  if (failureCount >= MAX_QUERY_RETRIES) return false;
  return isApiError(error) && error.isTransient;
}

export function retryDelay(attempt: number, error: unknown, random: () => number = Math.random): number {
  if (isApiError(error) && error.retryAfterMs !== undefined) return error.retryAfterMs;
  // 429 sin Retry-After (el backend no lo manda): esperar más.
  const base = isApiError(error) && error.kind === 'rate_limited' ? 4000 : 1000;
  const exp = base * 2 ** attempt;
  return Math.min(30000, exp + Math.floor(random() * 500));
}

export function createQueryClient(): QueryClient {
  return new QueryClient({
    defaultOptions: {
      queries: {
        retry: shouldRetryQuery,
        retryDelay,
        staleTime: 30_000,
        refetchOnWindowFocus: true,
      },
      mutations: {
        retry: false,
        // Sin red la mutación falla enseguida (no queda "pausada" para dispararse después): cobros, caja y
        // demás escrituras nunca se envían solas más tarde. Lo encolable va por la cola offline explícita.
        networkMode: 'always',
      },
    },
  });
}

export const queryClient = createQueryClient();
