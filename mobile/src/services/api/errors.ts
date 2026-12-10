import { z } from 'zod';

import { translateValidationMessage } from './validationMessages';

/**
 * Errores tipados de la API (ARCHITECTURE §4). Todo lo que sale del cliente es `ApiError`.
 */
export type ApiErrorKind =
  | 'network'
  | 'timeout'
  | 'aborted'
  | 'unauthorized'
  | 'forbidden'
  | 'not_found'
  | 'conflict'
  | 'validation'
  | 'business'
  | 'rate_limited'
  | 'server'
  | 'invalid_response';

export const errorEnvelopeSchema = z
  .object({
    success: z.literal(false).optional(),
    message: z.string().optional(),
    code: z.string().optional(),
    errors: z.record(z.string(), z.array(z.string())).optional(),
    ref: z.string().optional(),
  })
  .passthrough();

export class ApiError extends Error {
  readonly kind: ApiErrorKind;
  readonly status: number;
  readonly code: string | undefined;
  /** Errores por campo, ya traducidos al español. */
  readonly fieldErrors: Record<string, string[]>;
  /** Milisegundos sugeridos para reintentar (429). */
  readonly retryAfterMs: number | undefined;
  /** Referencia del servidor para soporte (`ref` / X-Request-Id). */
  readonly ref: string | undefined;

  constructor(params: {
    kind: ApiErrorKind;
    message: string;
    status?: number;
    code?: string;
    fieldErrors?: Record<string, string[]>;
    retryAfterMs?: number;
    ref?: string;
  }) {
    super(params.message);
    this.name = 'ApiError';
    this.kind = params.kind;
    this.status = params.status ?? 0;
    this.code = params.code;
    this.fieldErrors = params.fieldErrors ?? {};
    this.retryAfterMs = params.retryAfterMs;
    this.ref = params.ref;
  }

  /** Errores transitorios: tiene sentido reintentar (GET, o mutaciones con clave de idempotencia). */
  get isTransient(): boolean {
    return (
      this.kind === 'network' ||
      this.kind === 'timeout' ||
      this.kind === 'server' ||
      this.kind === 'rate_limited' ||
      this.code === 'IDEMPOTENCY_IN_PROGRESS'
    );
  }

  /** Primer mensaje de un campo, si hay. */
  fieldError(field: string): string | undefined {
    return this.fieldErrors[field]?.[0];
  }
}

export function isApiError(error: unknown): error is ApiError {
  return error instanceof ApiError;
}

const DEFAULT_MESSAGES: Record<ApiErrorKind, string> = {
  network: 'Sin conexión. Revisá tu red y reintentá.',
  timeout: 'El servidor tardó demasiado en responder. Reintentá.',
  aborted: 'Operación cancelada.',
  unauthorized: 'Tu sesión venció. Volvé a ingresar.',
  forbidden: 'No tenés permiso para esta acción.',
  not_found: 'No encontramos lo que buscabas. Puede que ya no exista.',
  conflict: 'Alguien cambió estos datos. Revisá y volvé a intentar.',
  validation: 'Revisá los datos marcados.',
  business: 'No se pudo completar la operación.',
  rate_limited: 'Demasiadas solicitudes. Esperá unos segundos y reintentá.',
  server: 'Hubo un error en el servidor. Reintentá en unos segundos.',
  invalid_response: 'La respuesta del servidor no tiene el formato esperado.',
};

export function defaultMessage(kind: ApiErrorKind): string {
  return DEFAULT_MESSAGES[kind];
}

function kindForStatus(status: number, code: string | undefined): ApiErrorKind {
  if (status === 401) return 'unauthorized';
  if (status === 403) return 'forbidden';
  if (status === 404) return 'not_found';
  if (status === 409) return 'conflict';
  if (status === 422) return code === 'VALIDATION_ERROR' || code === undefined ? 'validation' : 'business';
  if (status === 429) return 'rate_limited';
  if (status >= 500) return 'server';
  return 'business';
}

/** `Retry-After` en segundos o fecha HTTP (el backend lo manda en el 429 `TOO_MANY_REQUESTS`). */
export function parseRetryAfter(header: string | null, nowMs: number = Date.now()): number | undefined {
  if (!header) return undefined;
  const seconds = Number(header);
  if (Number.isFinite(seconds)) return Math.max(0, seconds * 1000);
  const date = Date.parse(header);
  return Number.isNaN(date) ? undefined : Math.max(0, date - nowMs);
}

export function errorFromResponse(status: number, body: unknown, headers?: { get(name: string): string | null }): ApiError {
  const parsed = errorEnvelopeSchema.safeParse(body);
  const env = parsed.success ? parsed.data : {};
  const kind = kindForStatus(status, env.code);

  const fieldErrors: Record<string, string[]> = {};
  for (const [field, messages] of Object.entries(env.errors ?? {})) {
    fieldErrors[field] = messages.map(translateValidationMessage);
  }

  let message = env.message?.trim() || defaultMessage(kind);
  // Mensajes genéricos en inglés del framework → español.
  // 429 TOO_MANY_REQUESTS ya viene en español; el "Too Many Attempts." de backends viejos se traduce.
  if (message === 'Too Many Attempts.' || (kind === 'rate_limited' && env.code !== 'TOO_MANY_REQUESTS')) {
    message = defaultMessage('rate_limited');
  }
  if (kind === 'validation') {
    const first = Object.values(fieldErrors)[0]?.[0];
    message = first ?? translateValidationMessage(message);
  }

  return new ApiError({
    kind,
    message,
    status,
    code: env.code,
    fieldErrors,
    retryAfterMs: status === 429 ? parseRetryAfter(headers?.get('retry-after') ?? null) : undefined,
    ref: env.ref ?? headers?.get('x-request-id') ?? undefined,
  });
}

/** Sin red o sin respuesta: lo único que justifica encolar una escritura idempotente. */
export function isOfflineError(e: unknown): boolean {
  return isApiError(e) && (e.kind === 'network' || e.kind === 'timeout');
}
