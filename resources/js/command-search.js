/**
 * Buscador de módulos (Ctrl+K / ⌘K).
 * Toma los módulos del menú lateral (ya filtrado por permisos) y suma los
 * accesos directos que manda el servidor. Flechas para moverse, Enter abre, Esc cierra.
 */
const ALIAS = {
    Inicio: 'pagina principal dashboard home tablero resumen',
    'Página Principal': 'inicio dashboard home tablero resumen',
    Mesas: 'salon',
    Pedidos: 'comandas ordenes',
    Caja: 'cobrar arqueo cierre turno',
    Descuentos: 'promociones',
    Productos: 'carta menu precios',
    Stock: 'inventario insumos',
    Usuarios: 'personal empleados cuentas roles',
    Sucursales: 'locales',
    Eventos: 'agenda shows fechas',
    'Actividades Recurrentes': 'fijas semanales',
    Agenda: 'calendario',
    Talleres: 'cursos clases inscripciones',
    'Conur TV': 'radio grilla programas emisiones operadores',
    'Mi panel Conur TV': 'radio mis emisiones mis horas',
    Contactos: 'personas publico base',
    Formularios: 'inscripcion encuesta',
    Comunicaciones: 'campañas difusion mails whatsapp',
    Emprendedores: 'mercado feria',
    'Talleres y eventos': 'finanzas ingresos gastos',
    'Gastos fijos': 'alquiler servicios',
    Reportes: 'estadisticas ventas informes',
    Mensajes: 'chat',
    'Manual de uso': 'ayuda',
};

const ORDEN = ['Acciones', 'Operaciones', 'Restaurante', 'Planificación', 'Comunidad', 'Finanzas', 'General'];

function normalizar(s) {
    return String(s || '')
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .trim();
}

function esc(s) {
    return String(s || '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
}

function modulosDelMenu() {
    const items = [];
    let grupo = 'General';
    document.querySelectorAll('.sb-nav > *').forEach((el) => {
        if (el.classList.contains('sb-label')) {
            grupo = el.textContent.trim() || 'General';
            return;
        }
        if (el.classList.contains('sb-div')) {
            grupo = 'General';
            return;
        }
        if (el.tagName !== 'A' || !el.classList.contains('sb-link')) return;
        const span = el.querySelector('span:not(.sb-badge)');
        const label = (span ? span.textContent : el.textContent).trim();
        const href = el.getAttribute('href');
        if (!label || !href || href === '#') return;
        const ico = el.querySelector('i.bi');
        const icon = ico ? [...ico.classList].find((c) => c.startsWith('bi-')) : 'bi-box';
        items.push({ label, href, icon, group: grupo, keywords: ALIAS[label] || '' });
    });
    return items;
}

function puntaje(item, q) {
    const label = normalizar(item.label);
    if (label.startsWith(q)) return 0;
    if (label.split(/\s+/).some((w) => w.startsWith(q))) return 1;
    if (label.includes(q)) return 2;
    if (normalizar(item.group).includes(q)) return 3;
    if (normalizar(item.keywords).split(/\s+/).some((w) => w.startsWith(q))) return 4;
    return -1;
}

function init() {
    const wrap = document.querySelector('[data-cmd-search]');
    if (!wrap) return;
    const input = wrap.querySelector('[data-cmd-search-input]');
    const box = wrap.querySelector('[data-cmd-search-results]');
    const toggle = document.querySelector('[data-cmd-search-toggle]');
    const kbd = wrap.querySelector('[data-cmd-search-kbd]');
    if (!input || !box) return;

    if (kbd && /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent)) kbd.textContent = '⌘ K';

    let acciones = [];
    try {
        acciones = JSON.parse(wrap.querySelector('[data-cmd-search-data]')?.textContent || '[]');
    } catch (e) {
        acciones = [];
    }
    const todos = modulosDelMenu().concat(acciones);
    let activo = -1;

    function buscar(texto) {
        const q = normalizar(texto);
        if (!q) return todos.filter((it) => it.group !== 'Acciones').slice(0, 10).concat(acciones.slice(0, 4));
        return todos
            .map((it) => ({ it, p: puntaje(it, q) }))
            .filter((x) => x.p >= 0)
            .sort((a, b) => a.p - b.p)
            .map((x) => x.it)
            .slice(0, 14);
    }

    function marcar(i) {
        const opts = box.querySelectorAll('[data-cmd-option]');
        if (!opts.length) {
            activo = -1;
            input.removeAttribute('aria-activedescendant');
            return;
        }
        activo = (i + opts.length) % opts.length;
        opts.forEach((el, j) => {
            const on = j === activo;
            el.classList.toggle('is-active', on);
            el.setAttribute('aria-selected', on ? 'true' : 'false');
            if (on) {
                input.setAttribute('aria-activedescendant', el.id);
                el.scrollIntoView({ block: 'nearest' });
            }
        });
    }

    function render() {
        const hits = buscar(input.value);
        activo = -1;
        if (!hits.length) {
            box.innerHTML = '<div class="tb-search__empty" role="status">Sin resultados. Probá con otro nombre.</div>';
        } else {
            const grupos = {};
            hits.forEach((it) => (grupos[it.group] = grupos[it.group] || []).push(it));
            const nombres = Object.keys(grupos).sort((a, b) => {
                const ia = ORDEN.indexOf(a), ib = ORDEN.indexOf(b);
                return (ia < 0 ? 50 : ia) - (ib < 0 ? 50 : ib);
            });
            // Con texto, el grupo del mejor resultado va primero.
            if (input.value.trim()) nombres.sort((a, b) => hits.findIndex((h) => h.group === a) - hits.findIndex((h) => h.group === b));
            let n = 0;
            box.innerHTML = nombres
                .map((g) => '<div class="tb-search__group" role="presentation">' + esc(g) + '</div>' + grupos[g]
                    .map((it) => '<a class="tb-search__item" role="option" aria-selected="false" data-cmd-option id="cmd-opt-' + n++ + '" href="' + esc(it.href) + '">'
                        + '<i class="bi ' + esc(it.icon || 'bi-box') + '" aria-hidden="true"></i><span>' + esc(it.label) + '</span></a>')
                    .join(''))
                .join('');
        }
        box.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        if (input.value.trim()) marcar(0);
    }

    function abrir() {
        wrap.classList.add('is-open');
        input.focus();
        input.select();
        render();
    }

    function cerrar() {
        box.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        wrap.classList.remove('is-open');
    }

    input.addEventListener('focus', render);
    input.addEventListener('input', render);
    input.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            e.preventDefault();
            input.value = '';
            cerrar();
            input.blur();
            return;
        }
        if (box.hidden) return;
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            marcar(activo + 1);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            marcar(activo - 1);
        } else if (e.key === 'Enter') {
            const destino = box.querySelector('[data-cmd-option].is-active') || box.querySelector('[data-cmd-option]');
            if (destino) {
                e.preventDefault();
                window.location.href = destino.getAttribute('href');
            }
        }
    });

    box.addEventListener('mousemove', (e) => {
        const opt = e.target.closest('[data-cmd-option]');
        if (opt) marcar([...box.querySelectorAll('[data-cmd-option]')].indexOf(opt));
    });

    document.addEventListener('click', (e) => {
        if (!wrap.contains(e.target) && !(toggle && toggle.contains(e.target))) cerrar();
    });

    toggle?.addEventListener('click', () => (wrap.classList.contains('is-open') ? cerrar() : abrir()));

    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && !e.altKey && !e.shiftKey && (e.key === 'k' || e.key === 'K')) {
            e.preventDefault();
            abrir();
        }
    });
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
else init();
