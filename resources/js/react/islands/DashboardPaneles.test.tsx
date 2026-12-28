import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { DashboardPaneles, type DashboardPanelesProps } from './DashboardPaneles';

const vacio: DashboardPanelesProps = {
    urls: { pedidos: '/pedidos', mesas: '/mesas' },
    pedidos: [],
    topProductos: [],
    mozos: [],
    metodos: [],
    mesasActivas: [],
    sinStock: [],
    stockBajo: [],
};

const completo: DashboardPanelesProps = {
    ...vacio,
    pedidos: [
        { numero: 'P-1', url: '/pedidos/1', mesa: 'Mesa 3', cliente: null, mozo: 'Ana', estado: 'LISTO', estadoTexto: 'Listo para entregar', estadoClase: 'bg-blue', total: '1.200,00', fecha: '07/12/2026 13:00' },
        { numero: 'P-2', url: '/pedidos/rapido/2', mesa: null, cliente: 'Luis', mozo: 'Ana', estado: 'CERRADO', estadoClase: 'bg-gray', total: '500,00', fecha: '07/12/2026 12:00' },
    ],
    topProductos: [
        { nombre: 'Café', cantidad: 9, puesto: 1, clase: '' },
        { nombre: 'Medialunas', cantidad: 5, puesto: 2, clase: 'r2' },
    ],
    mozos: [{ nombre: 'Ana', pagos: 4, total: '3.000,00' }],
    metodos: [{ metodo: 'EFECTIVO', icono: 'bi-cash', total: '3.000,00' }],
    mesasActivas: [{ numero: 3, mozo: 'Ana', sector: 'Salón', inicio: '12:30' }],
    sinStock: [{ nombre: 'Limón', categoria: 'Bebidas' }],
    stockBajo: [{ nombre: 'Harina', stock: 2, minimo: 5 }],
};

describe('DashboardPaneles', () => {
    it('muestra estados vacíos cuando no hay datos y no dibuja alertas', () => {
        render(<DashboardPaneles {...vacio} />);

        expect(screen.getByText('Todavía no hay pedidos hoy')).toBeInTheDocument();
        expect(screen.getByText('Sin ventas todavía')).toBeInTheDocument();
        expect(screen.queryByText('Productos sin stock')).not.toBeInTheDocument();
        expect(screen.queryByText('Mesas ocupadas')).not.toBeInTheDocument();
    });

    it('abre el detalle del pedido en un modal con el enlace para abrirlo', () => {
        render(<DashboardPaneles {...completo} />);

        expect(screen.getAllByText('Mesa 3').length).toBeGreaterThan(0);
        expect(screen.getByText('Luis')).toBeInTheDocument();
        expect(screen.getByText('Listo para entregar')).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: 'Ver detalle del pedido P-1' }));
        const dialogo = screen.getByRole('dialog');
        expect(dialogo).toHaveTextContent('Ana');
        expect(dialogo).toHaveTextContent('$1.200,00');
        expect(screen.getByRole('link', { name: 'Abrir pedido' })).toHaveAttribute('href', '/pedidos/1');

        fireEvent.keyDown(document, { key: 'Escape' });
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    });

    it('el pedido rápido abre su propia URL', () => {
        render(<DashboardPaneles {...completo} />);

        fireEvent.click(screen.getByRole('button', { name: 'Ver detalle del pedido P-2' }));
        expect(screen.getByRole('link', { name: 'Abrir pedido' })).toHaveAttribute('href', '/pedidos/rapido/2');
        fireEvent.click(screen.getByRole('button', { name: 'Cerrar detalle' }));
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    });

    it('usa las URLs que llegan por props para los botones "Ver todos" y "Ver todas"', () => {
        render(<DashboardPaneles {...completo} urls={{ pedidos: '/ruta/pedidos', mesas: '/ruta/mesas' }} />);

        expect(screen.getByRole('link', { name: 'Ver todos' })).toHaveAttribute('href', '/ruta/pedidos');
        expect(screen.getByRole('link', { name: 'Ver todas' })).toHaveAttribute('href', '/ruta/mesas');
    });

    it('dibuja top productos con su puesto y mozos, métodos y mesas activas', () => {
        const { container } = render(<DashboardPaneles {...completo} />);

        expect(screen.getByText('×9')).toBeInTheDocument();
        expect(container.querySelector('.tp-rank.r2')).toHaveTextContent('2');
        expect(screen.getByText('4 pagos')).toBeInTheDocument();
        expect(screen.getByText('EFECTIVO')).toBeInTheDocument();
        expect(screen.getByText('Mesa 3', { selector: '.ds-dash-mesa__titulo' })).toBeInTheDocument();
        expect(screen.getByText('Salón')).toBeInTheDocument();
    });

    it('muestra las alertas de stock con su cantidad y el mínimo', () => {
        render(<DashboardPaneles {...completo} />);

        expect(screen.getByText('Productos sin stock')).toBeInTheDocument();
        expect(screen.getByText('Sin stock')).toBeInTheDocument();
        expect(screen.getByText('Stock: 2 (mín: 5)')).toBeInTheDocument();
    });
});
