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
    /** Productos con stock en o por debajo del mínimo. */
    bajoStock?: number;
    /** null: la cuenta no puede abrir esa pantalla y la tarjeta queda sin enlace. */
    urls: { mesas: string | null; pedidos: string | null; caja: string | null; stock?: string | null };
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
 * Fila de 4 KPI del dashboard (mesas, pedidos, ventas de la sesión y stock bajo).
 * Cada tarjeta: ícono y estado arriba, rótulo y cifra abajo. El enlace ocupa toda la tarjeta
 * (stretched link); el botón del ojo queda por encima para que ocultar el monto no navegue.
 */
export function DashboardKpis({
    mesasLibres,
    totalMesas,
    mesasOcupadas,
    pedidosPendientes,
    ventasSesionTexto,
    sesionAbierta,
    bajoStock,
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
            <div className="sc pos-kpi">
                <div className="pos-kpi__top">
                    <span className="si"><i className="bi bi-calendar-check" aria-hidden="true" /></span>
                    <span className="badge bg-green">
                        <i className="bi bi-circle-fill ds-dot" aria-hidden="true" />
                        {mesasOcupadas} ocupadas
                    </span>
                </div>
                <div className="sl">Mesas disponibles</div>
                <div className="sv">
                    {mesasLibres} <span>de {totalMesas}</span>
                </div>
                {urls.mesas && <a className="ds-stat-link" href={urls.mesas} aria-label="Mesas disponibles" />}
            </div>

            <div className="sc pos-kpi">
                <div className="pos-kpi__top">
                    <span className="si"><i className="bi bi-receipt" aria-hidden="true" /></span>
                    <span className="badge bg-teal">En curso ahora</span>
                </div>
                <div className="sl">Pedidos pendientes</div>
                <div className="sv">{pedidosPendientes}</div>
                {urls.pedidos && <a className="ds-stat-link" href={urls.pedidos} aria-label="Pedidos pendientes" />}
            </div>

            <div className="sc pos-kpi">
                <div className="pos-kpi__top">
                    <span className="si pos-kpi__si--green"><i className="bi bi-currency-dollar" aria-hidden="true" /></span>
                    <button
                        type="button"
                        className="pos-kpi__ojo ds-stat-toggle"
                        onClick={alternarMonto}
                        aria-pressed={oculto}
                        aria-label="Mostrar u ocultar monto de ventas"
                        title={oculto ? 'Mostrar monto' : 'Ocultar monto'}
                    >
                        <i className={oculto ? 'bi bi-eye-slash' : 'bi bi-eye'} aria-hidden="true" />
                    </button>
                </div>
                <div className="sl">Ventas de sesión</div>
                <div className="pos-kpi__fila">
                    <div className={oculto ? 'sv ds-concealed' : 'sv'} aria-hidden={oculto}>
                        ${ventasSesionTexto}
                    </div>
                    <span className={sesionAbierta ? 'badge pos-badge-solid-green' : 'badge bg-gray'}>
                        {sesionAbierta ? 'Caja abierta' : 'Caja cerrada'}
                    </span>
                </div>
                {urls.caja && <a className="ds-stat-link" href={urls.caja} aria-label="Ventas de sesión" />}
            </div>

            {bajoStock !== undefined ? (
                <div className="sc pos-kpi">
                    <div className="pos-kpi__top">
                        <span className={bajoStock > 0 ? 'si pos-kpi__si--red' : 'si pos-kpi__si--green'}>
                            <i className="bi bi-exclamation-triangle" aria-hidden="true" />
                        </span>
                        <span className={bajoStock > 0 ? 'badge bg-red' : 'badge bg-green'}>
                            {bajoStock > 0 ? 'Requiere atención' : 'Todo en orden'}
                        </span>
                    </div>
                    <div className="sl">Productos bajo stock</div>
                    <div className="sv">{bajoStock}</div>
                    {urls.stock ? <a className="ds-stat-link" href={urls.stock} aria-label="Productos bajo stock" /> : null}
                </div>
            ) : null}
        </>
    );
}
