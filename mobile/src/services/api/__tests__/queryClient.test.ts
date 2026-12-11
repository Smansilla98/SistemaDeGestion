import { retryDelay, shouldRetryQuery } from '@/services/query/queryClient';

import { ApiError } from '../errors';

const err = (kind: ApiError['kind'], extra: Partial<{ retryAfterMs: number; code: string }> = {}) =>
  new ApiError({ kind, message: 'x', ...extra });

describe('política de reintentos de queries', () => {
  it('reintenta solo transitorios y hasta 2 veces', () => {
    expect(shouldRetryQuery(0, err('network'))).toBe(true);
    expect(shouldRetryQuery(1, err('server'))).toBe(true);
    expect(shouldRetryQuery(2, err('server'))).toBe(false);
    expect(shouldRetryQuery(0, err('forbidden'))).toBe(false);
    expect(shouldRetryQuery(0, err('validation'))).toBe(false);
    expect(shouldRetryQuery(0, new Error('otro'))).toBe(false);
  });

  it('backoff exponencial con jitter, más largo para 429 y respeta Retry-After', () => {
    expect(retryDelay(0, err('network'), () => 0)).toBe(1000);
    expect(retryDelay(1, err('network'), () => 0)).toBe(2000);
    expect(retryDelay(0, err('rate_limited'), () => 0)).toBe(4000);
    expect(retryDelay(0, err('rate_limited', { retryAfterMs: 1234 }))).toBe(1234);
    expect(retryDelay(10, err('server'), () => 0)).toBe(30000);
  });
});
