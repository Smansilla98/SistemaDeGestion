import { z } from 'zod';

import { fixture } from '@/test/helpers';

import { ORDER_NEXT, orderAllowsEditing, orderSchema } from '../api';
import { cartCount, cartLines, cartReducer, cartTotal, type CartItem } from '../cart';

const data = (name: string) => fixture<{ data: unknown }>(name).data;

describe('orderSchema con respuestas reales', () => {
  it('POST /orders: dinero en centavos e ítems normalizados', () => {
    const o = orderSchema.parse(data('order_create_201'));
    expect(o.number).toMatch(/^ORD-/);
    expect(o.status).toBe('ABIERTO');
    expect(o.total).toBe(205000);
    expect(o.items[0]).toMatchObject({ name: 'Ensalada César', quantity: 2, unitPrice: 85000, lineTotal: 170000, observations: 'sin sal' });
  });

  it('GET /orders/{id} viene como { order, items } y se aplana', () => {
    const o = orderSchema.parse(data('order_show_200'));
    expect(o.items).toHaveLength(3);
    expect(o.tableNumber).toBe('Barra 1');
    expect(o.waiter).toBe('Administrador');
  });

  it('POST items viene como { item, order }', () => {
    const o = orderSchema.parse(data('order_add_item_201'));
    expect(o.items.length).toBeGreaterThan(0);
    expect(o.total).toBe(270000);
  });

  it('lista paginada y anulado', () => {
    const list = z.array(orderSchema).parse(data('orders_list_200'));
    expect(list[0]).toMatchObject({ status: 'ENTREGADO', discount: 89000, total: 186000 });
    expect(orderSchema.parse(data('order_cancel_200')).status).toBe('CANCELADO');
  });

  it('transiciones espejo del backend', () => {
    expect(ORDER_NEXT.ENTREGADO).not.toContain('ENVIADO'); // el backend responde 422 TRANSITION_ERROR (fixture)
    expect(fixture<{ code: string }>('order_transition_invalid_422').code).toBe('TRANSITION_ERROR');
    expect(orderAllowsEditing('EN_PREPARACION')).toBe(true);
    expect(orderAllowsEditing('LISTO')).toBe(false);
  });
});

describe('carrito', () => {
  const pizza = { key: '5:1', productId: 5, variantId: 1, name: 'Pizza · Napolitana', price: 1200000 };
  const agua = { key: '12', productId: 12, variantId: null, name: 'Agua', price: 35000 };

  it('suma a la misma línea, separa líneas con observación y calcula total', () => {
    let s: CartItem[] = [];
    s = cartReducer(s, { type: 'add', option: pizza });
    s = cartReducer(s, { type: 'add', option: pizza });
    expect(s).toHaveLength(1);
    expect(s[0]!.quantity).toBe(2);
    s = cartReducer(s, { type: 'note', key: s[0]!.key, observations: 'sin aceitunas' });
    s = cartReducer(s, { type: 'add', option: pizza });
    expect(s).toHaveLength(2);
    s = cartReducer(s, { type: 'add', option: agua });
    expect(cartCount(s)).toBe(4);
    expect(cartTotal(s)).toBe(3 * 1200000 + 35000);
    expect(cartLines(s)[0]).toEqual({ productId: 5, variantId: 1, quantity: 2, observations: 'sin aceitunas' });
  });

  it('cantidad 0 quita la línea', () => {
    let s = cartReducer([], { type: 'add', option: agua });
    s = cartReducer(s, { type: 'qty', key: s[0]!.key, quantity: 0 });
    expect(s).toEqual([]);
  });
});
