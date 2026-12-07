/**
 * Cliente HTTP para las islas React. Autenticación por sesión (cookie) + CSRF de Laravel.
 * No usa el JWT de la API móvil: las rutas web JSON viven bajo el middleware `auth` de la web.
 *
 * Las respuestas siguen el sobre de ApiResponse ({ success, data, message }); request() devuelve `data`.
 */

export type HttpErrorKind =
    | 'unauthenticated'
    | 'csrf'
    | 'forbidden'
    | 'not_found'
    | 'validation'
    | 'conflict'
    | 'server'
    | 'network';

export class HttpError extends Error {
    constructor(
        readonly status: number,
        readonly kind: HttpErrorKind,
        message: string,
        readonly errors: Record<string, string[]> = {},
    ) {
        super(message);
        this.name = 'HttpError';
    }
}

export type HttpMethod = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

export interface RequestOptions {
    method?: HttpMethod;
    body?: unknown;
    signal?: AbortSignal;
    /** Permite inyectar un fetch en tests. */
    fetchImpl?: typeof fetch;
    /** Token CSRF explícito; por defecto se lee del <meta name="csrf-token"> de la layout. */
    csrf?: string | null;
}

const DEFAULT_MESSAGES: Record<HttpErrorKind, string> = {
    unauthenticated: 'Tu sesión no está iniciada. Volvé a ingresar.',
    csrf: 'La sesión venció. Recargá la página para continuar.',
    forbidden: 'No tenés permiso para esta acción.',
    not_found: 'No encontramos lo que buscabas.',
    validation: 'Revisá los datos ingresados.',
    conflict: 'Alguien modificó este registro mientras lo editabas. Recargá para ver la última versión.',
    server: 'Ocurrió un error en el servidor. Intentalo de nuevo.',
    network: 'No hay conexión con el servidor.',
};

/** Traduce el código HTTP al tipo de error que la UI necesita para decidir qué mostrar. */
export function classifyStatus(status: number): HttpErrorKind {
    if (status === 401) return 'unauthenticated';
    if (status === 419) return 'csrf';
    if (status === 403) return 'forbidden';
    if (status === 404) return 'not_found';
    if (status === 409) return 'conflict';
    if (status === 422) return 'validation';
    return 'server';
}

export function csrfToken(doc: Document = document): string | null {
    return doc.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content || null;
}

type Payload = { message?: unknown; errors?: unknown; data?: unknown } | null;

async function readPayload(res: Response): Promise<Payload> {
    try {
        return (await res.json()) as Payload;
    } catch {
        return null;
    }
}

function toHttpError(status: number, payload: Payload): HttpError {
    const kind = classifyStatus(status);
    const message = typeof payload?.message === 'string' && payload.message !== '' ? payload.message : DEFAULT_MESSAGES[kind];
    const errors = payload?.errors && typeof payload.errors === 'object' ? (payload.errors as Record<string, string[]>) : {};
    return new HttpError(status, kind, message, errors);
}

export async function request<T>(url: string, options: RequestOptions = {}): Promise<T> {
    const method = options.method ?? 'GET';
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    let body: string | undefined;
    if (options.body !== undefined) {
        headers['Content-Type'] = 'application/json';
        body = JSON.stringify(options.body);
    }

    if (method !== 'GET') {
        const token = options.csrf ?? csrfToken();
        if (token) headers['X-CSRF-TOKEN'] = token;
    }

    const doFetch = options.fetchImpl ?? ((input: RequestInfo | URL, init?: RequestInit) => fetch(input, init));

    let res: Response;
    try {
        res = await doFetch(url, { method, headers, body, credentials: 'same-origin', signal: options.signal });
    } catch (error) {
        // Cancelación propia (p. ej. el componente se desmontó): no es un error de red.
        if (options.signal?.aborted) throw error;
        throw new HttpError(0, 'network', DEFAULT_MESSAGES.network);
    }

    const payload = await readPayload(res);
    if (!res.ok) throw toHttpError(res.status, payload);

    return (payload && 'data' in payload ? payload.data : payload) as T;
}

export const http = {
    get: <T>(url: string, options?: RequestOptions) => request<T>(url, { ...options, method: 'GET' }),
    post: <T>(url: string, body?: unknown, options?: RequestOptions) => request<T>(url, { ...options, method: 'POST', body }),
    put: <T>(url: string, body?: unknown, options?: RequestOptions) => request<T>(url, { ...options, method: 'PUT', body }),
    del: <T>(url: string, options?: RequestOptions) => request<T>(url, { ...options, method: 'DELETE' }),
};
