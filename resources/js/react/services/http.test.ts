import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { classifyStatus, HttpError, http, request } from './http';

function jsonResponse(status: number, body: unknown): Response {
    return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
}

describe('classifyStatus', () => {
    it.each([
        [401, 'unauthenticated'],
        [419, 'csrf'],
        [403, 'forbidden'],
        [404, 'not_found'],
        [409, 'conflict'],
        [422, 'validation'],
        [500, 'server'],
    ] as const)('%i → %s', (status, kind) => {
        expect(classifyStatus(status)).toBe(kind);
    });
});

describe('request', () => {
    beforeEach(() => {
        document.head.innerHTML = '<meta name="csrf-token" content="token-de-prueba">';
    });
    afterEach(() => {
        document.head.innerHTML = '';
        vi.restoreAllMocks();
    });

    it('devuelve el campo data del sobre ApiResponse', async () => {
        const fetchImpl = vi.fn().mockResolvedValue(jsonResponse(200, { success: true, data: { id: 7 } }));
        await expect(request<{ id: number }>('/json/sesion', { fetchImpl })).resolves.toEqual({ id: 7 });
    });

    it('envía CSRF y JSON en métodos que escriben', async () => {
        const fetchImpl = vi.fn().mockResolvedValue(jsonResponse(200, { success: true, data: null }));
        await http.post('/x', { nombre: 'Ana' }, { fetchImpl });

        const [, init] = fetchImpl.mock.calls[0] as [string, RequestInit];
        const headers = init.headers as Record<string, string>;
        expect(init.method).toBe('POST');
        expect(init.credentials).toBe('same-origin');
        expect(headers['X-CSRF-TOKEN']).toBe('token-de-prueba');
        expect(headers['Content-Type']).toBe('application/json');
        expect(init.body).toBe(JSON.stringify({ nombre: 'Ana' }));
    });

    it('no envía CSRF en GET', async () => {
        const fetchImpl = vi.fn().mockResolvedValue(jsonResponse(200, { success: true, data: [] }));
        await http.get('/x', { fetchImpl });
        const headers = (fetchImpl.mock.calls[0] as [string, RequestInit])[1].headers as Record<string, string>;
        expect(headers['X-CSRF-TOKEN']).toBeUndefined();
    });

    it('un 422 expone los errores por campo', async () => {
        const fetchImpl = vi.fn().mockResolvedValue(jsonResponse(422, { message: 'Inválido', errors: { name: ['Obligatorio'] } }));
        const error = await http.post('/x', {}, { fetchImpl }).catch((e: unknown) => e);
        expect(error).toBeInstanceOf(HttpError);
        expect(error).toMatchObject({ status: 422, kind: 'validation', message: 'Inválido', errors: { name: ['Obligatorio'] } });
    });

    it('un 419 (sesión vencida) usa el mensaje de recarga', async () => {
        const fetchImpl = vi.fn().mockResolvedValue(new Response('<html>', { status: 419 }));
        const error = (await http.post('/x', {}, { fetchImpl }).catch((e: unknown) => e)) as HttpError;
        expect(error.kind).toBe('csrf');
        expect(error.message).toMatch(/Recargá/);
    });

    it('un fallo de red se convierte en kind network', async () => {
        const fetchImpl = vi.fn().mockRejectedValue(new TypeError('Failed to fetch'));
        const error = (await http.get('/x', { fetchImpl }).catch((e: unknown) => e)) as HttpError;
        expect(error).toMatchObject({ status: 0, kind: 'network' });
    });

    it('una cancelación propia se propaga sin convertirla en error de red', async () => {
        const controller = new AbortController();
        controller.abort();
        const abortError = new DOMException('aborted', 'AbortError');
        const fetchImpl = vi.fn().mockRejectedValue(abortError);
        await expect(http.get('/x', { fetchImpl, signal: controller.signal })).rejects.toBe(abortError);
    });

    it('un 500 con cuerpo no JSON igual produce un HttpError de servidor', async () => {
        const fetchImpl = vi.fn().mockResolvedValue(new Response('boom', { status: 500 }));
        const error = (await http.get('/x', { fetchImpl }).catch((e: unknown) => e)) as HttpError;
        expect(error).toMatchObject({ status: 500, kind: 'server' });
    });
});
