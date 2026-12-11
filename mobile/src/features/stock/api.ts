import { z } from 'zod';

import { centsToApi, type Cents } from '@/core/format/money';
import { zBool, zList, zMoneyOrNull, zNum, zStr } from '@/core/schemas/common';
import { http } from '@/services/api/http';

/** Stock: existencias, movimientos, conteo, puesta a punto e insumos del mozo (`StockOpsController`). */

export const stockRowSchema = z.looseObject({
  id: z.number(),
  name: z.string(),
  type: z.string().catch('PRODUCT'),
  current_stock: zNum.catch(0),
  stock_minimum: zNum.catch(0),
  is_low_stock: zBool.catch(false),
  unit: zStr,
});
export type StockRow = z.infer<typeof stockRowSchema>;

export const MOVEMENT_TYPES: Record<string, string> = { ENTRADA: 'Entrada', SALIDA: 'Salida', AJUSTE: 'Ajuste (fija la cantidad)' };

export const movementSchema = z.looseObject({
  id: z.number(),
  type: z.string(),
  quantity: zNum,
  previous_stock: zNum.nullable().catch(null),
  new_stock: zNum.nullable().catch(null),
  reason: zStr,
  reference: zStr,
  product_id: z.number(),
  product: zStr,
  user: zStr,
  created_at: zStr,
  purchase: z
    .looseObject({ supplier: zStr, unit_cost: zMoneyOrNull, total_cost: zMoneyOrNull, purchase_date: zStr, invoice_number: zStr })
    .nullable()
    .catch(null),
});
export type StockMovement = z.infer<typeof movementSchema>;

export const conteoSchema = z.looseObject({ rows: z.array(z.looseObject({ id: z.number(), name: z.string(), category: zStr, actual: zNum.catch(0) })).catch([]) });
export type ConteoRow = z.infer<typeof conteoSchema>['rows'][number];

const resetHistorySchema = z.looseObject({
  id: z.number(),
  created_at: zStr,
  user: zStr,
  orders_cancelled: zNum.catch(0),
  sessions_closed: zNum.catch(0),
  tables_freed: zNum.catch(0),
  products_adjusted: zNum.catch(0),
  notes: zStr,
});
export const resetPreviewSchema = z.looseObject({
  active_orders: zNum.catch(0),
  active_orders_total_cents: zNum.catch(0),
  open_sessions: zNum.catch(0),
  busy_tables: zNum.catch(0),
  products: z.array(z.looseObject({ id: z.number(), name: z.string(), type: zStr, unit: zStr, current_stock: zNum.catch(0) })).catch([]),
  confirmation: z.string(),
  history: z.array(resetHistorySchema).catch([]),
});
export type ResetPreview = z.infer<typeof resetPreviewSchema>;

export type MovementInput = {
  productId: number;
  type: string;
  quantity: number;
  reason?: string;
  reference?: string;
  supplierId?: number | null;
  newSupplierName?: string;
  unitCost?: Cents | null;
  purchaseDate?: string;
  invoiceNumber?: string;
};

const blank = (v?: string | null) => (v && v.trim() ? v.trim() : null);

export const stockApi = {
  list: (params: { search?: string; type?: string | null } = {}) =>
    http.get('/stock', zList(stockRowSchema), { query: { search: params.search || undefined, type: params.type ?? undefined, per_page: 1000 } }),
  movements: (params: { productId?: number | null; from?: string; to?: string } = {}) =>
    http.get('/stock/movements', z.array(movementSchema), { query: { product_id: params.productId ?? undefined, date_from: params.from || undefined, date_to: params.to || undefined } }),
  createMovement: (m: MovementInput, idempotencyKey?: string) =>
    http.send(
      'POST',
      '/stock/movements',
      {
        product_id: m.productId,
        type: m.type,
        quantity: m.quantity,
        reason: blank(m.reason),
        reference: blank(m.reference),
        supplier_id: m.supplierId ?? null,
        new_supplier_name: blank(m.newSupplierName),
        unit_cost: m.unitCost != null ? centsToApi(m.unitCost) : null,
        purchase_date: blank(m.purchaseDate),
        invoice_number: blank(m.invoiceNumber),
      },
      z.unknown(),
      { idempotencyKey },
    ),
  suppliers: () => http.get('/stock/suppliers', z.array(z.looseObject({ id: z.number(), name: z.string() }))),
  mozoInsumos: () => http.get('/stock/mozo-insumos', z.array(stockRowSchema)),
  createMozoInsumo: (productId: number, quantity: number, reason?: string, idempotencyKey?: string) =>
    http.send('POST', '/stock/mozo-insumos', { product_id: productId, quantity, reason: blank(reason) }, z.unknown(), { idempotencyKey }),
  conteo: () => http.get('/stock/conteo', conteoSchema),
  saveConteo: (contados: Record<number, number>, nota?: string) =>
    http.send('POST', '/stock/conteo', { contados, nota: blank(nota) }, z.looseObject({ ajustados: zNum })),
  resetPreview: () => http.get('/stock/reset', resetPreviewSchema),
  reset: (counts: Record<number, number>, confirmation: string, notes?: string) =>
    http.send(
      'POST',
      '/stock/reset',
      { counts: Object.entries(counts).map(([id, q]) => ({ product_id: Number(id), quantity: q })), confirmation, notes: blank(notes) },
      resetHistorySchema,
      { timeoutMs: 60_000 },
    ),
};

/** Cantidades contadas: vacío = no contado (no se ajusta). Devuelve sólo las cargadas y válidas. */
export function parseCounts(input: Record<number, string>): { counts: Record<number, number>; invalid: number[] } {
  const counts: Record<number, number> = {};
  const invalid: number[] = [];
  for (const [id, raw] of Object.entries(input)) {
    const v = raw.trim();
    if (v === '') continue;
    if (!/^\d+$/.test(v)) invalid.push(Number(id));
    else counts[Number(id)] = Number(v);
  }
  return { counts, invalid };
}
