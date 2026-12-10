import { cierreSchema } from '../api';

describe('cierre de mesa', () => {
  it('pedidos cerrados con totales en centavos', () => {
    const c = cierreSchema.parse({
      table: { id: 1, number: 'Barra 1' },
      orders: [{ id: 7, number: 'ORD-2026-0007', total: 1860.5, items_count: 3, closed_at: '2026-12-10T22:10:00-03:00' }],
      total: 1860.5,
    });
    expect(c.orders[0]).toMatchObject({ number: 'ORD-2026-0007', total: 186050, items_count: 3 });
    expect(c.total).toBe(186050);
  });
  it('mesa sin cierres (respuesta real)', () => {
    expect(cierreSchema.parse({ table: { id: 1, number: 'Barra 1' }, orders: [], total: 0 })).toEqual({ table: { id: 1, number: 'Barra 1' }, orders: [], total: 0 });
  });
});
