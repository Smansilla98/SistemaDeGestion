import { parseApiDate } from '@/core/format/dates';

import { type Order, orderIsClosed } from './api';

/** Pedidos sin cerrar ni anular, del más viejo al más nuevo (lo que hay que atender primero). */
export function openOrders(orders: readonly Order[]): Order[] {
  const time = (o: Order) => parseApiDate(o.createdAt)?.getTime() ?? Number.MAX_SAFE_INTEGER;
  return orders.filter((o) => !orderIsClosed(o.status)).sort((a, b) => time(a) - time(b));
}

/**
 * Pedidos cerrados (cobrados) hoy. Mismo criterio que `ventas_hoy` del backend
 * (`DashboardStatsService`): estado CERRADO y creado hoy.
 */
export function closedToday(orders: readonly Order[], now: Date = new Date()): Order[] {
  return orders.filter((o) => {
    if (o.status !== 'CERRADO') return false;
    const d = parseApiDate(o.createdAt);
    return !!d && d.getFullYear() === now.getFullYear() && d.getMonth() === now.getMonth() && d.getDate() === now.getDate();
  });
}
