import { z } from 'zod';

import { type Cents, centsToApi } from '@/core/format/money';
import { zBool, zList, zMoney, zMoneyOrNull, zNum, zStr } from '@/core/schemas/common';
import type { CartLine } from '@/features/orders/api';
import { http } from '@/services/api/http';

/** Caja, cobros y venta rápida (`CashOpsController`, `TableOpsController::pay`, `QuickSaleOpsController`). */

/** Medios de Patuka (`PaymentMethodConfiguration::types()`): sin Mercado Pago. */
export const PAYMENT_TYPES = ['EFECTIVO', 'DEBITO', 'CREDITO', 'TRANSFERENCIA', 'QR'] as const;
export type PaymentType = (typeof PAYMENT_TYPES)[number] | (string & {});

export const PAYMENT_LABEL: Record<string, string> = {
  EFECTIVO: 'Efectivo',
  DEBITO: 'Débito',
  CREDITO: 'Crédito',
  TRANSFERENCIA: 'Transferencia',
  QR: 'QR',
  MERCADOPAGO: 'Mercado Pago',
  MIXTO: 'Mixto',
};
export const paymentLabel = (type: string) => PAYMENT_LABEL[type] ?? type;

export const paymentMethodSchema = z
  .looseObject({ type: z.string(), label: zStr, is_active: zBool.optional(), sort_order: zNum.nullable().optional(), qr_image_url: zStr })
  .transform((m) => ({ type: m.type, label: m.label ?? paymentLabel(m.type), qrImageUrl: m.qr_image_url, sortOrder: m.sort_order ?? 0 }));
export type PaymentMethod = z.infer<typeof paymentMethodSchema>;

const sessionSchema = z
  .looseObject({
    id: z.number(),
    status: z.string(),
    cash_register_id: z.number().nullable().optional(),
    cash_register: z.looseObject({ name: z.string() }).nullable().optional(),
    register: zStr,
    user: z.union([z.string(), z.looseObject({ name: z.string() })]).nullable().optional(),
    initial_amount: zMoney,
    final_amount: zMoneyOrNull.optional(),
    expected_amount: zMoneyOrNull.optional(),
    difference: zMoneyOrNull.optional(),
    opened_at: zStr,
    closed_at: zStr,
    notes: zStr,
  })
  .transform((s) => ({
    id: s.id,
    status: s.status,
    registerId: s.cash_register_id ?? null,
    register: s.register ?? s.cash_register?.name ?? 'Caja',
    user: typeof s.user === 'string' ? s.user : (s.user?.name ?? null),
    initialAmount: s.initial_amount,
    finalAmount: s.final_amount ?? null,
    expectedAmount: s.expected_amount ?? null,
    difference: s.difference ?? null,
    openedAt: s.opened_at,
    closedAt: s.closed_at,
    notes: s.notes,
  }));
export type CashSession = z.infer<typeof sessionSchema>;

const moneyMap = z.record(z.string(), zMoney).catch({});
/** `payment_breakdown` llega como objeto (v2) o como [] vacío (v1). */
const moneyMapLoose = z.preprocess((v) => (Array.isArray(v) ? {} : v), moneyMap);

export const summarySchema = z.looseObject({
  session: sessionSchema.nullable(),
  sales_total: zMoney,
  payments_count: zNum.catch(0),
  expected_amount: zMoney,
  payment_breakdown: moneyMapLoose.optional(),
  expected_by_method: moneyMapLoose.optional(),
  open_sessions: z.array(sessionSchema).catch([]),
});
export type CashSummary = z.infer<typeof summarySchema>;

export const sessionDetailSchema = z.looseObject({
  session: sessionSchema,
  sales_total: zMoney,
  ingresos: zMoney.optional(),
  egresos: zMoney.optional(),
  expected_amount: zMoney,
  payment_breakdown: moneyMapLoose.optional(),
  expected_by_method: moneyMapLoose.optional(),
  payments: z.array(z.looseObject({ id: z.number(), amount: zMoney, payment_method: z.string(), order_number: zStr, table: z.union([z.string(), z.number()]).nullable().optional(), created_at: zStr })).catch([]),
  movements: z
    .array(z.looseObject({ id: z.number(), type: z.string(), amount: zMoney, description: zStr, reference: zStr, payment_method: zStr, can_delete: zBool.optional(), created_at: zStr }))
    .catch([]),
  counts: z.array(z.looseObject({ payment_method: z.string(), expected_amount: zMoney, counted_amount: zMoney, difference: zMoney, reason: zStr })).catch([]),
});
export type CashSessionDetail = z.infer<typeof sessionDetailSchema>;

export const quickOrdersSchema = z.looseObject({
  caja_abierta: z.looseObject({ id: z.number() }).nullable(),
  pedidos: z.array(z.looseObject({ id: z.number(), number: z.string(), customer_name: zStr, status: z.string(), total: zMoney, items_count: zNum.catch(0), created_at: zStr })).catch([]),
});

export type PaymentInput = { method: string; amount: Cents; operationNumber?: string; notes?: string };

const paymentsBody = (payments: PaymentInput[]) =>
  payments.map((p) => ({
    payment_method: p.method,
    amount: centsToApi(p.amount),
    ...(p.operationNumber?.trim() ? { operation_number: p.operationNumber.trim() } : {}),
    ...(p.notes?.trim() ? { notes: p.notes.trim() } : {}),
  }));

export const cashApi = {
  session: () => http.get('/cash/session', sessionSchema.nullable()),
  summary: (sessionId?: number | null) => http.get('/cash/summary', summarySchema, { query: { session_id: sessionId ?? undefined }, conditional: true }),
  registers: () => http.get('/cash/registers', zList(z.looseObject({ id: z.number(), name: z.string(), is_active: zBool.optional() }))),
  createRegister: (name: string) => http.send('POST', '/cash/registers', { name, is_active: true }, z.unknown()),
  updateRegister: (id: number, body: { name?: string; is_active?: boolean }) => http.send('PUT', `/cash/registers/${id}`, body, z.unknown()),
  deleteRegister: (id: number) => http.send('DELETE', `/cash/registers/${id}`, undefined, z.unknown()),
  open: (registerId: number, initial: Cents, key: string) =>
    http.send('POST', `/cash/registers/${registerId}/open`, { initial_amount: centsToApi(initial) }, z.unknown(), { idempotencyKey: key }),
  close: (body: { sessionId?: number | null; counts: Record<string, Cents>; reasons: Record<string, string>; notes?: string }, key: string) =>
    http.send(
      'POST',
      '/cash/session/close',
      {
        session_id: body.sessionId ?? undefined,
        counts: Object.fromEntries(Object.entries(body.counts).map(([k, v]) => [k, centsToApi(v)])),
        reasons: Object.fromEntries(Object.entries(body.reasons).filter(([, v]) => v.trim())),
        final_amount: centsToApi(body.counts.EFECTIVO ?? 0),
        notes: body.notes?.trim() || undefined,
      },
      sessionSchema,
      { idempotencyKey: key },
    ),
  sessions: () => http.get('/cash/sessions', zList(sessionSchema)),
  sessionDetail: (id: number) => http.get(`/cash/sessions/${id}`, sessionDetailSchema),
  movement: (body: { type: 'INGRESO' | 'EGRESO'; amount: Cents; description: string; method?: string; reference?: string; sessionId?: number | null }, key: string) =>
    http.send(
      'POST',
      '/cash/movements',
      {
        type: body.type,
        amount: centsToApi(body.amount),
        description: body.description.trim(),
        payment_method: body.method ?? 'EFECTIVO',
        ...(body.reference?.trim() ? { reference: body.reference.trim() } : {}),
        session_id: body.sessionId ?? undefined,
      },
      z.unknown(),
      { idempotencyKey: key },
    ),
  deleteMovement: (id: number) => http.send('DELETE', `/cash/movements/${id}`, undefined, z.unknown()),
  paymentMethods: () => http.get('/payment-method-configurations/active', zList(paymentMethodSchema)),
  payTable: (tableId: number, payments: PaymentInput[], discountTypeId: number | null, key: string) =>
    http.send(
      'POST',
      `/tables/${tableId}/pay`,
      { payments: paymentsBody(payments), ...(discountTypeId ? { discount_type_id: discountTypeId } : {}) },
      z.looseObject({ session_id: z.number().nullable().optional(), change: zMoney.optional() }),
      { idempotencyKey: key },
    ),
  quickOrders: () => http.get('/quick-orders', quickOrdersSchema),
  quickSale: (body: { customerName: string; lines: CartLine[]; payments: PaymentInput[] }, key: string) =>
    http.send(
      'POST',
      '/quick-orders',
      {
        customer_name: body.customerName.trim(),
        items: body.lines.map((l) => ({ product_id: l.productId, quantity: l.quantity, ...(l.variantId ? { variant_id: l.variantId } : {}), ...(l.observations?.trim() ? { observations: l.observations.trim() } : {}) })),
        payments: paymentsBody(body.payments),
      },
      z.looseObject({ order_id: z.number(), number: z.string(), total: zMoney, total_paid: zMoney, change: zMoney }),
      { idempotencyKey: key },
    ),
};

/**
 * Reglas del cobro (espejo de `App\Services\Cash\PaymentChange`): el vuelto sale sólo del efectivo;
 * los medios no-efectivo no pueden superar el total.
 */
export function paymentPlan(total: Cents, payments: PaymentInput[]) {
  const paid = payments.reduce((s, p) => s + p.amount, 0);
  const nonCash = payments.filter((p) => p.method !== 'EFECTIVO').reduce((s, p) => s + p.amount, 0);
  const missing = Math.max(0, total - paid);
  const change = Math.max(0, paid - total);
  const nonCashExcess = Math.max(0, nonCash - total);
  const cash = paid - nonCash;
  const error =
    payments.length === 0
      ? 'Agregá al menos un pago.'
      : payments.some((p) => p.amount <= 0)
        ? 'Hay pagos sin importe.'
        : missing > 0
          ? 'Falta cubrir el total.'
          : nonCashExcess > 0
            ? 'Los pagos que no son efectivo superan el total.'
            : change > cash
              ? 'El vuelto no puede superar el efectivo entregado.'
              : null;
  return { paid, missing, change, error };
}
