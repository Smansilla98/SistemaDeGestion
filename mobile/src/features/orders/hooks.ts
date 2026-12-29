import { useQuery } from '@tanstack/react-query';

import { qk } from '@/services/query/keys';
import { POLL, usePollInterval } from '@/services/query/polling';
import { useApiMutation } from '@/services/query/useApiMutation';

import { toApiDate } from '@/core/format/dates';

import { type OrderStatus, ordersApi } from './api';

export function useOrders(status: OrderStatus | null, enabled = true) {
  const refetchInterval = usePollInterval(POLL.orders);
  return useQuery({ queryKey: qk.ordersList(status), queryFn: () => ordersApi.list({ status, perPage: 50 }), refetchInterval, enabled });
}

/** Estados que siguen en curso (sin cobrar ni anular). */
export const OPEN_STATUSES: readonly OrderStatus[] = ['ABIERTO', 'ENVIADO', 'EN_PREPARACION', 'LISTO', 'ENTREGADO'];

/** Todos los pedidos en curso, filtrados en el servidor. */
export function useOpenOrders(enabled = true) {
  const refetchInterval = usePollInterval(POLL.orders);
  return useQuery({ queryKey: qk.ordersOpen, queryFn: () => ordersApi.list({ statuses: OPEN_STATUSES, perPage: 100 }), refetchInterval, enabled });
}

/** Pedidos cobrados hoy (CERRADO y creados hoy, el criterio de `ventas_hoy`); `meta.total` es la cantidad. */
export function useClosedToday(enabled = true) {
  const refetchInterval = usePollInterval(POLL.orders);
  const date = toApiDate(new Date());
  return useQuery({ queryKey: qk.ordersClosedOn(date), queryFn: () => ordersApi.list({ status: 'CERRADO', date, perPage: 50 }), refetchInterval, enabled });
}

export function useOrder(id: number) {
  const refetchInterval = usePollInterval(POLL.orders);
  return useQuery({ queryKey: qk.order(id), queryFn: () => ordersApi.show(id), refetchInterval, enabled: Number.isFinite(id) });
}

const affected = [qk.orders, qk.tables, qk.kitchen];

export function useOrderActions(orderId: number) {
  return {
    sendToKitchen: useApiMutation(() => ordersApi.sendToKitchen(orderId), { invalidate: affected, success: 'Enviado a cocina' }),
    transition: useApiMutation((status: OrderStatus) => ordersApi.transition(orderId, status), { invalidate: affected, success: 'Estado actualizado' }),
    removeItem: useApiMutation((itemId: number) => ordersApi.removeItems(orderId, [itemId]), { invalidate: affected, success: 'Ítem quitado' }),
    discount: useApiMutation((v: { id: number | null }) => ordersApi.discount(orderId, v.id, v.id ? undefined : 'Sin descuento'), {
      invalidate: affected,
      success: (_d, v) => (v.id ? 'Descuento aplicado' : 'Descuento quitado'),
    }),
    cancel: useApiMutation((reason: string) => ordersApi.cancel(orderId, reason), { invalidate: affected, success: 'Pedido anulado' }),
    close: useApiMutation(() => ordersApi.close(orderId), { invalidate: [...affected, qk.cash], success: 'Pedido cerrado' }),
    remove: useApiMutation(() => ordersApi.remove(orderId), { invalidate: affected, success: 'Pedido eliminado' }),
    saveNotes: useApiMutation((v: { observations: string; lockVersion: number }) => ordersApi.update(orderId, { observations: v.observations || null, lock_version: v.lockVersion }), {
      invalidate: affected,
      success: 'Notas guardadas',
    }),
    printKitchen: useApiMutation(() => ordersApi.printKitchen(orderId), { success: 'Comanda enviada a imprimir' }),
    printItem: useApiMutation((itemId: number) => ordersApi.printItemTicket(orderId, itemId), { success: 'Ticket enviado a imprimir' }),
  };
}
