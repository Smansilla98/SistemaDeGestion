import { z } from 'zod';

import { centsToApi, type Cents } from '@/core/format/money';
import { zBool, zList, zMoney, zNum, zStr } from '@/core/schemas/common';
import { http } from '@/services/api/http';

import type { CrudValues } from './components/CrudScreen';

/** ABM de administración: clientes, eventos, actividades recurrentes, gastos fijos, cajas y medios de cobro. */

const s = (v: CrudValues[string] | undefined) => (typeof v === 'string' && v.trim() ? v.trim() : null);
const n = (v: CrudValues[string] | undefined) => (v === null || v === '' || v === undefined ? null : Number(v));
const day = (v: unknown) => (typeof v === 'string' ? v.slice(0, 10) : '');
const hhmm = (v: unknown) => (typeof v === 'string' ? v.slice(0, 5) : '');

export const clientSchema = z.looseObject({ id: z.number(), name: z.string(), phone: zStr, email: zStr, notes: zStr });
export type Client = z.infer<typeof clientSchema>;

export const EVENT_STATUS: Record<string, string> = { PROGRAMADO: 'Programado', EN_CURSO: 'En curso', FINALIZADO: 'Finalizado', CANCELADO: 'Cancelado' };
export const eventSchema = z.looseObject({ id: z.number(), name: z.string(), description: zStr, date: zStr, time: zStr, expected_attendance: zNum.nullable().catch(null), status: z.string().catch('PROGRAMADO') });
export type AdminEvent = z.infer<typeof eventSchema>;

export const WEEKDAYS: Record<string, string> = { MONDAY: 'Lunes', TUESDAY: 'Martes', WEDNESDAY: 'Miércoles', THURSDAY: 'Jueves', FRIDAY: 'Viernes', SATURDAY: 'Sábado', SUNDAY: 'Domingo' };
export const recurringSchema = z.looseObject({
  id: z.number(),
  name: z.string(),
  description: zStr,
  day_of_week: z.string(),
  start_time: zStr,
  end_time: zStr,
  expected_attendance: zNum.nullable().catch(null),
  start_date: zStr,
  end_date: zStr,
  is_active: zBool.catch(true),
});
export type Recurring = z.infer<typeof recurringSchema>;

/** Espejo de `FixedExpense::categoriesForType` (la columna es ENUM). */
export const EXPENSE_CATEGORIES: Record<'GASTO' | 'INGRESO', Record<string, string>> = {
  GASTO: { ALQUILER: 'Alquiler', SERVICIOS: 'Servicios', PERSONAL: 'Personal', OPERATIVOS: 'Operativos', OTROS: 'Otros gastos' },
  INGRESO: { CANON: 'Canon / Alquiler cobrado', TALLER: 'Taller / Actividades', CONTRATO: 'Contrato fijo', SUBSIDIO: 'Subsidio / Aporte', OTROS: 'Otros ingresos' },
};
export const categoryLabel = (type: string, category: string | null | undefined) =>
  (category && (EXPENSE_CATEGORIES[type as 'GASTO' | 'INGRESO']?.[category] ?? category)) || '';

export const FREQUENCIES: Record<string, string> = { MENSUAL: 'Mensual', QUINCENAL: 'Quincenal', SEMANAL: 'Semanal', DIARIO: 'Diario', ANUAL: 'Anual' };
export const fixedExpenseSchema = z.looseObject({
  id: z.number(),
  name: z.string(),
  description: zStr,
  type: z.string(),
  category: zStr,
  amount: zMoney,
  frequency: z.string(),
  due_day: zNum.nullable().catch(null),
  start_date: zStr,
  end_date: zStr,
  is_active: zBool.catch(true),
});
export type FixedExpense = z.infer<typeof fixedExpenseSchema>;

export const registerSchema = z.looseObject({ id: z.number(), name: z.string(), is_active: zBool.catch(true) });
export type CashRegister = z.infer<typeof registerSchema>;

/** Medios de Patuka (`PaymentMethodConfiguration::types()`): sin Mercado Pago. */
export const PAYMENT_TYPES = ['EFECTIVO', 'DEBITO', 'CREDITO', 'TRANSFERENCIA', 'QR'] as const;
export const paymentConfigSchema = z.looseObject({
  id: z.number().optional(),
  type: z.string(),
  label: zStr,
  is_active: zBool.catch(true),
  sort_order: zNum.catch(0),
  alias: zStr,
  cvu: zStr,
  cbu: zStr,
  account_holder: zStr,
  cuit: zStr,
  instructions: zStr,
  qr_image_url: zStr,
});
export type PaymentConfig = z.infer<typeof paymentConfigSchema>;

const send = (method: 'POST' | 'PUT', path: string, body: unknown) => http.send(method, path, body, z.unknown());
const upsert = (base: string, id: number | null, body: unknown) => (id ? send('PUT', `${base}/${id}`, body) : send('POST', base, body));
const del = (path: string) => http.send('DELETE', path, undefined, z.unknown());

export const adminApi = {
  clients: () => http.get('/clients', zList(clientSchema), { query: { per_page: 200 } }),
  saveClient: (id: number | null, v: CrudValues) => upsert('/clients', id, { name: s(v.name), phone: s(v.phone), email: s(v.email), notes: s(v.notes) }),
  deleteClient: (id: number) => del(`/clients/${id}`),

  events: () => http.get('/events', z.array(eventSchema)),
  saveEvent: (id: number | null, v: CrudValues) =>
    upsert('/events', id, { name: s(v.name), description: s(v.description), date: s(v.date), time: s(v.time), expected_attendance: n(v.expected_attendance), status: v.status || 'PROGRAMADO' }),
  deleteEvent: (id: number) => del(`/events/${id}`),

  recurring: () => http.get('/recurring-activities', z.array(recurringSchema)),
  saveRecurring: (id: number | null, v: CrudValues) =>
    upsert('/recurring-activities', id, {
      name: s(v.name),
      description: s(v.description),
      day_of_week: v.day_of_week,
      start_time: s(v.start_time),
      end_time: s(v.end_time),
      expected_attendance: n(v.expected_attendance),
      start_date: s(v.start_date),
      end_date: s(v.end_date),
      is_active: !!v.is_active,
    }),
  deleteRecurring: (id: number) => del(`/recurring-activities/${id}`),

  fixedExpenses: () => http.get('/fixed-expenses', z.array(fixedExpenseSchema)),
  saveFixedExpense: (id: number | null, v: CrudValues) =>
    upsert('/fixed-expenses', id, {
      name: s(v.name),
      description: s(v.description),
      type: v.type,
      category: s(v.category),
      amount: centsToApi((v.amount as Cents | null) ?? 0),
      frequency: v.frequency,
      due_day: n(v.due_day),
      start_date: s(v.start_date),
      end_date: s(v.end_date),
      is_active: !!v.is_active,
    }),
  deleteFixedExpense: (id: number) => del(`/fixed-expenses/${id}`),

  registers: () => http.get('/cash/registers', z.array(registerSchema), { query: { all: 1 } }),
  saveRegister: (id: number | null, v: CrudValues) => upsert('/cash/registers', id, { name: s(v.name), is_active: !!v.is_active }),
  deleteRegister: (id: number) => del(`/cash/registers/${id}`),

  paymentConfigs: () => http.get('/payment-method-configurations', z.array(paymentConfigSchema)),
  savePaymentConfig: (id: number | null, type: string, v: Partial<Record<keyof PaymentConfig, unknown>>) =>
    id
      ? send('PUT', `/payment-method-configurations/${id}`, v)
      : send('POST', '/payment-method-configurations', { ...v, type }),
  disablePaymentConfig: (id: number) => del(`/payment-method-configurations/${id}`),
};

export const formValues = {
  client: (c: Client | null): CrudValues => ({ name: c?.name ?? '', phone: c?.phone ?? '', email: c?.email ?? '', notes: c?.notes ?? '' }),
  event: (e: AdminEvent | null): CrudValues => ({
    name: e?.name ?? '',
    description: e?.description ?? '',
    date: day(e?.date),
    time: hhmm(e?.time),
    expected_attendance: e?.expected_attendance != null ? String(e.expected_attendance) : '',
    status: e?.status ?? 'PROGRAMADO',
  }),
  recurring: (r: Recurring | null): CrudValues => ({
    name: r?.name ?? '',
    description: r?.description ?? '',
    day_of_week: r?.day_of_week ?? 'MONDAY',
    start_time: hhmm(r?.start_time),
    end_time: hhmm(r?.end_time),
    expected_attendance: r?.expected_attendance != null ? String(r.expected_attendance) : '',
    start_date: day(r?.start_date),
    end_date: day(r?.end_date),
    is_active: r?.is_active ?? true,
  }),
  fixedExpense: (f: FixedExpense | null): CrudValues => ({
    name: f?.name ?? '',
    description: f?.description ?? '',
    type: f?.type ?? 'GASTO',
    category: f?.category ?? 'OTROS',
    amount: f?.amount ?? null,
    frequency: f?.frequency ?? 'MENSUAL',
    due_day: f?.due_day != null ? String(f.due_day) : '',
    start_date: day(f?.start_date),
    end_date: day(f?.end_date),
    is_active: f?.is_active ?? true,
  }),
  register: (r: CashRegister | null): CrudValues => ({ name: r?.name ?? '', is_active: r?.is_active ?? true }),
};
