import { fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { DashboardKpis, OCULTO_STORAGE_KEY, type DashboardKpisProps } from './DashboardKpis';

const props: DashboardKpisProps = {
    mesasLibres: 4,
    totalMesas: 10,
    mesasOcupadas: 6,
    pedidosPendientes: 3,
    ventasSesionTexto: '1.250',
    sesionAbierta: true,
    urls: { mesas: '/mesas', pedidos: '/pedidos', caja: '/caja' },
};

/** localStorage en memoria: el de jsdom de este entorno no expone clear(). */
function memoriaStorage(): Storage {
    const datos = new Map<string, string>();
    return {
        get length() { return datos.size; },
        clear: () => datos.clear(),
        getItem: (k: string) => (datos.has(k) ? datos.get(k)! : null),
        setItem: (k: string, v: string) => { datos.set(k, String(v)); },
        removeItem: (k: string) => { datos.delete(k); },
        key: (i: number) => Array.from(datos.keys())[i] ?? null,
    } as Storage;
}

describe('DashboardKpis', () => {
    beforeEach(() => {
        Object.defineProperty(window, 'localStorage', { value: memoriaStorage(), configurable: true });
    });
    afterEach(() => window.localStorage.clear());

    it('muestra las cifras que llegan por props sin reformatearlas', () => {
        const { container } = render(<DashboardKpis {...props} />);

        expect(screen.getByText('6 ocupadas')).toBeInTheDocument();
        expect(screen.getByText('3')).toBeInTheDocument();
        expect(screen.getByText('$1.250')).toBeInTheDocument();
        expect(screen.getByText('Caja abierta')).toBeInTheDocument();
    });

    it('muestra el stock bajo como cuarta tarjeta con su aviso', () => {
        render(<DashboardKpis {...props} bajoStock={3} urls={{ ...props.urls, stock: '/stock' }} />);

        expect(screen.getByText('Productos bajo stock')).toBeInTheDocument();
        expect(screen.getByText('Requiere atención')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Productos bajo stock' })).toHaveAttribute('href', '/stock');
    });

    it('sin stock bajo avisa que está todo en orden', () => {
        render(<DashboardKpis {...props} bajoStock={0} />);

        expect(screen.getByText('Todo en orden')).toBeInTheDocument();
    });

    it('enlaza cada tarjeta a su ruta', () => {
        render(<DashboardKpis {...props} />);

        expect(screen.getByRole('link', { name: 'Mesas disponibles' })).toHaveAttribute('href', '/mesas');
        expect(screen.getByRole('link', { name: 'Pedidos pendientes' })).toHaveAttribute('href', '/pedidos');
        expect(screen.getByRole('link', { name: 'Ventas de sesión' })).toHaveAttribute('href', '/caja');
    });

    it('oculta el monto al tocar el ojo y guarda la preferencia', () => {
        render(<DashboardKpis {...props} />);
        const boton = screen.getByRole('button', { name: 'Mostrar u ocultar monto de ventas' });
        const monto = screen.getByText('$1.250');

        expect(boton).toHaveAttribute('aria-pressed', 'false');
        fireEvent.click(boton);

        expect(boton).toHaveAttribute('aria-pressed', 'true');
        expect(monto).toHaveClass('ds-concealed');
        expect(monto).toHaveAttribute('aria-hidden', 'true');
        expect(window.localStorage.getItem(OCULTO_STORAGE_KEY)).toBe('1');
    });

    it('arranca oculto si la preferencia guardada lo indica y vuelve a mostrar', () => {
        window.localStorage.setItem(OCULTO_STORAGE_KEY, '1');
        render(<DashboardKpis {...props} />);
        const boton = screen.getByRole('button', { name: 'Mostrar u ocultar monto de ventas' });
        const monto = screen.getByText('$1.250');

        expect(monto).toHaveClass('ds-concealed');
        fireEvent.click(boton);

        expect(monto).not.toHaveClass('ds-concealed');
        expect(window.localStorage.getItem(OCULTO_STORAGE_KEY)).toBe('0');
    });

    it('sin permiso la tarjeta no lleva a una pantalla prohibida', () => {
        render(<DashboardKpis {...props} urls={{ mesas: null, pedidos: '/pedidos', caja: null }} />);

        expect(screen.getAllByRole('link')).toHaveLength(1);
    });
});
