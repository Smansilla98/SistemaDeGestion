import { act } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { mountIslands, parseProps } from './mount';

function host(name: string, props?: string): HTMLElement {
    const el = document.createElement('div');
    el.dataset.reactIsland = name;
    if (props !== undefined) el.dataset.reactProps = props;
    document.body.appendChild(el);
    return el;
}

afterEach(() => {
    document.body.innerHTML = '';
    vi.restoreAllMocks();
});

describe('parseProps', () => {
    it('acepta un objeto JSON', () => {
        expect(parseProps('{"id":3,"titulo":"Mesas"}')).toEqual({ id: 3, titulo: 'Mesas' });
    });

    it('un JSON inválido o un arreglo devuelve props vacías y avisa', () => {
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
        expect(parseProps('{roto')).toEqual({});
        expect(parseProps('[1,2]')).toEqual({});
        expect(warn).toHaveBeenCalledTimes(2);
    });

    it('sin atributo devuelve props vacías sin avisar', () => {
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
        expect(parseProps(undefined)).toEqual({});
        expect(warn).not.toHaveBeenCalled();
    });
});

describe('mountIslands', () => {
    it('monta el componente registrado con sus props', async () => {
        const el = host('saludo', '{"nombre":"Ana"}');
        const Saludo = ({ nombre }: { nombre: string }) => <p>Hola {nombre}</p>;

        await act(async () => {
            mountIslands(document, { saludo: Saludo });
        });

        expect(el.textContent).toBe('Hola Ana');
        expect(el.hasAttribute('data-react-mounted')).toBe(true);
    });

    it('no vuelve a montar una isla ya montada', async () => {
        const el = host('contador');
        let renders = 0;
        const Contador = () => {
            renders += 1;
            return <span>x</span>;
        };

        await act(async () => {
            mountIslands(document, { contador: Contador });
            mountIslands(document, { contador: Contador });
        });

        expect(renders).toBe(1);
        expect(el.textContent).toBe('x');
    });

    it('una isla desconocida se ignora con aviso y no rompe el resto', async () => {
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
        host('no-existe');
        const ok = host('ok');

        await act(async () => {
            mountIslands(document, { ok: () => <b>listo</b> });
        });

        expect(warn).toHaveBeenCalledWith(expect.stringContaining('no-existe'));
        expect(ok.textContent).toBe('listo');
    });

    it('un error dentro de una isla muestra el aviso sin tumbar la página', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        const el = host('roto');
        const Roto = (): never => {
            throw new Error('falla');
        };

        await act(async () => {
            mountIslands(document, { roto: Roto });
        });

        expect(el.textContent).toContain('Este módulo no pudo cargarse');
    });
});
