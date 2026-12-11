/**
 * Puente de impresión: imprime en ESTE equipo los pedidos que pide la app móvil.
 * Es opt-in por equipo (botón "Impresión"): solo imprime el equipo que tiene la impresora.
 * Un trabajo lo toma un solo equipo (el primero que lo reclama), así no se imprime dos veces.
 */
const STORAGE_KEY = 'conurbania.print-bridge';
const POLL_MS = 4000;
const PRINT_WAIT_MS = 4000;

let busy = false;

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const encendido = () => localStorage.getItem(STORAGE_KEY) === '1';

function imprimirEnIframe(url) {
    return new Promise((resolve) => {
        const frame = document.createElement('iframe');
        frame.setAttribute('aria-hidden', 'true');
        frame.style.cssText = 'position:fixed;width:0;height:0;border:0;right:0;bottom:0;';
        frame.onload = () => setTimeout(() => { frame.remove(); resolve(); }, PRINT_WAIT_MS);
        frame.src = url;
        document.body.appendChild(frame);
    });
}

async function procesarTrabajo(job) {
    const reclamo = await fetch(`/print-jobs/${job.id}/claim`, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' },
        credentials: 'same-origin',
    });
    if (!reclamo.ok) return; // otro equipo lo tomó

    const { url } = await reclamo.json();
    await imprimirEnIframe(url);

    await fetch(`/print-jobs/${job.id}/printed`, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' },
        credentials: 'same-origin',
    });
}

async function sondear() {
    if (busy || !encendido()) return;
    busy = true;
    try {
        const res = await fetch('/print-jobs/pending', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) return;
        const { jobs } = await res.json();
        for (const job of jobs) {
            await procesarTrabajo(job);
        }
    } catch (_) {
        // Sin red: se reintenta en el próximo ciclo.
    } finally {
        busy = false;
    }
}

function pintarBoton(boton) {
    const activo = encendido();
    const texto = activo ? 'Impresión: encendida' : 'Impresión: apagada';
    boton.querySelector('span').textContent = texto;
    boton.title = texto + ' (imprime en este equipo los pedidos de la app)';
    boton.classList.toggle('btn-success', activo);
    boton.classList.toggle('btn-outline-secondary', !activo);
}

document.addEventListener('DOMContentLoaded', () => {
    const boton = document.getElementById('print-bridge-toggle');
    if (!boton) return; // solo para usuarios logueados (ver layout)

    pintarBoton(boton);
    boton.addEventListener('click', () => {
        localStorage.setItem(STORAGE_KEY, encendido() ? '0' : '1');
        pintarBoton(boton);
        if (encendido()) sondear();
    });

    setInterval(sondear, POLL_MS);
    sondear();
});
