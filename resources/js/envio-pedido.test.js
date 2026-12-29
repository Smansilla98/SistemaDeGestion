import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { enviarPedido } from './envio-pedido.js';

const ok = (data, status = 200) => new Response(JSON.stringify(data), { status });
const claves = () => fetch.mock.calls.map(([, o]) => o.headers['Idempotency-Key']);
const pedido = (n) => ({ items: [{ product_id: n, quantity: 1 }] });

beforeEach(() => { vi.useFakeTimers(); vi.stubGlobal('fetch', vi.fn()); });
afterEach(() => { vi.useRealTimers(); vi.unstubAllGlobals(); });

const correr = async (promesa) => {
    const r = promesa.then((v) => ({ v }), (e) => ({ e }));
    await vi.runAllTimersAsync();
    return r;
};

it('reintenta un corte con la misma clave', async () => {
    fetch.mockRejectedValueOnce(new TypeError('Failed to fetch')).mockResolvedValueOnce(new Response('', { status: 502 })).mockResolvedValueOnce(ok({ success: true, order_id: 7 }));
    const avisos = vi.fn();
    const { v } = await correr(enviarPedido('/a', pedido(1), { alReintentar: avisos }));
    expect(v).toMatchObject({ success: true, order_id: 7 });
    expect(new Set(claves()).size).toBe(1);
    expect(claves()[0]).toHaveLength(26);
    expect(avisos).toHaveBeenCalledTimes(2);
});

it('sin conexión explica qué hacer y el próximo toque usa la misma clave', async () => {
    fetch.mockRejectedValue(new TypeError('Failed to fetch'));
    const { e } = await correr(enviarPedido('/a', pedido(2)));
    expect(e.message).toContain('No hay conexión');
    expect(e.message).not.toContain('fetch');
    fetch.mockResolvedValue(ok({ success: true }));
    await correr(enviarPedido('/a', pedido(2)));
    expect(new Set(claves()).size).toBe(1);
    // Confirmado: otra ronda igual es un pedido nuevo.
    fetch.mockResolvedValue(ok({ success: true }));
    await correr(enviarPedido('/a', pedido(2)));
    expect(new Set(claves()).size).toBe(2);
});

it('un rechazo del servidor no se reintenta', async () => {
    fetch.mockResolvedValue(ok({ success: false, message: 'Sin stock' }, 422));
    const { v } = await correr(enviarPedido('/a', pedido(3)));
    expect(v).toMatchObject({ success: false, message: 'Sin stock' });
    expect(fetch).toHaveBeenCalledTimes(1);
});

it('avisa si la sesión venció', async () => {
    fetch.mockResolvedValue(ok({ message: 'CSRF token mismatch.' }, 419));
    const { e } = await correr(enviarPedido('/a', pedido(4)));
    expect(e.message).toContain('sesión venció');
});
