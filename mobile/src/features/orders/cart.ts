import type { Cents } from '@/core/format/money';

import type { CartLine } from './api';

/** Carrito del pedido (estado local de la pantalla). Una línea por producto+variante+observación. */
export type CartItem = CartLine & { key: string; optionKey: string; name: string; unitPrice: Cents };

export type CartAction =
  | { type: 'add'; option: { key: string; productId: number; variantId: number | null; name: string; price: Cents } }
  | { type: 'qty'; key: string; quantity: number }
  | { type: 'note'; key: string; observations: string }
  | { type: 'remove'; key: string }
  | { type: 'clear' };

export function cartReducer(state: CartItem[], action: CartAction): CartItem[] {
  switch (action.type) {
    case 'add': {
      const o = action.option;
      // Suma a la línea del mismo producto sin observación; si todas tienen nota, abre otra línea.
      const base = state.find((i) => i.optionKey === o.key && !i.observations?.trim());
      if (base) return state.map((i) => (i === base ? { ...i, quantity: Math.min(999, i.quantity + 1) } : i));
      const seq = state.reduce((m, i) => Math.max(m, Number(i.key.split('#')[1] ?? 0)), 0) + 1;
      return [...state, { key: `${o.key}#${seq}`, optionKey: o.key, productId: o.productId, variantId: o.variantId, name: o.name, unitPrice: o.price, quantity: 1 }];
    }
    case 'qty':
      return action.quantity <= 0
        ? state.filter((i) => i.key !== action.key)
        : state.map((i) => (i.key === action.key ? { ...i, quantity: Math.min(999, action.quantity) } : i));
    case 'note':
      return state.map((i) => (i.key === action.key ? { ...i, observations: action.observations } : i));
    case 'remove':
      return state.filter((i) => i.key !== action.key);
    case 'clear':
      return [];
  }
}

export function cartTotal(items: CartItem[]): Cents {
  return items.reduce((s, i) => s + i.unitPrice * i.quantity, 0);
}

export function cartCount(items: CartItem[]): number {
  return items.reduce((s, i) => s + i.quantity, 0);
}

export function cartLines(items: CartItem[]): CartLine[] {
  return items.map(({ productId, variantId, quantity, observations }) => ({ productId, variantId, quantity, observations }));
}
