import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { Alert, Badge, Button, EmptyState, Skeleton } from './index';

describe('Button', () => {
    it('en loading queda deshabilitado y marcado como ocupado', () => {
        render(<Button loading>Guardar</Button>);
        const boton = screen.getByRole('button', { name: 'Guardar' });
        expect(boton).toBeDisabled();
        expect(boton).toHaveAttribute('aria-busy', 'true');
    });

    it('size lg agrega la clase de área táctil', () => {
        render(<Button size="lg">Cobrar</Button>);
        expect(screen.getByRole('button')).toHaveClass('ds-btn--lg');
    });

    it('dispara onClick', async () => {
        const onClick = vi.fn();
        render(<Button onClick={onClick}>Abrir</Button>);
        await userEvent.click(screen.getByRole('button', { name: 'Abrir' }));
        expect(onClick).toHaveBeenCalledOnce();
    });
});

describe('Alert y Badge', () => {
    it('un error se anuncia como alert', () => {
        render(<Alert tone="danger" title="Algo falló">Detalle</Alert>);
        expect(screen.getByRole('alert')).toHaveTextContent('Algo falló');
    });

    it('el badge aplica el tono', () => {
        render(<Badge tone="success">Libre</Badge>);
        expect(screen.getByText('Libre')).toHaveClass('ds-badge--success');
    });
});

describe('EmptyState y Skeleton', () => {
    it('muestra título, descripción y acción', () => {
        render(<EmptyState title="Sin mesas" description="Creá una mesa para empezar" action={<Button>Crear</Button>} />);
        expect(screen.getByText('Sin mesas')).toBeInTheDocument();
        expect(screen.getByText('Creá una mesa para empezar')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Crear' })).toBeInTheDocument();
    });

    it('el skeleton se anuncia como cargando', () => {
        render(<Skeleton lines={2} />);
        expect(screen.getByRole('status', { name: 'Cargando…' })).toBeInTheDocument();
    });
});
