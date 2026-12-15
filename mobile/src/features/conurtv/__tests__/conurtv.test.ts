import { installFakeApi } from '@/test/fakeApi';
import { fixture } from '@/test/helpers';

import {
  conurtvApi,
  dayLabel,
  formatPesos,
  gridSchema,
  hourBody,
  hoursSchema,
  monthLabel,
  operatorBody,
  operatorDetailSchema,
  operatorsSchema,
  parsePesos,
  paymentDetailSchema,
  paymentsSchema,
  programBody,
  programsSchema,
  slotSchema,
  triggersBody,
} from '../api';
import { hourErrors, paymentErrors, programErrors, slotErrors, windowErrors } from '../validation';

const body = (name: string) => fixture<{ data: unknown; message?: string }>(name);
const data = (name: string) => body(name).data;

describe('Conur TV: schemas con las formas de la API', () => {
  it('grilla semanal con emisiones, espacio, disparadores y avisos de WhatsApp', () => {
    const g = gridSchema.parse(data('radio_admin_grid_200'));
    expect(g.days).toHaveLength(7);
    expect(g.days[3]!.slots[0]).toMatchObject({ start: '18:00', program: { name: 'Vinilos', color: '#1e8081' }, operators: [{ name: 'Ana' }], cancelled: false });
    expect(g.days[4]!.space[0]).toMatchObject({ start: '20:00', label: 'Evento: Peña' });
    expect(g.triggers.RECORDATORIO_1H).toEqual(['app']);
    expect(g.pending_whatsapp[0]).toMatchObject({ id: 40, operator: 'Ana', whatsapp_url: expect.stringContaining('wa.me') });
    expect(g.can).toEqual({ create: true, update: true });
  });

  it('disparadores vacíos de PHP ([]) se leen como objeto', () => {
    const s = slotSchema.parse({ ...(data('radio_admin_grid_200') as { days: { slots: unknown[] }[] }).days[3]!.slots[0] as object, triggers: [] });
    expect(s.triggers).toEqual({});
  });

  it('programas, operadores y ficha del operador', () => {
    const p = programsSchema.parse(data('radio_admin_programs_200'));
    expect(p.programs[0]).toMatchObject({ weekday: 3, weekday_label: 'Miércoles', preferred_start: '18:00' });
    expect(p.programs[1]).toMatchObject({ weekday: null, color: null, requires_studio: false });
    const o = operatorsSchema.parse(data('radio_admin_operators_200'));
    expect(o.operators[0]!.availability[0]).toMatchObject({ weekday_label: 'Lunes', starts_at: '09:00' });
    expect(o.operators[1]!.user).toBeNull();
    expect(o.can.delete).toBe(false);
    const d = operatorDetailSchema.parse(data('radio_admin_operator_show_200'));
    expect(d).toMatchObject({ hourly_rate: 7000, local_hourly_rate: 5000, account_roles: ['OPERADOR_RADIO'], can: { accounts: true, payments: true } });
  });

  it('banco de horas y pagos (pesos float)', () => {
    const h = hoursSchema.parse(data('radio_admin_hours_200'));
    expect(h.summary[0]).toMatchObject({ hours: '1:30', amount: 12000, paid: 0, pending: 12000 });
    expect(h.detail[0]).toMatchObject({ minutes: 90, rate: 8000, from_grid: true, paid: false, payment_id: null });
    expect(h.tasks.VIDEO).toBe('Video (emisión)');
    const p = paymentsSchema.parse(data('radio_admin_payments_200'));
    expect(p.income).toBe(2500.5);
    expect(p.payments[1]).toMatchObject({ direction: 'INGRESO', operator: null, has_receipt: false, receipt_url: null });
    expect(p.by_operator[0]).toMatchObject({ operator_id: 1, amount: 12000 });
  });
});

describe('Conur TV: cuerpos y validaciones', () => {
  it('programa: requires_studio e is_active siempre explícitos', () => {
    const b = programBody({
      name: ' Vinilos ',
      host: '',
      description: '',
      duration_minutes: 60,
      operators_needed: 1,
      weekday: null,
      preferred_start: '',
      requires_studio: false,
      is_active: false,
      color: '',
      operator_ids: [],
    });
    expect(b).toEqual({
      name: 'Vinilos',
      host: null,
      description: null,
      duration_minutes: 60,
      operators_needed: 1,
      weekday: null,
      preferred_start: null,
      requires_studio: false,
      is_active: false,
      color: null,
      operator_ids: [],
    });
  });

  it('disparadores: canales válidos y "desmarcado" como lista vacía', () => {
    expect(triggersBody({ ASIGNACION: ['app', 'sms'], CANCELACION: [] })).toEqual({ ASIGNACION: ['app'], CANCELACION: [] });
  });

  it('operador: la tarifa sólo viaja si quien edita maneja pagos', () => {
    const o = { name: 'Ana', phone: '', notes: '', is_active: true, user_id: null, hourly_rate: '7000,50' };
    expect(operatorBody(o, false)).not.toHaveProperty('hourly_rate');
    expect(operatorBody(o, true)).toMatchObject({ hourly_rate: 7000.5, phone: null });
    expect(operatorBody({ ...o, hourly_rate: '' }, true)).toMatchObject({ hourly_rate: null });
  });

  it('horas: la tarifa sólo con permiso de pagos', () => {
    const h = { radio_operator_id: 1, radio_program_id: null, date: '2026-03-19', starts_at: '18:00', ends_at: '19:30', task: 'VIDEO', rate: '8000', notes: '' };
    expect(hourBody(h, false)).not.toHaveProperty('rate');
    expect(hourBody(h, true)).toMatchObject({ rate: 8000, notes: null });
    expect(hourErrors(h)).toEqual({});
    expect(hourErrors({ ...h, ends_at: '18:00' }).ends_at).toBeDefined();
  });

  it('validaciones de formularios', () => {
    expect(slotErrors({ radio_program_id: 2, date: '2026-03-19', time: '18:00', operator_ids: [1] })).toEqual({});
    expect(Object.keys(slotErrors({ radio_program_id: null, date: '19/03', time: '25:00', operator_ids: [] })).sort()).toEqual(['date', 'operators', 'program', 'time']);
    expect(programErrors({ name: 'X', host: '', description: '', duration_minutes: 10, operators_needed: 6, weekday: null, preferred_start: '9', requires_studio: true, is_active: true, color: 'rojo', operator_ids: [] })).toMatchObject({
      duration_minutes: expect.any(String),
      operators_needed: expect.any(String),
      preferred_start: expect.any(String),
      color: expect.any(String),
    });
    expect(windowErrors({ starts_at: '12:00', ends_at: '09:00' })).toMatch(/después/);
    expect(windowErrors({ starts_at: '09:00', ends_at: '12:00' })).toBeUndefined();
    expect(paymentErrors({ concept: 'Auspicio', amount: '2.500,50', paid_at: '2026-03-31' })).toEqual({});
    expect(paymentErrors({ concept: '', amount: '0', paid_at: 'x' })).toMatchObject({ concept: expect.any(String), amount: expect.any(String), paid_at: expect.any(String) });
  });

  it('formato', () => {
    expect(formatPesos(12000)).toBe('$ 12.000');
    expect(formatPesos(2500.5)).toBe('$ 2.500,50');
    expect(parsePesos('2.500,50')).toBe(2500.5);
    expect(parsePesos('0')).toBeNull();
    expect(monthLabel('2026-03')).toBe('marzo 2026');
    expect(dayLabel('2026-03-19')).toBe('Jue 19/03');
  });
});

describe('Conur TV: escrituras contra la API', () => {
  it('alta de emisión idempotente; cruces llegan en errors.conflictos', async () => {
    const api = installFakeApi({ 'POST /radio/slots': () => ({ status: 422, body: body('radio_admin_slot_conflict_422') }) });
    try {
      const err = await conurtvApi
        .createSlot({ radio_program_id: 2, date: '2026-03-19', time: '18:00', operator_ids: [1], notes: '', triggers: { ASIGNACION: ['app'] } }, 'clave-1')
        .catch((e: unknown) => e);
      expect(api.calls[0]!.headers['Idempotency-Key']).toBe('clave-1');
      expect(api.calls[0]!.body).toEqual({ radio_program_id: 2, date: '2026-03-19', time: '18:00', operator_ids: [1], notes: null, triggers: { ASIGNACION: ['app'] } });
      expect(err).toMatchObject({ kind: 'validation' });
      expect((err as { fieldErrors: Record<string, string[]> }).fieldErrors.conflictos).toHaveLength(2);
    } finally {
      api.restore();
    }
  });

  it('marcar aviso de WhatsApp como enviado', async () => {
    const api = installFakeApi({ 'POST /radio/avisos/40/sent': () => ({ body: { success: true, data: { id: 40, status: 'ENVIADA', sent_at: '2026-03-15T10:05:00-03:00' } } }) });
    try {
      const r = await conurtvApi.markSent(40);
      expect(r.data).toMatchObject({ id: 40, status: 'ENVIADA' });
    } finally {
      api.restore();
    }
  });

  it('liquidar horas sin comprobante (JSON) con Idempotency-Key', async () => {
    const api = installFakeApi({ 'POST /radio/hours/settle/1': () => ({ status: 201, body: body('radio_admin_settle_201') }) });
    try {
      const r = await conurtvApi.settle(1, { mes: '2026-03', paid_at: '2026-03-31', method: 'Transferencia', reference: '', notes: '' }, 'clave-2');
      expect(api.calls[0]!.headers['Idempotency-Key']).toBe('clave-2');
      expect(api.calls[0]!.body).toEqual({ mes: '2026-03', paid_at: '2026-03-31', method: 'Transferencia', reference: null, notes: null });
      const p = paymentDetailSchema.parse(r.data);
      expect(p).toMatchObject({ number: '000001', kind: 'LIQUIDACION', has_receipt: true, can: { manage: true } });
      expect(p.hours[0]).toMatchObject({ paid: true, payment_id: 9 });
    } finally {
      api.restore();
    }
  });

  it('grilla con filtros por query', async () => {
    const api = installFakeApi({ 'GET /radio/grid': () => ({ body: body('radio_admin_grid_200') }) });
    try {
      await conurtvApi.grid('2026-03-18', 3);
      expect(api.calls[0]!.query).toEqual({ desde: '2026-03-18', operador: '3' });
    } finally {
      api.restore();
    }
  });
});
