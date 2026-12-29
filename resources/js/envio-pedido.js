/**
 * Envío de pedidos a prueba de cortes de conexión.
 *
 * Cada pedido viaja con una clave única. Si se corta la red no se sabe si el servidor llegó a
 * guardarlo, así que se reintenta con la MISMA clave: el servidor devuelve el pedido ya creado
 * en vez de cargarlo otra vez. La clave se renueva cuando hay respuesta o cambia el contenido.
 */
const ESPERAS_MS = [1000, 3000];
const LIMITE_MS = 25000;
const VIGENCIA_MS = 10 * 60 * 1000;

let pendiente = null;

const esperar = (ms) => new Promise((r) => setTimeout(r, ms));

function nuevaClave() {
    if (globalThis.crypto?.randomUUID) return crypto.randomUUID().replace(/-/g, '').slice(0, 26);
    return (Date.now().toString(36) + Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2)).slice(0, 26);
}

/** Devuelve { status, data } o null si no se sabe qué pasó (sin red, tiempo agotado, servidor reiniciando). */
async function intentar(url, cuerpo, clave) {
    const corte = new AbortController();
    const reloj = setTimeout(() => corte.abort(), LIMITE_MS);
    try {
        const res = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            signal: corte.signal,
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                'Idempotency-Key': clave,
            },
            body: cuerpo,
        });
        if ([502, 503, 504].includes(res.status)) return null;
        const texto = await res.text();
        let data = {};
        try { data = JSON.parse(texto) ?? {}; } catch { /* respuesta que no es JSON */ }
        if (res.status === 409 && data.code === 'IDEMPOTENCY_IN_PROGRESS') return null;
        return { status: res.status, data };
    } catch {
        return null;
    } finally {
        clearTimeout(reloj);
    }
}

/**
 * Envía el pedido y devuelve la respuesta del servidor ({ success, message, ... }).
 * Si no hay forma de confirmarlo, lanza un Error con un mensaje para mostrar.
 */
export async function enviarPedido(url, payload, { alReintentar } = {}) {
    const huella = url + JSON.stringify(payload);
    if (!pendiente || pendiente.huella !== huella || Date.now() - pendiente.desde > VIGENCIA_MS) {
        pendiente = { huella, clave: nuevaClave(), desde: Date.now() };
    }
    const { clave } = pendiente;
    const cuerpo = JSON.stringify({ ...payload, idempotency_key: clave });

    for (let i = 0; i <= ESPERAS_MS.length; i++) {
        if (i > 0) {
            alReintentar?.(i);
            await esperar(ESPERAS_MS[i - 1]);
        }
        const r = await intentar(url, cuerpo, clave);
        if (!r) continue;

        if (r.status === 401 || r.status === 419) {
            throw new Error('Tu sesión venció y el pedido no se envió. Recargá la página, ingresá de nuevo y volvé a cargarlo.');
        }
        // Con un 5xx puede haber quedado guardado: se conserva la clave para el próximo intento.
        if (r.status < 500) pendiente = null;
        if (r.status >= 200 && r.status < 300 && r.data.success === undefined) {
            throw new Error('El servidor respondió algo inesperado. Fijate si el pedido ya aparece antes de cargarlo de nuevo.');
        }
        return { ...r.data, success: r.status < 300 && r.data.success === true };
    }

    throw new Error('No hay conexión con el sistema. El pedido sigue acá: revisá internet y tocá Confirmar de nuevo, sin cambiarlo. Aunque ya haya llegado, no se va a duplicar.');
}

window.enviarPedido = enviarPedido;
