import { z } from 'zod';

import { zBool, zNum, zStr } from '@/core/schemas/common';
import { http } from '@/services/api/http';

/**
 * Administración de Conur TV (`RadioAdminOpsController`, `RadioTeamOpsController`, `RadioHoursOpsController`).
 * Licencia `radio` en estas rutas; capacidades radio.view/create/update/delete/horas/pagos/cuentas.
 * Importes en pesos (float) como los manda la API; el panel del operador (src/modules/radio) no cambia.
 */

export const WEEKDAYS: Record<number, string> = { 1: 'Lunes', 2: 'Martes', 3: 'Miércoles', 4: 'Jueves', 5: 'Viernes', 6: 'Sábado', 7: 'Domingo' };

/** Etiquetas de los disparadores de avisos (config/radio.php); la API sólo manda las claves. */
export const TRIGGER_LABELS: Record<string, string> = {
  ASIGNACION: 'Asignación a una emisión',
  CAMBIO_OPERADOR: 'Cambio de operador',
  CAMBIO_HORARIO: 'Cambio de fecha u horario',
  CANCELACION: 'Emisión cancelada',
  RECORDATORIO_24H: 'Recordatorio 24 h antes',
  RECORDATORIO_1H: 'Recordatorio 1 h antes',
};
export const CHANNELS = { app: 'App', whatsapp: 'WhatsApp' } as const;
export type Channel = keyof typeof CHANNELS;

export const TASKS: Record<string, string> = { VIDEO: 'Video (emisión)', HORA_INTERMEDIA: 'Hora intermedia', FERIADO: 'Feriado', OTRA: 'Otra tarea' };
export const PAYMENT_METHODS = ['Efectivo', 'Transferencia', 'Mercado Pago', 'Otro'];

const named = z.looseObject({ id: z.number(), name: z.string() });
const namedOrNull = named.nullable().optional().transform((v) => v ?? null);
const zAmount = zNum.catch(0);

/** `{ DISPARADOR: ['app','whatsapp'] }`; una lista vacía de PHP llega como [] y se toma como {}. */
const triggersSchema = z.preprocess(
  (v) => (Array.isArray(v) || v == null ? {} : v),
  z.record(z.string(), z.array(z.string()).catch([])),
);
export type Triggers = z.infer<typeof triggersSchema>;

// ── Grilla ──────────────────────────────────────────────────────────────────

export const slotSchema = z.looseObject({
  id: z.number(),
  date: z.string(),
  start: z.string(),
  end: z.string(),
  starts_at: zStr,
  ends_at: zStr,
  program: z
    .looseObject({ id: z.number(), name: z.string(), host: zStr, color: zStr })
    .nullable()
    .optional()
    .transform((v) => v ?? null),
  operators: z.array(named).catch([]),
  requires_studio: zBool,
  status: z.string(),
  cancelled: zBool,
  notes: zStr,
  triggers: triggersSchema.catch({}),
});
export type Slot = z.infer<typeof slotSchema>;

export const pendingWhatsappSchema = z.looseObject({
  id: z.number(),
  operator: zStr,
  title: z.string(),
  message: zStr,
  whatsapp_url: zStr,
  trigger: zStr,
  created_at: zStr,
});
export type PendingWhatsapp = z.infer<typeof pendingWhatsappSchema>;

export const gridSchema = z.looseObject({
  from: z.string(),
  to: z.string(),
  previous: z.string(),
  next: z.string(),
  operator_filter: namedOrNull,
  days: z.array(
    z.looseObject({
      date: z.string(),
      slots: z.array(slotSchema).catch([]),
      space: z.array(z.looseObject({ start: z.string(), end: z.string(), label: zStr })).catch([]),
    }),
  ),
  programs: z.array(z.looseObject({ id: z.number(), name: z.string(), duration_minutes: zNum.catch(60), requires_studio: zBool, color: zStr })).catch([]),
  operators: z.array(named).catch([]),
  triggers: triggersSchema.catch({}),
  pending_whatsapp: z.array(pendingWhatsappSchema).catch([]),
  can: z.looseObject({ create: zBool, update: zBool }).catch({ create: false, update: false }),
});
export type Grid = z.infer<typeof gridSchema>;

// ── Programas ───────────────────────────────────────────────────────────────

export const programSchema = z.looseObject({
  id: z.number(),
  name: z.string(),
  host: zStr,
  description: zStr,
  duration_minutes: zNum.catch(60),
  operators_needed: zNum.catch(1),
  weekday: zNum.nullable().optional().transform((v) => v ?? null),
  weekday_label: zStr,
  preferred_start: zStr,
  requires_studio: zBool,
  is_active: zBool,
  color: zStr,
  operators: z.array(named).catch([]),
});
export type Program = z.infer<typeof programSchema>;

const canCrud = z.looseObject({ create: zBool, update: zBool, delete: zBool }).catch({ create: false, update: false, delete: false });
export const programsSchema = z.looseObject({ programs: z.array(programSchema), can: canCrud });

// ── Operadores ──────────────────────────────────────────────────────────────

export const availabilitySchema = z.looseObject({ id: z.number(), weekday: zNum, weekday_label: zStr, starts_at: z.string(), ends_at: z.string() });
export const accountSchema = z.looseObject({ id: z.number(), name: z.string(), username: zStr, role: zStr });

export const operatorSchema = z.looseObject({
  id: z.number(),
  name: z.string(),
  phone: zStr,
  notes: zStr,
  is_active: zBool,
  user: accountSchema.nullable().optional().transform((v) => v ?? null),
  availability: z.array(availabilitySchema).catch([]),
});
export type Operator = z.infer<typeof operatorSchema>;
export const operatorsSchema = z.looseObject({ operators: z.array(operatorSchema), can: canCrud });

export const operatorDetailSchema = operatorSchema.extend({
  hourly_rate: zNum.nullable().optional().transform((v) => v ?? null),
  local_hourly_rate: zNum.nullable().optional().transform((v) => v ?? null),
  account_roles: z.array(z.string()).catch([]),
  linkable_users: z.array(accountSchema).catch([]),
  can: z.looseObject({ update: zBool, accounts: zBool, payments: zBool }).catch({ update: false, accounts: false, payments: false }),
});
export type OperatorDetail = z.infer<typeof operatorDetailSchema>;

// ── Banco de horas y pagos ──────────────────────────────────────────────────

export const hourSchema = z.looseObject({
  id: z.number(),
  radio_operator_id: z.number(),
  date: z.string(),
  starts_at: z.string(),
  ends_at: z.string(),
  minutes: zNum.catch(0),
  hours: z.string().catch(''),
  task: z.string(),
  task_label: zStr,
  program: namedOrNull,
  rate: zAmount,
  amount: zAmount,
  from_grid: zBool,
  paid: zBool,
  payment_id: z.number().nullable().optional().transform((v) => v ?? null),
  notes: zStr,
});
export type Hour = z.infer<typeof hourSchema>;

export const hoursSchema = z.looseObject({
  month: z.string(),
  month_label: zStr,
  previous: z.string(),
  next: z.string(),
  summary: z
    .array(
      z.looseObject({
        operator: named,
        minutes: zNum.catch(0),
        hours: z.string().catch(''),
        amount: zAmount,
        paid: zAmount,
        pending: zAmount,
        rows: zNum.catch(0),
      }),
    )
    .catch([]),
  operator: z.looseObject({ id: z.number(), name: z.string(), hourly_rate: zAmount }).nullable().optional().transform((v) => v ?? null),
  detail: z.array(hourSchema).catch([]),
  local_hourly_rate: zAmount,
  tasks: z.record(z.string(), z.string()).catch(TASKS),
  methods: z.array(z.string()).catch(PAYMENT_METHODS),
  operators: z.array(named).catch([]),
  programs: z.array(named).catch([]),
  can: z.looseObject({ edit: zBool, payments: zBool }).catch({ edit: false, payments: false }),
});
export type HoursPayload = z.infer<typeof hoursSchema>;

export const paymentSchema = z.looseObject({
  id: z.number(),
  number: z.string(),
  direction: z.string(),
  kind: zStr,
  concept: zStr,
  amount: zAmount,
  minutes: zNum.nullable().optional().transform((v) => v ?? null),
  paid_at: zStr,
  period: zStr,
  method: zStr,
  reference: zStr,
  notes: zStr,
  operator: namedOrNull,
  program: namedOrNull,
  slot_id: z.number().nullable().optional().transform((v) => v ?? null),
  has_receipt: zBool,
  receipt_name: zStr,
  receipt_url: zStr,
});
export type Payment = z.infer<typeof paymentSchema>;

export const paymentDetailSchema = paymentSchema.extend({
  hours: z.array(hourSchema).catch([]),
  can: z.looseObject({ manage: zBool }).catch({ manage: false }),
});
export type PaymentDetail = z.infer<typeof paymentDetailSchema>;

export const paymentsSchema = z.looseObject({
  month: z.string(),
  previous: z.string(),
  next: z.string(),
  payments: z.array(paymentSchema),
  expenses: zAmount,
  income: zAmount,
  by_operator: z.array(z.looseObject({ operator_id: z.number(), name: z.string(), payments: zNum.catch(0), minutes: zNum.catch(0), amount: zAmount })).catch([]),
  methods: z.array(z.string()).catch(PAYMENT_METHODS),
});
export type PaymentsPayload = z.infer<typeof paymentsSchema>;

// ── Entradas ────────────────────────────────────────────────────────────────

export type SlotInput = { radio_program_id: number; date: string; time: string; operator_ids: number[]; notes: string; triggers: Triggers };

export type ProgramInput = {
  name: string;
  host: string;
  description: string;
  duration_minutes: number;
  operators_needed: number;
  weekday: number | null;
  preferred_start: string;
  requires_studio: boolean;
  is_active: boolean;
  color: string;
  operator_ids: number[];
};

export type OperatorInput = { name: string; phone: string; notes: string; is_active: boolean; user_id: number | null; hourly_rate?: string };

export type HourInput = {
  radio_operator_id: number;
  radio_program_id: number | null;
  date: string;
  starts_at: string;
  ends_at: string;
  task: string;
  rate: string;
  notes: string;
};

export type SettleInput = { mes: string; paid_at: string; method: string; reference: string; notes: string };

export type PaymentInput = {
  direction: 'EGRESO' | 'INGRESO';
  concept: string;
  amount: number;
  paid_at: string;
  radio_operator_id: number | null;
  radio_program_id: number | null;
  method: string;
  reference: string;
  notes: string;
};

const clean = (v: string | null | undefined): string | null => (v && v.trim() ? v.trim() : null);
const num = (v: string): number | null => {
  const t = v.trim().replace(',', '.');
  return t && /^\d+(\.\d+)?$/.test(t) ? Number(t) : null;
};

/**
 * Todos los disparadores conocidos con su lista de canales: el backend distingue "desmarcado" (lista vacía)
 * de "no enviado" (toma el default del local).
 */
export function triggersBody(triggers: Triggers): Record<string, string[]> {
  const out: Record<string, string[]> = {};
  for (const [k, v] of Object.entries(triggers)) out[k] = v.filter((c) => c === 'app' || c === 'whatsapp');
  return out;
}

export function programBody(p: ProgramInput) {
  return {
    name: p.name.trim(),
    host: clean(p.host),
    description: clean(p.description),
    duration_minutes: p.duration_minutes,
    operators_needed: p.operators_needed,
    weekday: p.weekday,
    preferred_start: clean(p.preferred_start),
    // El backend toma el booleano ausente como false: se mandan siempre.
    requires_studio: p.requires_studio,
    is_active: p.is_active,
    color: clean(p.color),
    operator_ids: p.operator_ids,
  };
}

export function operatorBody(o: OperatorInput, withRate: boolean) {
  const body: Record<string, unknown> = { name: o.name.trim(), phone: clean(o.phone), notes: clean(o.notes), is_active: o.is_active, user_id: o.user_id };
  if (withRate) body.hourly_rate = o.hourly_rate && o.hourly_rate.trim() ? num(o.hourly_rate) : null;
  return body;
}

export function hourBody(h: HourInput, withRate: boolean) {
  return {
    radio_operator_id: h.radio_operator_id,
    radio_program_id: h.radio_program_id,
    date: h.date.trim(),
    starts_at: h.starts_at.trim(),
    ends_at: h.ends_at.trim(),
    task: h.task,
    ...(withRate && h.rate.trim() ? { rate: num(h.rate) } : {}),
    notes: clean(h.notes),
  };
}

export const conurtvApi = {
  grid: (desde: string | null, operador: number | null) => http.get('/radio/grid', gridSchema, { query: { desde: desde ?? undefined, operador: operador ?? undefined } }),
  createSlot: (input: SlotInput, idempotencyKey: string) =>
    http.send('POST', '/radio/slots', { ...input, notes: clean(input.notes), triggers: triggersBody(input.triggers) }, slotSchema, { idempotencyKey }),
  updateSlot: (id: number, input: SlotInput) =>
    http.send('PUT', `/radio/slots/${id}`, { ...input, notes: clean(input.notes), triggers: triggersBody(input.triggers) }, slotSchema),
  cancelSlot: (id: number) => http.send('POST', `/radio/slots/${id}/cancel`, {}, slotSchema),
  markSent: (id: number) => http.send('POST', `/radio/avisos/${id}/sent`, {}, z.looseObject({ id: z.number(), status: zStr })),

  programs: () => http.get('/radio/programs', programsSchema),
  program: (id: number) => http.get(`/radio/programs/${id}`, programSchema),
  saveProgram: (id: number | null, input: ProgramInput) =>
    id ? http.send('PUT', `/radio/programs/${id}`, programBody(input), programSchema) : http.send('POST', '/radio/programs', programBody(input), programSchema),
  deleteProgram: (id: number) => http.send('DELETE', `/radio/programs/${id}`, undefined, z.unknown()),

  operators: () => http.get('/radio/operators', operatorsSchema),
  operator: (id: number) => http.get(`/radio/operators/${id}`, operatorDetailSchema),
  saveOperator: (id: number | null, input: OperatorInput, withRate: boolean) =>
    id
      ? http.send('PUT', `/radio/operators/${id}`, operatorBody(input, withRate), operatorSchema)
      : http.send('POST', '/radio/operators', operatorBody(input, false), operatorSchema),
  deleteOperator: (id: number) => http.send('DELETE', `/radio/operators/${id}`, undefined, z.unknown()),
  addAvailability: (id: number, body: { weekday: number; starts_at: string; ends_at: string }) =>
    http.send('POST', `/radio/operators/${id}/availability`, body, operatorSchema),
  removeAvailability: (id: number, windowId: number) => http.send('DELETE', `/radio/operators/${id}/availability/${windowId}`, undefined, operatorSchema),
  createAccount: (id: number, body: { username: string; password: string; password_confirmation: string; role: string }) =>
    http.send('POST', `/radio/operators/${id}/account`, body, operatorSchema),
  changePassword: (id: number, body: { password: string; password_confirmation: string }) =>
    http.send('PUT', `/radio/operators/${id}/account`, body, z.unknown()),

  hours: (mes: string | null, operador: number | null) => http.get('/radio/hours', hoursSchema, { query: { mes: mes ?? undefined, operador: operador ?? undefined } }),
  addHours: (input: HourInput, withRate: boolean, idempotencyKey: string) => http.send('POST', '/radio/hours', hourBody(input, withRate), hourSchema, { idempotencyKey }),
  updateHours: (id: number, input: HourInput, withRate: boolean) => http.send('PUT', `/radio/hours/${id}`, hourBody(input, withRate), hourSchema),
  deleteHours: (id: number) => http.send('DELETE', `/radio/hours/${id}`, undefined, z.unknown()),
  importHours: (mes: string) =>
    http.send('POST', '/radio/hours/import', { mes }, z.looseObject({ created: zNum.catch(0), updated: zNum.catch(0), removed: zNum.catch(0) }), { timeoutMs: 60_000 }),
  setRate: (rate: number) => http.send('PUT', '/radio/hours/rate', { hourly_rate: rate }, z.looseObject({ local_hourly_rate: zAmount })),
  /** Liquida el mes del operador. Sin comprobante (la app no adjunta archivos todavía): va como JSON. */
  settle: (operatorId: number, input: SettleInput, idempotencyKey: string) =>
    http.send(
      'POST',
      `/radio/hours/settle/${operatorId}`,
      { mes: input.mes, paid_at: input.paid_at.trim(), method: clean(input.method), reference: clean(input.reference), notes: clean(input.notes) },
      paymentDetailSchema,
      { idempotencyKey },
    ),

  payments: (mes: string | null, operador: number | null, programa: number | null) =>
    http.get('/radio/payments', paymentsSchema, { query: { mes: mes ?? undefined, operador: operador ?? undefined, programa: programa ?? undefined } }),
  payment: (id: number) => http.get(`/radio/payments/${id}`, paymentDetailSchema),
  createPayment: (input: PaymentInput, idempotencyKey: string) =>
    http.send(
      'POST',
      '/radio/payments',
      {
        direction: input.direction,
        concept: input.concept.trim(),
        amount: input.amount,
        paid_at: input.paid_at.trim(),
        radio_operator_id: input.radio_operator_id,
        radio_program_id: input.radio_program_id,
        method: clean(input.method),
        reference: clean(input.reference),
        notes: clean(input.notes),
      },
      paymentDetailSchema,
      { idempotencyKey },
    ),
  deletePayment: (id: number) => http.send('DELETE', `/radio/payments/${id}`, undefined, z.unknown()),
};

// ── Formato ─────────────────────────────────────────────────────────────────

/** Pesos (float de la API) → "$ 12.000" / "$ 2.500,50". */
export function formatPesos(amount: number): string {
  const cents = Math.round(amount * 100);
  const abs = Math.abs(cents);
  const int = String(Math.floor(abs / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  const dec = abs % 100;
  return `${cents < 0 ? '-' : ''}$ ${int}${dec ? `,${String(dec).padStart(2, '0')}` : ''}`;
}

/** "2026-03-18" → "Mié 18/03". */
export function dayLabel(iso: string): string {
  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso);
  if (!m) return iso;
  const d = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
  const names = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
  return `${names[d.getDay()]} ${m[3]}/${m[2]}`;
}

/** "2026-03" → "marzo 2026". */
export function monthLabel(ym: string): string {
  const m = /^(\d{4})-(\d{2})$/.exec(ym);
  if (!m) return ym;
  const names = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
  return `${names[Number(m[2]) - 1]} ${m[1]}`;
}

export const isDate = (v: string) => /^\d{4}-\d{2}-\d{2}$/.test(v.trim()) && !Number.isNaN(new Date(`${v.trim()}T12:00:00`).getTime());
export const isTime = (v: string) => /^([01]\d|2[0-3]):[0-5]\d$/.test(v.trim());
export const isHexColor = (v: string) => /^#[0-9A-Fa-f]{6}$/.test(v.trim());

/** Monto en pesos que escribe el usuario ("2.500,50") → número; null si no es válido o es cero. */
export function parsePesos(text: string): number | null {
  const t = text.replace(/\$/g, '').replace(/\s/g, '');
  if (!t) return null;
  const normalized = t.includes(',') ? t.replace(/\./g, '').replace(',', '.') : /^\d{1,3}(\.\d{3})+$/.test(t) ? t.replace(/\./g, '') : t;
  if (!/^\d+(\.\d{1,2})?$/.test(normalized)) return null;
  const n = Number(normalized);
  return n > 0 ? n : null;
}
