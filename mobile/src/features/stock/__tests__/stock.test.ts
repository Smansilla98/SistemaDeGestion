import { fixture } from '@/test/helpers';

import { conteoSchema, movementSchema, parseCounts, resetPreviewSchema, stockRowSchema } from '../api';

const data = (name: string) => fixture<{ data: unknown }>(name).data;

describe('stock (respuestas reales)', () => {
  it('existencias con bajo mínimo', () => {
    const rows = (data('stock_200') as unknown[]).map((r) => stockRowSchema.parse(r));
    expect(rows.length).toBeGreaterThan(0);
    expect(rows[0]).toEqual(expect.objectContaining({ current_stock: expect.any(Number), is_low_stock: expect.any(Boolean) }));
  });
  it('conteo y vista previa de puesta a punto', () => {
    const c = conteoSchema.parse(data('stock_conteo_200'));
    expect(c.rows[0]).toMatchObject({ name: 'Agua Mineral', category: 'Bebidas', actual: 32 });
    const p = resetPreviewSchema.parse(data('stock_reset_preview_200'));
    expect(p.confirmation).toBe('PUESTA A PUNTO');
    expect(p.products.length).toBe(c.rows.length);
  });
  it('movimiento con compra convierte costos a centavos', () => {
    const m = movementSchema.parse({ id: 1, type: 'ENTRADA', quantity: 5, previous_stock: 1, new_stock: 6, product_id: 3, product: 'Hielo', purchase: { supplier: 'Don Pepe', unit_cost: 120.5, total_cost: 602.5 } });
    expect(m.purchase).toMatchObject({ supplier: 'Don Pepe', unit_cost: 12050, total_cost: 60250 });
  });
});

describe('parseCounts', () => {
  it('vacío = no contado; descarta y marca inválidos', () => {
    expect(parseCounts({ 1: '', 2: '0', 3: ' 12 ', 4: '1.5', 5: '-2' })).toEqual({ counts: { 2: 0, 3: 12 }, invalid: [4, 5] });
  });
});
