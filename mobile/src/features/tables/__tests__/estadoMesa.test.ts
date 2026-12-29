import { tableSchema } from '../api';
import { tableDetail } from '../components/TableCard';
import { pideCuenta, tablesSummary } from '../status';

/** Campos que suma `GET /tables` para el rediseño: ocupada desde, pide la cuenta y lo consumido. */
const ahora = new Date('2026-12-29T13:00:00-03:00').getTime();
const mesa = (extra: Record<string, unknown>) => tableSchema.parse({ id: 1, number: '7', status: 'OCUPADA', ...extra });

describe('estado de cada mesa', () => {
  it('lee los campos nuevos y los deja en null si no vienen (API vieja)', () => {
    const nueva = mesa({ occupied_since: '2026-12-29T12:15:00-03:00', bill_requested_at: null, open_total: '4000.50' });
    expect(nueva).toMatchObject({ occupiedSince: '2026-12-29T12:15:00-03:00', billRequestedAt: null, openTotal: 400050 });
    expect(mesa({})).toMatchObject({ occupiedSince: null, billRequestedAt: null, openTotal: null });
  });

  it('ocupada muestra hace cuánto', () => {
    expect(tableDetail(mesa({ occupied_since: '2026-12-29T12:15:00-03:00' }), ahora)).toBe('45 min');
  });

  it('si pidió la cuenta muestra lo que lleva consumido', () => {
    const t = mesa({ occupied_since: '2026-12-29T12:15:00-03:00', bill_requested_at: '2026-12-29T12:58:00-03:00', open_total: 38400 });
    expect(pideCuenta(t)).toBe(true);
    expect(tableDetail(t, ahora)).toBe('$ 38.400');
  });

  it('pidió la cuenta sin consumo: lo dice en palabras', () => {
    expect(tableDetail(mesa({ bill_requested_at: '2026-12-29T12:58:00-03:00', open_total: 0 }), ahora)).toBe('Pide la cuenta');
  });

  it('libre o sin datos de sesión muestra el estado', () => {
    expect(tableDetail(tableSchema.parse({ id: 2, number: '8', status: 'LIBRE' }), ahora)).toBe('Libre');
    expect(tableDetail(mesa({}), ahora)).toBe('Ocupada');
  });

  it('el resumen del salón cuenta las que piden la cuenta', () => {
    const mesas = [
      tableSchema.parse({ id: 1, number: '1', status: 'LIBRE' }),
      mesa({ id: 2 }),
      mesa({ id: 3, bill_requested_at: '2026-12-29T12:58:00-03:00' }),
    ];
    expect(tablesSummary(mesas)).toBe('1 libre · 2 ocupadas · 1 pide la cuenta');
  });
});
