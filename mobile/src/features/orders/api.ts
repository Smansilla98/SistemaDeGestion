import { z } from 'zod';

import { pickCents } from '@/core/format/money';
import { paginationMetaSchema } from '@/services/api/client';
import { zMoney, zNum, zStr } from '@/core/schemas/common';
import { http } from '@/services/api/http';

/** Pedidos (`OrderOpsController`, `OrderApiController`, `StoreOrderRequest`). */

export const ORDER_STATUSES = ['ABIERTO', 'ENVIADO', 'EN_PREPARACION', 'LISTO', 'ENTREGADO', 'CERRADO', 'CANCELADO'] as const;
export type OrderStatus = (typeof ORDER_STATUSES)[number];

/** Espejo de `App\Enums\OrderStatus::allowedNext()`. */
export const ORDER_NEXT: Record<OrderStatus, OrderStatus[]> = {
  ABIERTO: ['ENVIADO', 'ENTREGADO', 'CANCELADO', 'CERRADO'],
  ENVIADO: ['EN_PREPARACION', 'LISTO', 'ENTREGADO', 'CANCELADO'],
  EN_PREPARACION: ['LISTO', 'ENVIADO', 'ENTREGADO', 'CANCELADO'],
  LISTO: ['ENTREGADO', 'EN_PREPARACION', 'CANCELADO'],
  ENTREGADO: ['CERRADO', 'CANCELADO'],
  CERRADO: [],
  CANCELADO: [],
};

export const ORDER_STATUS_LABEL: Record<OrderStatus, string> = {
  ABIERTO: 'Abierto',
  ENVIADO: 'Enviado',
  EN_PREPARACION: 'En preparación',
  LISTO: 'Listo',
  ENTREGADO: 'Entregado',
  CERRADO: 'Cerrado',
  CANCELADO: 'Anulado',
};

/** `OrderStatus::allowsEditing()`: se pueden agregar/quitar ítems. */
export function orderAllowsEditing(status: OrderStatus): boolean {
  return status === 'ABIERTO' || status === 'ENVIADO' || status === 'EN_PREPARACION';
}
export function orderIsClosed(status: OrderStatus): boolean {
  return status === 'CERRADO' || status === 'CANCELADO';
}

const orderStatusSchema = z.string().transform((s): OrderStatus => ((ORDER_STATUSES as readonly string[]).includes(s) ? (s as OrderStatus) : 'ABIERTO'));

export const orderItemSchema = z
  .looseObject({
    id: z.number(),
    product_id: z.number().nullable().optional(),
    variant_id: z.number().nullable().optional(),
    product_name_snapshot: zStr,
    quantity: zNum,
    unit_price: z.unknown().optional(),
    unit_price_cents: z.number().optional(),
    subtotal: z.unknown().optional(),
    line_total_cents: z.number().optional(),
    observations: zStr,
    status: z.string().optional(),
    product: z.looseObject({ name: z.string() }).nullable().optional(),
    modifiers: z.array(z.looseObject({ name: z.string().optional() })).optional(),
  })
  .transform((i) => ({
    id: i.id,
    productId: i.product_id ?? null,
    variantId: i.variant_id ?? null,
    name: i.product_name_snapshot ?? i.product?.name ?? 'Producto',
    quantity: i.quantity,
    unitPrice: pickCents(i.unit_price, i.unit_price_cents) ?? 0,
    lineTotal: pickCents(i.subtotal, i.line_total_cents) ?? 0,
    observations: i.observations,
    status: i.status ?? 'EN_PREPARACION',
    modifiers: (i.modifiers ?? []).map((m) => m.name).filter((n): n is string => !!n),
  }));
export type OrderItem = z.infer<typeof orderItemSchema>;

const nameOrObject = z.union([z.string(), z.looseObject({ name: z.string().optional(), number: z.union([z.string(), z.number()]).optional() })]).nullable().optional();

const orderBase = z
  .looseObject({
    id: z.number(),
    number: z.string(),
    status: orderStatusSchema,
    lock_version: z.number().optional(),
    table_id: z.number().nullable().optional(),
    table: nameOrObject,
    user: nameOrObject,
    customer_name: zStr,
    observations: zStr,
    subtotal: z.unknown().optional(),
    subtotal_cents: z.number().optional(),
    discount: z.unknown().optional(),
    discount_cents: z.number().optional(),
    total: z.unknown().optional(),
    total_cents: z.number().optional(),
    paid: z.unknown().optional(),
    sent_at: zStr,
    closed_at: zStr,
    created_at: zStr,
    items: z.array(orderItemSchema).optional(),
  })
  .transform((o) => ({
    id: o.id,
    number: o.number,
    status: o.status,
    lockVersion: o.lock_version ?? 0,
    tableId: o.table_id ?? null,
    tableNumber: typeof o.table === 'string' ? o.table : o.table?.number != null ? String(o.table.number) : null,
    waiter: typeof o.user === 'string' ? o.user : (o.user?.name ?? null),
    customerName: o.customer_name,
    observations: o.observations,
    subtotal: pickCents(o.subtotal, o.subtotal_cents) ?? 0,
    discount: pickCents(o.discount, o.discount_cents) ?? 0,
    total: pickCents(o.total, o.total_cents) ?? 0,
    /** Ya cobrado (pagos parciales). Sólo viene en el detalle. */
    paid: pickCents(o.paid, undefined) ?? 0,
    sentAt: o.sent_at,
    closedAt: o.closed_at,
    createdAt: o.created_at,
    items: o.items ?? [],
  }));

/** Acepta el pedido plano o `{ order, items }` (GET /orders/{id}) o `{ item, order }` (agregar ítem). */
export const orderSchema = z.preprocess((v) => {
  if (v && typeof v === 'object' && 'order' in v && (v as { order?: unknown }).order && typeof (v as { order: unknown }).order === 'object') {
    const wrapper = v as { order: Record<string, unknown>; items?: unknown };
    return { ...wrapper.order, items: Array.isArray(wrapper.items) ? wrapper.items : wrapper.order.items };
  }
  return v;
}, orderBase);
export type Order = z.infer<typeof orderSchema>;

export type CartLine = { productId: number; variantId: number | null; quantity: number; observations?: string };

function itemsBody(lines: CartLine[]) {
  return lines.map((l) => ({
    product_id: l.productId,
    quantity: l.quantity,
    ...(l.variantId != null ? { variant_id: l.variantId } : {}),
    ...(l.observations?.trim() ? { observations: l.observations.trim() } : {}),
  }));
}

const anyData = z.unknown();
const orderPaymentResultSchema = z.looseObject({ order_id: z.number(), status: z.string(), total: zMoney, paid: zMoney });

export const ordersApi = {
  /** `statuses` filtra por varios estados a la vez; `date` (YYYY-MM-DD) por día de creación. */
  list: (params: { status?: OrderStatus | null; statuses?: readonly OrderStatus[]; date?: string; page?: number; perPage?: number } = {}) =>
    http
      .request('/orders', {
        schema: z.array(orderSchema),
        query: {
          status: params.statuses?.length ? params.statuses.join(',') : (params.status ?? undefined),
          date: params.date,
          page: params.page,
          per_page: params.perPage ?? 30,
        },
        conditional: true,
      })
      .then((r) => ({ data: r.data, meta: r.meta ? paginationMetaSchema.parse(r.meta) : undefined })),
  show: (id: number) => http.get(`/orders/${id}`, orderSchema, { conditional: true }),
  create: (
    body: { tableId?: number | null; customerName?: string; observations?: string; lines: CartLine[]; sendToKitchen?: boolean },
    idempotencyKey: string,
  ) =>
    http.send(
      'POST',
      '/orders',
      {
        ...(body.tableId ? { table_id: body.tableId, ensure_table_occupied: true } : {}),
        ...(body.customerName?.trim() ? { customer_name: body.customerName.trim() } : {}),
        ...(body.observations?.trim() ? { observations: body.observations.trim() } : {}),
        items: itemsBody(body.lines),
        send_to_kitchen: body.sendToKitchen ?? false,
        idempotency_key: idempotencyKey,
      },
      orderSchema,
      { idempotencyKey },
    ),
  addItem: (orderId: number, line: CartLine, idempotencyKey: string) =>
    http.send('POST', `/orders/${orderId}/items`, itemsBody([line])[0], orderSchema, { idempotencyKey }),
  removeItems: (orderId: number, itemIds: number[]) => http.send('POST', `/orders/${orderId}/items/remove`, { item_ids: itemIds }, orderSchema),
  replaceItem: (orderId: number, orderItemId: number, line: CartLine) =>
    http.send('POST', `/orders/${orderId}/items/replace`, { order_item_id: orderItemId, ...itemsBody([line])[0] }, orderSchema),
  sendToKitchen: (orderId: number) => http.send('POST', `/orders/${orderId}/send-to-kitchen`, {}, orderSchema),
  transition: (orderId: number, status: OrderStatus, note?: string) =>
    http.send('POST', `/orders/${orderId}/transition`, { status, ...(note ? { note } : {}) }, orderSchema),
  discount: (orderId: number, discountTypeId: number | null, reason?: string) =>
    http.send('POST', `/orders/${orderId}/discount`, { discount_type_id: discountTypeId, ...(reason ? { reason } : {}) }, anyData),
  cancel: (orderId: number, reason: string) => http.send('POST', `/orders/${orderId}/cancel`, { reason }, anyData),
  close: (orderId: number) => http.send('POST', `/orders/${orderId}/close`, {}, anyData),
  update: (orderId: number, body: { observations?: string | null; customer_name?: string | null; lock_version: number }) =>
    http.send('PUT', `/orders/${orderId}`, body, anyData),
  remove: (orderId: number) => http.send('DELETE', `/orders/${orderId}`, undefined, anyData),
  pay: (orderId: number, payment: { payment_method: string; amount: number; reference?: string }, idempotencyKey: string) =>
    http.send('POST', `/orders/${orderId}/payments`, payment, orderPaymentResultSchema, { idempotencyKey }),
  printKitchen: (orderId: number) => http.send('POST', `/orders/${orderId}/print/kitchen`, {}, anyData),
  printItemTicket: (orderId: number, itemId: number) => http.send('POST', `/orders/${orderId}/items/${itemId}/print/ticket`, {}, anyData),
};

/** Detalle de mesa (`GET /tables/{id}`): la mesa y los pedidos de la sesión actual. */
export const tableDetailOrdersSchema = z.array(orderSchema);
