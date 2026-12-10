import { productSchema } from '@/features/catalog/api';
import { fixture } from '@/test/helpers';

import { catalogItemSchema } from '../../catalog/admin';
import { marginOf, priceFromMargin, pricingRowSchema } from '../api';

const data = (name: string) => fixture<{ data: unknown }>(name).data;

describe('productos (respuestas reales)', () => {
  it('detalle con precio decimal → centavos', () => {
    expect(productSchema.parse(data('product_show_200'))).toMatchObject({ id: 1, name: 'Ensalada César', price: 85000, hasStock: false, variants: [] });
  });
  it('matriz de precios', () => {
    const rows = (data('products_bulk_pricing_200') as { rows: unknown[] }).rows.map((r) => pricingRowSchema.parse(r));
    expect(rows[0]).toMatchObject({ name: 'Agua Mineral', price: 35000, cost_price: null, profit_margin: null });
  });
  it('descuentos del catálogo', () => {
    const d = (data('catalog_discounts_200') as unknown[]).map((x) => catalogItemSchema.parse(x));
    expect(d[0]).toMatchObject({ name: 'Alumno UNLA', percentage: 20, is_active: true });
  });
});

describe('precios (espejo de ProductPricingService)', () => {
  it('margen sobre costo con 2 decimales', () => {
    expect(marginOf(100000, 150000)).toBe(50);
    expect(marginOf(30000, 35000)).toBe(16.67);
    expect(marginOf(null, 1000)).toBeNull();
  });
  it('precio desde costo y margen al centavo', () => {
    expect(priceFromMargin(100000, 50)).toBe(150000);
    expect(priceFromMargin(33333, 10)).toBe(36666);
  });
});
