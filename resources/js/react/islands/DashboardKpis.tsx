import { useState } from 'react';

/** Clave de localStorage: la misma que usaba el script anterior del dashboard Blade. */
export const OCULTO_STORAGE_KEY = 'dashboard_ventas_sesion_oculto';

export interface DashboardKpisProps {
    mesasLibres: number;
    totalMesas: number;
    mesasOcupadas: number;
    pedidosPendientes: number;
    /** Monto ya formateado por el servidor (number_format): React no vuelve a formatear dinero. */
    ventasSesionTexto: string;
    sesionAbierta: boolean;
    /** null: la cuenta no puede abrir esa pantalla y la tarjeta queda sin enlace. */
    urls: { mesas: string | null; pedidos: string | null; caja: string | null };
}

function leerOculto(): boolean {
    try {
        return window.localStorage.getItem(OCULTO_STORAGE_KEY) === '1';
    } catch {
        return false;
    }
}

function guardarOculto(oculto: boolean): void {
    try {
        window.localStorage.setItem(OCULTO_STORAGE_KEY, oculto ? '1' : '0');
    } catch {
        // sin storage (modo privado, etc.) la preferencia dura solo la vista actual
    }
}

/**
 * Fila de KPI del dashboard. Mantiene las mismas clases (.sc, .si, .sl, .sv) que las tarjetas Blade,
 * así que el aspecto no cambia. El enlace ocupa toda la tarjeta (stretched link); el botón del ojo
 * queda por encima para que ocultar el monto no navegue.
 */
export function DashboardKpis({
    mesasLibres,
    totalMesas,
    mesasOcupadas,
    pedidosPendientes,
    ventasSesionTexto,
    sesionAbierta,
    urls,
}: DashboardKpisProps) {
    const [oculto, setOculto] = useState<boolean>(leerOculto);

    function alternarMonto() {
        const siguiente = !oculto;
        guardarOculto(siguiente);
        setOculto(siguiente);
    }

    return (
        <>
            <div className="sc">
                <div className="si"><i className="bi bi-table" aria-hidden="true" /></div>
                <div className="sl">Mesas disponibles</div>
                <div className="sv">
                    {mesasLibres} <span>de {totalMesas}</span>
                </div>
                <span className="badge bg-green">
                    <i className="bi bi-circle-fill ds-dot" aria-hidden="true" />
                    {mesasOcupadas} ocupadas
                </span>
                {urls.mesas && <a className="ds-stat-link" href={urls.mesas} aria-label="Mesas disponibles" />}
            </div>

            <div className="sc">
                <div className="si"><i className="bi bi-receipt" aria-hidden="true" /></div>
                <div className="sl">Pedidos pendientes</div>
                <div className="sv">{pedidosPendientes}</div>
                <span className="badge bg-teal">En proceso</span>
                {urls.pedidos && <a className="ds-stat-link" href={urls.pedidos} aria-label="Pedidos pendientes" />}
            </div>

            <div className="sc">
                <div className="sl flex ia jb g2">
                    <span>Ventas de sesión</span>
                    <button
                        type="button"
                        className="btn btn-g btn-sm p-0 min-w-auto ds-stat-toggle"
                        onClick={alternarMonto}
                        aria-pressed={oculto}
                        aria-label="Mostrar u ocultar monto de ventas"
                        title={oculto ? 'Mostrar monto' : 'Ocultar monto'}
                    >
                        <i className={oculto ? 'bi bi-eye-slash' : 'bi bi-eye'} aria-hidden="true" />
                    </button>
                </div>
                <div className={oculto ? 'sv ds-concealed' : 'sv'} aria-hidden={oculto}>
                    ${ventasSesionTexto}
                </div>
                <span className={sesionAbierta ? 'badge bg-green' : 'badge bg-gray'}>
                    <i className="bi bi-circle-fill ds-dot" aria-hidden="true" />
                    {sesionAbierta ? 'Caja abierta' : 'Caja cerrada'}
                </span>
                {urls.caja && <a className="ds-stat-link" href={urls.caja} aria-label="Ventas de sesión" />}
            </div>
        </>
    );
}
