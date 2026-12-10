import type { ZodType } from 'zod';

import type { ApiClient, ApiResult, RequestOptions } from './client';

type Opts<T> = Omit<RequestOptions<T>, 'schema' | 'method' | 'body'>;

let override: ApiClient | null = null;

/** Tests y pruebas contra el backend real (Node): usan su propio cliente. */
export function __setHttpClient(client: ApiClient | null): void {
  override = client;
}

function client(): ApiClient {
  if (override) return override;
  // Carga diferida: `instance` depende de módulos nativos (expo-device, SecureStore).
  // eslint-disable-next-line @typescript-eslint/no-require-imports
  return (require('./instance') as typeof import('./instance')).getApiClient();
}

/**
 * Atajos sobre el cliente único. Las features definen sus endpoints con estas funciones y su schema Zod.
 */
export const http = {
  request<T>(path: string, options: RequestOptions<T>): Promise<ApiResult<T>> {
    return client().request(path, options);
  },
  async get<T>(path: string, schema: ZodType<T>, opts: Opts<T> = {}): Promise<T> {
    return (await client().request(path, { ...opts, schema })).data;
  },
  send<T>(method: 'POST' | 'PUT' | 'PATCH' | 'DELETE', path: string, body: unknown, schema: ZodType<T>, opts: Opts<T> = {}): Promise<ApiResult<T>> {
    return client().request(path, { ...opts, method, body, schema });
  },
};
