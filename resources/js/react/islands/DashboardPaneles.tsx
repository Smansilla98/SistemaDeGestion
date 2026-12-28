import { useEffect, useRef, useState } from 'react';

/**
 * Paneles del dashboard: pedidos recientes, top productos, ventas por mozo, ingresos por método,
 * mesas activas y alertas de stock. Los datos llegan ya formateados desde App\Support\DashboardPanels.
 * Solo se dibuja: no hay cálculos ni formatos acá.
 */

export interface PedidoReciente {
    numero: string;
    url: string;
    mesa: string | null;
    cliente: string | null;
    mozo: string;
    estado: string;
    /** Estado en palabras («En curso», «Entregado»…). */
    estadoTexto?: string;
    estadoClase: string;
    total: string;
    fecha: string;
    hora?: string;
}

export interface TopProducto {
    nombre: string;
    cantidad: number;
    puesto: number;
    clase: string;
}

export interface VentaMozo {
    nombre: string;
    pagos: number;
    total: string;
}

export interface IngresoMetodo {
    metodo: string;
    icono: string;
    total: string;
}

export interface MesaActiva {
    numero: string | number;
    mozo: string | null;
    sector: string | null;
    inicio: string | null;
}

export interface ProductoSinStock {
    nombre: string;
    categoria: string;
}

export interface ProductoStockBajo {
    nombre: string;
    stock: number;
    minimo: number;
}

export interface DashboardPanelesProps {
    urls: { pedidos: string; mesas: string };
    pedidos: PedidoReciente[];
    topProductos: TopProducto[];
    mozos: VentaMozo[];
    metodos: IngresoMetodo[];
    mesasActivas: MesaActiva[];
    sinStock: ProductoSinStock[];
    stockBajo: ProductoStockBajo[];
}

function DetallePedido({ pedido, alCerrar }: { pedido: PedidoReciente; alCerrar: () => void }) {
    const cerrarRef = useRef<HTMLButtonElement>(null);

    useEffect(() => {
        const anterior = document.activeElement as HTMLElement | null;
        cerrarRef.current?.focus();
        const alTeclear = (e: KeyboardEvent) => { if (e.key === 'Escape') alCerrar(); };
        document.addEventListener('keydown', alTeclear);
        return () => {
            document.removeEventListener('keydown', alTeclear);
            anterior?.focus();
        };
    }, [alCerrar]);

    const lugar = pedido.mesa ?? pedido.cliente ?? 'Pedido rápido';

    return (
        <div className="pos-modal" role="presentation" onClick={(e) => { if (e.target === e.currentTarget) alCerrar(); }}>
            <div className="pos-modal__caja" role="dialog" aria-modal="true" aria-labelledby="posModalTitulo">
                <div className="pos-modal__cabeza">
                    <div>
                        <span className="pos-modal__numero">{pedido.numero}</span>
                        <h2 id="posModalTitulo" className="pos-modal__titulo">{lugar}</h2>
                    </div>
                    <button ref={cerrarRef} type="button" className="pos-modal__x" onClick={alCerrar} aria-label="Cerrar detalle">
                        <i className="bi bi-x-lg" aria-hidden="true" />
                    </button>
                </div>
                <dl className="pos-modal__datos">
                    <div><dt>Mozo</dt><dd>{pedido.mozo}</dd></div>
                    <div><dt>Estado</dt><dd><span className={`badge ${pedido.estadoClase}`}>{pedido.estadoTexto ?? pedido.estado}</span></dd></div>
                    <div><dt>Fecha y hora</dt><dd>{pedido.fecha}</dd></div>
                    <div className="pos-modal__total"><dt>Total</dt><dd>${pedido.total}</dd></div>
                </dl>
                <div className="pos-modal__acciones">
                    <button type="button" className="btn pos-btn-suave" onClick={alCerrar}>Cerrar</button>
                    <a href={pedido.url} className="btn btn-primary">Abrir pedido</a>
                </div>
            </div>
        </div>
    );
}

function PedidosRecientes({ pedidos, urlPedidos }: { pedidos: PedidoReciente[]; urlPedidos: string }) {
    const [abierto, setAbierto] = useState<PedidoReciente | null>(null);

    return (
        <div className="card pos-panel">
            <div className="ch">
                <div className="ch-t"><span className="pos-panel__icono" aria-hidden="true"><i className="bi bi-clipboard-check" /></span> Pedidos recientes</div>
                <a href={urlPedidos} className="btn btn-o btn-sm">Ver todos</a>
            </div>
            {pedidos.length > 0 ? (
                <div className="tw">
                    <table className="table pos-tabla">
                        <thead>
                            <tr>
                                <th>Número</th>
                                <th>Mesa o cliente</th>
                                <th className="pos-col-mozo">Mozo</th>
                                <th>Estado</th>
                                <th>Total</th>
                                <th className="text-end">Hora</th>
                            </tr>
                        </thead>
                        <tbody>
                            {pedidos.map((p) => (
                                <tr key={p.numero} className="pos-tabla__fila" onClick={() => setAbierto(p)}>
                                    <td className="td-b">
                                        <button type="button" className="pos-tabla__numero" onClick={(e) => { e.stopPropagation(); setAbierto(p); }} aria-label={`Ver detalle del pedido ${p.numero}`}>
                                            {p.numero}
                                        </button>
                                    </td>
                                    <td>
                                        {p.mesa ? p.mesa : p.cliente ? p.cliente : <span className="text-muted">Pedido rápido</span>}
                                    </td>
                                    <td className="pos-col-mozo">{p.mozo}</td>
                                    <td><span className={`badge ${p.estadoClase}`}>{p.estadoTexto ?? p.estado}</span></td>
                                    <td className="td-amt text-nowrap">${p.total}</td>
                                    <td className="td-mono text-sm text-end text-nowrap">{p.hora ?? p.fecha}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            ) : (
                <div className="empty">
                    <i className="bi bi-inbox" aria-hidden="true" />
                    <div className="empty-t">Todavía no hay pedidos hoy</div>
                    <div className="empty-s">Aparecen acá apenas se toma el primero.</div>
                </div>
            )}
            {abierto ? <DetallePedido pedido={abierto} alCerrar={() => setAbierto(null)} /> : null}
        </div>
    );
}

function TopProductos({ productos }: { productos: TopProducto[] }) {
    return (
        <div className="card pos-panel">
            <div className="ch">
                <div className="ch-t"><span className="pos-panel__icono pos-panel__icono--amber" aria-hidden="true"><i className="bi bi-star" /></span> Top productos hoy</div>
            </div>
            <div className="cb ds-dash-cuerpo-compacto">
                {productos.length > 0 ? (
                    productos.map((p) => (
                        <div className="top-product" key={p.puesto}>
                            <div className={`tp-rank ${p.clase}`}>{p.puesto}</div>
                            <div className="tp-name">{p.nombre}</div>
                            <div className="tp-count">×{p.cantidad}</div>
                        </div>
                    ))
                ) : (
                    <div className="empty ds-dash-vacio"><div className="empty-t">Sin ventas todavía</div></div>
                )}
            </div>
        </div>
    );
}

function VentasPorMozo({ mozos }: { mozos: VentaMozo[] }) {
    return (
        <div className="card">
            <div className="ch">
                <div className="ch-t"><i className="bi bi-person-badge" aria-hidden="true" /> Ventas por mozo hoy</div>
            </div>
            <div className="cb ds-dash-sin-padding">
                {mozos.map((m, i) => (
                    <div className="ds-dash-fila" key={m.nombre}>
                        <div className="ds-dash-rank">{i + 1}</div>
                        <div className="ds-dash-fila__texto">
                            <div className="ds-dash-fila__nombre">{m.nombre}</div>
                            <div className="ds-dash-fila__sub">{m.pagos} pagos</div>
                        </div>
                        <span className="badge bg-teal font-mono">${m.total}</span>
                    </div>
                ))}
            </div>
        </div>
    );
}

function IngresosPorMetodo({ metodos }: { metodos: IngresoMetodo[] }) {
    return (
        <div className="card">
            <div className="ch">
                <div className="ch-t"><i className="bi bi-wallet2" aria-hidden="true" /> Cobros por medio de pago hoy</div>
            </div>
            <div className="cb ds-dash-sin-padding">
                {metodos.map((m) => (
                    <div className="ds-dash-fila" key={m.metodo}>
                        <div className="ds-dash-metodo">
                            <i className={`bi ${m.icono}`} aria-hidden="true" />
                            {m.metodo}
                        </div>
                        <span className="badge bg-green font-mono">${m.total}</span>
                    </div>
                ))}
            </div>
        </div>
    );
}

function MesasActivas({ mesas, urlMesas }: { mesas: MesaActiva[]; urlMesas: string }) {
    return (
        <div className="card mt4">
            <div className="ch">
                <div className="ch-t"><i className="bi bi-table" aria-hidden="true" /> Mesas ocupadas</div>
                <a href={urlMesas} className="btn btn-o btn-sm">Ver todas</a>
            </div>
            <div className="cb">
                <div className="ds-dash-mesas">
                    {mesas.map((m) => (
                        <div className="ds-dash-mesa" key={String(m.numero)}>
                            <div className="ds-dash-mesa__titulo">Mesa {m.numero}</div>
                            {m.mozo ? <div className="text-sm text-muted">{m.mozo}</div> : null}
                            {m.sector ? <div className="text-sm text-muted">{m.sector}</div> : null}
                            {m.inicio ? <div className="text-sm text-muted">{m.inicio}</div> : null}
                        </div>
                    ))}
                </div>
            </div>
        </div>
    );
}

function AlertasStock({ sinStock, stockBajo }: { sinStock: ProductoSinStock[]; stockBajo: ProductoStockBajo[] }) {
    return (
        <div className="ds-dash-grid-alertas">
            {sinStock.length > 0 ? (
                <div className="card ds-dash-alerta ds-dash-alerta--danger">
                    <div className="ch">
                        <div className="ch-t"><i className="bi bi-exclamation-triangle-fill ds-dash-icono--danger" aria-hidden="true" /> Productos sin stock</div>
                        <span className="badge bg-red">{sinStock.length}</span>
                    </div>
                    <div className="cb">
                        {sinStock.map((p) => (
                            <div className="ds-dash-stock" key={p.nombre}>
                                <div>
                                    <div className="font-600">{p.nombre}</div>
                                    <small className="text-muted">{p.categoria}</small>
                                </div>
                                <span className="badge bg-red">Sin stock</span>
                            </div>
                        ))}
                    </div>
                </div>
            ) : null}
            {stockBajo.length > 0 ? (
                <div className="card ds-dash-alerta ds-dash-alerta--warning">
                    <div className="ch">
                        <div className="ch-t"><i className="bi bi-exclamation-circle ds-dash-icono--warning" aria-hidden="true" /> Productos con stock bajo</div>
                        <span className="badge bg-amber">{stockBajo.length}</span>
                    </div>
                    <div className="cb">
                        {stockBajo.map((p) => (
                            <div className="ds-dash-stock" key={p.nombre}>
                                <div>
                                    <div className="font-600">{p.nombre}</div>
                                    <small className="text-muted">Stock: {p.stock} (mín: {p.minimo})</small>
                                </div>
                                <span className="badge bg-amber">{p.stock}</span>
                            </div>
                        ))}
                    </div>
                </div>
            ) : null}
        </div>
    );
}

export function DashboardPaneles({ urls, pedidos, topProductos, mozos, metodos, mesasActivas, sinStock, stockBajo }: DashboardPanelesProps) {
    return (
        <>
            <div className="dashboard-grid">
                <PedidosRecientes pedidos={pedidos} urlPedidos={urls.pedidos} />
                <TopProductos productos={topProductos} />
            </div>

            {mozos.length > 0 || metodos.length > 0 ? (
                <div className="grid2 mt4">
                    {mozos.length > 0 ? <VentasPorMozo mozos={mozos} /> : null}
                    {metodos.length > 0 ? <IngresosPorMetodo metodos={metodos} /> : null}
                </div>
            ) : null}

            {mesasActivas.length > 0 ? <MesasActivas mesas={mesasActivas} urlMesas={urls.mesas} /> : null}

            {sinStock.length > 0 || stockBajo.length > 0 ? (
                <div className="mt4">
                    <AlertasStock sinStock={sinStock} stockBajo={stockBajo} />
                </div>
            ) : null}
        </>
    );
}
