import { z } from 'zod';

import { type Cents, centsToInput, parseMoneyInput } from '@/core/format/money';
import { zBool, zNum, zStr } from '@/core/schemas/common';
import { http } from '@/services/api/http';

/**
 * Mercado de emprendedores (`MarketOpsController`, `MarketConsignmentOpsController`, `MarketCycleOpsController`).
 * Montos en centavos enteros (`*_cents`); los precios se ENVÍAN como texto en pesos ("1500,50").
 * El rol EMPRENDEDOR sólo ve lo propio: lo ajeno responde 404.
 */

const zCents = z.union([z.number(), z.string()]).transform((v): Cents => Math.round(Number(v) || 0));
const zCentsOrNull = z.union([z.number(), z.string(), z.null(), z.undefined()]).transform((v): Cents | null => (v === null || v === undefined || v === '' ? null : Math.round(Number(v) || 0)));
const zQty = zNum.catch(0);
const named = z.looseObject({ id: z.number(), name: z.string() });
const entRef = z.looseObject({ id: z.number(), business_name: z.string() }).nullable().optional().transform((v) => v ?? null);

// ── Productos ───────────────────────────────────────────────────────────────

export const MOVEMENT_TYPES = {
  INGRESO: 'Ingreso',
  VENTA: 'Venta',
  AJUSTE_MAS: 'Ajuste (+)',
  AJUSTE_MENOS: 'Ajuste (−)',
} as const;
export type MovementType = keyof typeof MOVEMENT_TYPES;

export const productSchema = z.looseObject({
  id: z.number(),
  name: z.string(),
  category: zStr,
  unit: z.string().catch('u'),
  price_cents: zCents,
  stock_quantity: zQty,
  min_stock: zNum.nullable().optional().transform((v) => v ?? null),
  is_low: zBool,
  is_active: zBool,
  entrepreneur: entRef,
});
export type MarketProduct = z.infer<typeof productSchema>;

export const movementSchema = z.looseObject({
  id: z.number(),
  type: z.string(),
  type_label: zStr,
  quantity: zQty,
  balance_after: zQty,
  note: zStr,
  user: zStr,
  created_at: zStr,
});

export const productDetailSchema = productSchema.extend({
  movements: z.array(movementSchema).catch([]),
  can: z.looseObject({ update: zBool }).catch({ update: false }),
});
export type MarketProductDetail = z.infer<typeof productDetailSchema>;

// ── Emprendedores ───────────────────────────────────────────────────────────

export const entrepreneurSchema = z.looseObject({
  id: z.number(),
  business_name: z.string(),
  description: zStr,
  payment_alias: zStr,
  is_active: zBool,
  contact_id: z.number().nullable().optional().transform((v) => v ?? null),
  user_id: z.number().nullable().optional().transform((v) => v ?? null),
  groups: z.array(named).catch([]),
  products_count: zNum.optional(),
});
export type Entrepreneur = z.infer<typeof entrepreneurSchema>;

export const entrepreneursSchema = z.looseObject({
  entrepreneurs: z.array(entrepreneurSchema),
  groups: z.array(named).catch([]),
  can: z.looseObject({ create: zBool, update: zBool }).catch({ create: false, update: false }),
});
export type EntrepreneursPayload = z.infer<typeof entrepreneursSchema>;

// ── Consignaciones ──────────────────────────────────────────────────────────

export const balanceSchema = z.looseObject({
  delivered: zQty,
  sold: zQty,
  returned: zQty,
  pending_qty: zQty,
  gross_cents: zCents.catch(0),
  commission_cents: zCents.catch(0),
  net_cents: zCents.catch(0),
  settled_gross_cents: zCents.catch(0),
  settled_commission_cents: zCents.catch(0),
  paid_cents: zCents.catch(0),
  owed_cents: zCents.catch(0),
});

export const consignmentRowSchema = z.looseObject({
  id: z.number(),
  entrepreneur: entRef,
  received_on: zStr,
  commission_percent: zQty,
  status: z.string(),
  notes: zStr,
  balance: balanceSchema,
});
export type ConsignmentRow = z.infer<typeof consignmentRowSchema>;

export const settlementSchema = z.looseObject({
  id: z.number(),
  paid_on: zStr,
  gross_cents: zCents.catch(0),
  commission_cents: zCents.catch(0),
  paid_cents: zCents.catch(0),
  method: zStr,
  note: zStr,
});

export const consignmentDetailSchema = consignmentRowSchema.extend({
  items: z
    .array(
      z.looseObject({
        id: z.number(),
        product: z.looseObject({ id: z.number(), name: z.string(), unit: zStr }).nullable().optional().transform((v) => v ?? null),
        unit_price_cents: zCents.catch(0),
        qty_delivered: zQty,
        qty_sold: zQty,
        qty_returned: zQty,
        pending: zQty,
        sold_cents: zCents.catch(0),
      }),
    )
    .catch([]),
  settlements: z.array(settlementSchema).catch([]),
  can: z.looseObject({ update: zBool, settle: zBool }).catch({ update: false, settle: false }),
});
export type ConsignmentDetail = z.infer<typeof consignmentDetailSchema>;

export const consignmentsSchema = z.looseObject({
  status: z.string(),
  total_owed_cents: zCents.catch(0),
  consignments: z.array(consignmentRowSchema),
  can: z.looseObject({ create: zBool, update: zBool, settle: zBool }).catch({ create: false, update: false, settle: false }),
});
export type ConsignmentsPayload = z.infer<typeof consignmentsSchema>;

export const entrepreneurDetailSchema = entrepreneurSchema.extend({
  contact: z.looseObject({ id: z.number(), name: z.string(), phone: zStr, email: zStr }).nullable().optional().transform((v) => v ?? null),
  brand: z
    .looseObject({
      tagline: zStr,
      colors: z.array(z.string()).catch([]),
      font_primary: zStr,
      font_secondary: zStr,
      values: zStr,
      usage: zStr,
    })
    .catch({ tagline: null, colors: [], font_primary: null, font_secondary: null, values: null, usage: null }),
  can: z.looseObject({ update: zBool }).catch({ update: false }),
  products: z.array(productSchema).catch([]),
  consignments: z.array(consignmentRowSchema).catch([]),
});
export type EntrepreneurDetail = z.infer<typeof entrepreneurDetailSchema>;

const settleResultSchema = z.looseObject({ settlement: settlementSchema, consignment: consignmentDetailSchema });

// ── Ciclos de pedido ────────────────────────────────────────────────────────

export const CYCLE_STATUSES = { ABIERTO: 'Abierto', CERRADO: 'Cerrado', ENTREGADO: 'Entregado' } as const;
export type CycleStatus = keyof typeof CYCLE_STATUSES;

export const cycleSchema = z.looseObject({
  id: z.number(),
  name: z.string(),
  opens_at: zStr,
  closes_at: zStr,
  delivery_on: zStr,
  status: z.string(),
  status_label: zStr,
  accepts_orders: zBool,
  notes: zStr,
  orders_count: zNum.optional(),
});
export type Cycle = z.infer<typeof cycleSchema>;

export const cycleOrderSchema = z.looseObject({
  id: z.number(),
  contact: z.looseObject({ id: z.number(), name: z.string(), phone: zStr }).nullable().optional().transform((v) => v ?? null),
  status: z.string(),
  status_label: zStr,
  total_cents: zCents.catch(0),
  paid_cents: zCentsOrNull,
  delivered_at: zStr,
  note: zStr,
  items: z
    .array(
      z.looseObject({
        id: z.number(),
        market_product_id: z.number(),
        name: zStr,
        unit: zStr,
        quantity: zQty,
        unit_price_cents: zCents.catch(0),
        line_cents: zCents.catch(0),
      }),
    )
    .catch([]),
});
export type CycleOrder = z.infer<typeof cycleOrderSchema>;

export const cycleDetailSchema = cycleSchema.extend({
  orders: z.array(cycleOrderSchema).catch([]),
  consolidated: z
    .array(z.looseObject({ product: productSchema, quantity: zQty, total_cents: zCents.catch(0), stock: zQty }))
    .catch([]),
  products: z.array(productSchema).catch([]),
  contacts: z.array(named).catch([]),
  can: z.looseObject({ manage: zBool }).catch({ manage: false }),
});
export type CycleDetail = z.infer<typeof cycleDetailSchema>;

// ── Entradas ────────────────────────────────────────────────────────────────

export type EntrepreneurInput = {
  business_name: string;
  description: string;
  payment_alias: string;
  is_active: boolean;
  group_ids: number[];
  brand_tagline: string;
  brand_colors: string;
  brand_font_primary: string;
  brand_font_secondary: string;
  brand_values: string;
  brand_usage: string;
};

export type ProductInput = {
  name: string;
  category: string;
  unit: string;
  /** Texto en pesos tal como lo escribe el usuario. */
  price: string;
  min_stock: string;
  entrepreneur_id: number | null;
  is_active: boolean;
};

export type ConsignmentInput = {
  entrepreneur_id: number;
  received_on: string;
  commission_percent: number;
  notes: string;
  items: { market_product_id: number; quantity: number; price?: string }[];
};

export type CycleInput = { name: string; opens_at: string; closes_at: string; delivery_on: string; notes: string };

export type CycleOrderInput = {
  contact_id: number | null;
  new_name: string;
  new_phone: string;
  qty: Record<number, number>;
  note: string;
};

const clean = (v: string | null | undefined): string | null => (v && v.trim() ? v.trim() : null);

/** Pesos escritos por el usuario → texto que entiende el backend ("1500,50"); null si no es un importe. */
export function priceForApi(text: string): string | null {
  const cents = parseMoneyInput(text);
  return cents === null ? null : centsToInput(cents);
}

export function entrepreneurBody(input: EntrepreneurInput) {
  return {
    business_name: input.business_name.trim(),
    description: clean(input.description),
    payment_alias: clean(input.payment_alias),
    is_active: input.is_active,
    group_ids: input.group_ids,
    brand_tagline: clean(input.brand_tagline),
    brand_colors: clean(input.brand_colors),
    brand_font_primary: clean(input.brand_font_primary),
    brand_font_secondary: clean(input.brand_font_secondary),
    brand_values: clean(input.brand_values),
    brand_usage: clean(input.brand_usage),
  };
}

export function productBody(input: ProductInput, forUpdate: boolean) {
  const base = {
    name: input.name.trim(),
    category: clean(input.category),
    unit: input.unit.trim(),
    price: priceForApi(input.price) ?? input.price.trim(),
    min_stock: clean(input.min_stock) === null ? null : Number(input.min_stock.replace(',', '.')),
  };
  // En la edición el backend toma `is_active` ausente como false: se manda siempre.
  return forUpdate ? { ...base, is_active: input.is_active } : { ...base, entrepreneur_id: input.entrepreneur_id };
}

export function cycleOrderBody(input: CycleOrderInput) {
  const qty: Record<string, number> = {};
  for (const [id, q] of Object.entries(input.qty)) if (q > 0) qty[id] = q;
  return input.contact_id
    ? { contact_id: input.contact_id, qty, note: clean(input.note) }
    : { new_name: input.new_name.trim(), new_phone: clean(input.new_phone), qty, note: clean(input.note) };
}

export const marketApi = {
  entrepreneurs: (groupId?: number | null) => http.get('/market/entrepreneurs', entrepreneursSchema, { query: { group_id: groupId ?? undefined } }),
  entrepreneur: (id: number) => http.get(`/market/entrepreneurs/${id}`, entrepreneurDetailSchema),
  saveEntrepreneur: (id: number | null, input: EntrepreneurInput, idempotencyKey?: string) =>
    id
      ? http.send('PUT', `/market/entrepreneurs/${id}`, entrepreneurBody(input), entrepreneurSchema)
      : http.send('POST', '/market/entrepreneurs', entrepreneurBody(input), entrepreneurSchema, { idempotencyKey }),

  products: (params: { q?: string; low?: boolean; entrepreneurId?: number | null; page?: number }) =>
    http.request('/market/products', {
      schema: z.array(productSchema),
      query: { q: params.q || undefined, low: params.low ? 1 : undefined, entrepreneur_id: params.entrepreneurId ?? undefined, page: params.page },
    }).then((r) => ({ data: r.data, meta: r.meta })),
  product: (id: number) => http.get(`/market/products/${id}`, productDetailSchema),
  saveProduct: (id: number | null, input: ProductInput, idempotencyKey?: string) =>
    id
      ? http.send('PUT', `/market/products/${id}`, productBody(input, true), productSchema)
      : http.send('POST', '/market/products', productBody(input, false), productSchema, { idempotencyKey }),
  movement: (id: number, body: { type: MovementType; quantity: number; note: string }, idempotencyKey: string) =>
    http.send('POST', `/market/products/${id}/movements`, { type: body.type, quantity: body.quantity, note: clean(body.note) }, productSchema, { idempotencyKey }),

  consignments: (status: 'ABIERTA' | 'CERRADA') => http.get('/market/consignments', consignmentsSchema, { query: { status } }),
  consignment: (id: number) => http.get(`/market/consignments/${id}`, consignmentDetailSchema),
  createConsignment: (input: ConsignmentInput, idempotencyKey: string) =>
    http.send(
      'POST',
      '/market/consignments',
      {
        entrepreneur_id: input.entrepreneur_id,
        received_on: input.received_on,
        commission_percent: input.commission_percent,
        notes: clean(input.notes),
        items: input.items.map((i) => ({ market_product_id: i.market_product_id, quantity: i.quantity, ...(i.price ? { price: i.price } : {}) })),
      },
      consignmentDetailSchema,
      { idempotencyKey },
    ),
  returnItem: (id: number, itemId: number, body: { quantity: number; note: string }, idempotencyKey: string) =>
    http.send('POST', `/market/consignments/${id}/items/${itemId}/return`, { quantity: body.quantity, note: clean(body.note) }, consignmentDetailSchema, {
      idempotencyKey,
    }),
  settle: (id: number, body: { paid_on: string; method: string; note: string }, idempotencyKey: string) =>
    http.send('POST', `/market/consignments/${id}/settle`, { paid_on: body.paid_on, method: clean(body.method), note: clean(body.note) }, settleResultSchema, {
      idempotencyKey,
    }),

  cycles: (page: number) =>
    http.request('/market/cycles', { schema: z.array(cycleSchema), query: { page } }).then((r) => ({ data: r.data, meta: r.meta })),
  cycle: (id: number) => http.get(`/market/cycles/${id}`, cycleDetailSchema),
  createCycle: (input: CycleInput, idempotencyKey: string) =>
    http.send('POST', '/market/cycles', { ...input, name: input.name.trim(), notes: clean(input.notes) }, cycleSchema, { idempotencyKey }),
  cycleStatus: (id: number, status: CycleStatus) => http.send('POST', `/market/cycles/${id}/status`, { status }, cycleSchema),
  placeOrder: (id: number, input: CycleOrderInput, idempotencyKey: string) =>
    http.send('POST', `/market/cycles/${id}/orders`, cycleOrderBody(input), cycleOrderSchema, { idempotencyKey }),
  deliver: (id: number, orderId: number, paid: string, idempotencyKey: string) =>
    http.send('POST', `/market/cycles/${id}/orders/${orderId}/deliver`, priceForApi(paid) ? { paid: priceForApi(paid) } : {}, cycleOrderSchema, { idempotencyKey }),
  cancelOrder: (id: number, orderId: number) => http.send('POST', `/market/cycles/${id}/orders/${orderId}/cancel`, {}, cycleOrderSchema),
};

/** "2026-03-18" → "18/03/2026". */
export function fmtDate(iso: string | null | undefined): string {
  if (!iso) return '—';
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso);
  return m ? `${m[3]}/${m[2]}/${m[1]}` : iso;
}

/** Cantidades: enteras sin decimales, si no con coma ("2,5"). */
export function fmtQty(q: number): string {
  return Number.isInteger(q) ? String(q) : String(Math.round(q * 1000) / 1000).replace('.', ',');
}

export const isIsoDate = (v: string) => /^\d{4}-\d{2}-\d{2}$/.test(v.trim()) && !Number.isNaN(new Date(`${v.trim()}T12:00:00`).getTime());

/** Fecha de hoy en el dispositivo (AAAA-MM-DD). */
export function todayIso(d: Date = new Date()): string {
  const p = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
}

/** Número de lo que escribe el usuario ("2,5" → 2.5); null si no es válido. */
export function parseQty(text: string): number | null {
  const t = text.trim().replace(',', '.');
  if (!/^\d+(\.\d+)?$/.test(t)) return null;
  return Number(t);
}
