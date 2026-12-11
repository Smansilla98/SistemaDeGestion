import { fixture } from '@/test/helpers';
import { zList } from '@/core/schemas/common';

import { categorySchema, discountTypeSchema, normalizeSearch, productSchema, sellableOptions } from '../api';

const data = (name: string) => fixture<{ data: unknown }>(name).data;

describe('catálogo', () => {
  it('productos reales → opciones vendibles con stock', () => {
    const products = zList(productSchema).parse(data('products_200'));
    const agua = products.find((p) => p.name === 'Agua Mineral')!;
    expect(agua.price).toBe(35000);
    expect(agua.hasStock).toBe(true);
    const opts = sellableOptions(products, new Map([[agua.id, 0]]));
    expect(opts.find((o) => o.product.id === agua.id)!.outOfStock).toBe(true);
    expect(opts.every((o) => o.product.type !== 'INSUMO')).toBe(true);
  });

  it('un producto con variantes se vende por variante', () => {
    const [pizza] = zList(productSchema).parse([
      { id: 9, name: 'Pizza', price: '0.00', has_stock: false, is_active: true, variants: [{ id: 1, name: 'Napolitana', price: '12000.00', kind: 'VARIANT' }, { id: 2, name: 'Muzza', price: '10000.00', kind: 'VARIANT' }] },
    ]);
    const opts = sellableOptions([pizza!]);
    expect(opts.map((o) => [o.key, o.name, o.price])).toEqual([
      ['9:1', 'Pizza · Napolitana', 1200000],
      ['9:2', 'Pizza · Muzza', 1000000],
    ]);
  });

  it('categorías y descuentos reales', () => {
    expect(zList(categorySchema).parse(data('categories_200')).length).toBeGreaterThan(0);
    const d = zList(discountTypeSchema).parse(data('discounts_200'));
    expect(d[0]).toMatchObject({ name: 'Alumno UNLA', percentage: 20 });
  });

  it('búsqueda sin acentos', () => {
    expect(normalizeSearch('  Ensalada CÉSAR ')).toBe('ensalada cesar');
  });
});
