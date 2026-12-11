import { z } from 'zod';

import { zNum, zStr } from '@/core/schemas/common';
import { http } from '@/services/api/http';

/** Tablero de cocina (`KitchenOpsController::board`, `updateItemStatus`). */

export const KITCHEN_COLUMNS = ['ENVIADO', 'EN_PREPARACION', 'LISTO'] as const;
export type KitchenColumn = (typeof KITCHEN_COLUMNS)[number];
export type KitchenItemStatus = 'EN_PREPARACION' | 'LISTO' | 'ENTREGADO';

export const KITCHEN_COLUMN_LABEL: Record<KitchenColumn, string> = { ENVIADO: 'Nuevos', EN_PREPARACION: 'En preparación', LISTO: 'Listos' };

const kitchenItemSchema = z
  .looseObject({
    id: z.number(),
    name: z.string(),
    quantity: zNum,
    status: z.string(),
    observations: zStr,
    modifiers: z.array(z.union([z.string(), z.looseObject({ name: z.string().optional() })])).catch([]),
  })
  .transform((i) => ({
    id: i.id,
    name: i.name,
    quantity: i.quantity,
    status: i.status,
    observations: i.observations,
    modifiers: i.modifiers.map((m) => (typeof m === 'string' ? m : (m.name ?? ''))).filter(Boolean),
  }));
export type KitchenItem = z.infer<typeof kitchenItemSchema>;

const kitchenOrderSchema = z
  .looseObject({
    id: z.number(),
    number: z.string(),
    status: z.string(),
    sent_at: zStr,
    table: zStr,
    place: zStr,
    sector: zStr,
    waiter: zStr,
    observations: zStr,
    items: z.array(kitchenItemSchema),
    updated_at: zStr,
  })
  .transform((o) => ({
    id: o.id,
    number: o.number,
    status: ((KITCHEN_COLUMNS as readonly string[]).includes(o.status) ? o.status : 'ENVIADO') as KitchenColumn,
    sentAt: o.sent_at,
    place: o.place ?? o.table ?? 'Sin mesa',
    sector: o.sector,
    waiter: o.waiter,
    observations: o.observations,
    items: o.items,
  }));
export type KitchenOrder = z.infer<typeof kitchenOrderSchema>;

export const kitchenBoardSchema = z.looseObject({
  counts: z.record(z.string(), zNum).catch({}),
  orders: z.array(kitchenOrderSchema),
  server_time: zStr,
});
export type KitchenBoard = z.infer<typeof kitchenBoardSchema>;

export const kitchenApi = {
  board: () => http.get('/kitchen/board', kitchenBoardSchema, { conditional: true }),
  setItemStatus: (itemId: number, status: KitchenItemStatus) => http.send('POST', `/kitchen/items/${itemId}/status`, { status }, z.unknown()),
};

/** Ids de pedidos que aparecieron desde el último tablero (para el aviso de comanda nueva). */
export function newOrderIds(previous: KitchenBoard | undefined, current: KitchenBoard): number[] {
  if (!previous) return [];
  const before = new Set(previous.orders.map((o) => o.id));
  return current.orders.filter((o) => !before.has(o.id)).map((o) => o.id);
}

/**
 * Cambio optimista de un ítem, espejo de `KitchenOpsController::updateItemStatus`:
 * todos los ítems LISTO/ENTREGADO → pedido LISTO; tomar un ítem de un pedido ENVIADO → EN_PREPARACION.
 */
export function applyItemStatus(board: KitchenBoard, itemId: number, status: KitchenItemStatus): KitchenBoard {
  return {
    ...board,
    orders: board.orders.map((o) => {
      if (!o.items.some((i) => i.id === itemId)) return o;
      const items = o.items.map((i) => (i.id === itemId ? { ...i, status } : i));
      const allDone = items.every((i) => i.status === 'LISTO' || i.status === 'ENTREGADO');
      let next: KitchenColumn = o.status;
      if (allDone && (o.status === 'ENVIADO' || o.status === 'EN_PREPARACION')) next = 'LISTO';
      else if (o.status === 'ENVIADO' && status === 'EN_PREPARACION') next = 'EN_PREPARACION';
      return { ...o, items, status: next };
    }),
  };
}
