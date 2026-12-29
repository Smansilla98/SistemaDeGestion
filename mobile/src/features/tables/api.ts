import { z } from 'zod';

import { type Cents, toCents } from '@/core/format/money';
import { zMoney, zNum, zStr } from '@/core/schemas/common';
import { http } from '@/services/api/http';

/** Mesas (`app/Http/Controllers/Api/TableOpsController.php`). */

export const TABLE_STATUSES = ['LIBRE', 'OCUPADA', 'RESERVADA', 'CERRADA'] as const;
export type TableStatus = (typeof TABLE_STATUSES)[number];

export const TABLE_SORTS = [
  { value: 'number', label: 'Número' },
  { value: 'status', label: 'Estado' },
  { value: 'capacity', label: 'Capacidad' },
  { value: 'name', label: 'Nombre' },
  { value: 'oldest', label: 'Más antiguas' },
] as const;
export type TableSort = (typeof TABLE_SORTS)[number]['value'];

const statusSchema = z.string().transform((s) => (TABLE_STATUSES as readonly string[]).includes(s) ? (s as TableStatus) : 'CERRADA');

export const tableSchema = z
  .looseObject({
    id: z.number(),
    number: z.union([z.string(), z.number()]).transform(String),
    status: statusSchema,
    capacity: zNum.optional(),
    sector: z.union([z.string(), z.looseObject({ name: z.string() })]).nullable().optional(),
    sector_id: z.number().nullable().optional(),
    current_session_id: z.number().nullable().optional(),
    current_order_id: z.number().nullable().optional(),
    waiter: z.union([z.string(), z.looseObject({ name: z.string() })]).nullable().optional(),
    position_x: zNum.nullable().optional(),
    position_y: zNum.nullable().optional(),
    occupied_since: z.string().nullable().optional(),
    bill_requested_at: z.string().nullable().optional(),
    open_total: z.union([z.number(), z.string()]).nullable().optional(),
  })
  .transform((t) => ({
    id: t.id,
    number: t.number,
    status: t.status,
    capacity: t.capacity ?? 0,
    sector: typeof t.sector === 'string' ? t.sector : (t.sector?.name ?? null),
    sectorId: t.sector_id ?? null,
    sessionId: t.current_session_id ?? null,
    currentOrderId: t.current_order_id ?? null,
    waiter: typeof t.waiter === 'string' ? t.waiter : (t.waiter?.name ?? null),
    x: t.position_x ?? 50,
    y: t.position_y ?? 50,
    /** Inicio de la sesión actual (ISO) o null si la mesa no está ocupada. */
    occupiedSince: t.occupied_since ?? null,
    /** Cuándo pidió la cuenta (ISO) o null. */
    billRequestedAt: t.bill_requested_at ?? null,
    /** Lo consumido y sin cobrar en la sesión actual. */
    openTotal: t.open_total == null ? null : ((toCents(t.open_total) ?? 0) as Cents),
  }));
export type Table = z.infer<typeof tableSchema>;

export const layoutSchema = z.looseObject({
  sector_id: z.number().nullable(),
  sectors: z.array(z.looseObject({ id: z.number(), name: z.string() })),
  tables: z.array(tableSchema),
  fixtures: z.array(z.looseObject({ id: z.union([z.string(), z.number()]).transform(String), position_x: zNum, position_y: zNum, type: zStr, label: zStr })).catch([]),
  canvas: z.looseObject({ width: zNum, height: zNum }).catch({ width: 720, height: 520 }),
});
export type TablesLayout = z.infer<typeof layoutSchema>;

export const cuentaSchema = z.looseObject({
  table: z.looseObject({ id: z.number(), number: z.union([z.string(), z.number()]).transform(String), sector: zStr }),
  items: z.array(
    z.looseObject({ product_id: z.number().nullable().optional(), product_name: z.string(), quantity: zNum, unit_price: zMoney, subtotal: zMoney }),
  ),
  subtotal: zMoney,
  discount: zMoney,
  total: zMoney,
  payments: z.array(z.looseObject({ payment_method: z.string(), amount: zMoney })).catch([]),
});
export type Cuenta = z.infer<typeof cuentaSchema>;

const anyData = z.unknown();

export const cierreSchema = z.looseObject({
  orders: z.array(z.looseObject({ id: z.number(), number: z.string(), total: zMoney, items_count: zNum.catch(0), closed_at: zStr })).catch([]),
  total: zMoney,
});
export type TableCierre = z.infer<typeof cierreSchema>;

export const tablesApi = {
  list: (params: { sectorId?: number | null; sort?: TableSort } = {}) =>
    http.get('/tables', z.array(tableSchema), { query: { sector_id: params.sectorId ?? undefined, sort: params.sort }, conditional: true }),
  layout: (sectorId?: number | null) => http.get('/tables/layout', layoutSchema, { query: { sector_id: sectorId ?? undefined }, conditional: true }),
  cuenta: (id: number) => http.get(`/tables/${id}/cuenta`, cuentaSchema),
  /** Cierre de mesa: últimos pedidos cerrados (como en la web). */
  cierre: (id: number) => http.get(`/tables/${id}/cierre`, cierreSchema),
  occupy: (id: number) => http.send('POST', `/tables/${id}/occupy`, {}, anyData),
  free: (id: number) => http.send('POST', `/tables/${id}/free`, {}, anyData),
  transfer: (id: number, targetTableId: number) => http.send('POST', `/tables/${id}/transfer`, { target_table_id: targetTableId }, anyData),
  reserve: (id: number, body: { customer_name: string; customer_phone: string; reservation_date: string; reservation_time: string; number_of_guests: number }) =>
    http.send('POST', `/tables/${id}/reserve`, body, anyData),
  create: (body: { sector_id: number; number: string; capacity: number; position_x?: number; position_y?: number }) =>
    http.send('POST', '/tables', body, anyData),
  update: (id: number, body: Partial<{ sector_id: number; number: string; capacity: number; status: TableStatus }>) =>
    http.send('PUT', `/tables/${id}`, body, anyData),
  remove: (id: number) => http.send('DELETE', `/tables/${id}`, undefined, anyData),
  saveLayout: (sectorId: number, tables: { id: number; position_x: number; position_y: number }[]) =>
    http.send('POST', '/tables/layout', { sector_id: sectorId, tables }, anyData),
  printCuenta: (id: number) => http.send('POST', `/tables/${id}/print/cuenta`, {}, anyData),
};

export const TABLE_STATUS_LABEL: Record<TableStatus, string> = {
  LIBRE: 'Libre',
  OCUPADA: 'Ocupada',
  RESERVADA: 'Reservada',
  CERRADA: 'Cerrada',
};
