import { z } from 'zod';

import { installFakeApi } from '@/test/fakeApi';
import { fixture } from '@/test/helpers';

import {
  consignmentDetailSchema,
  consignmentsSchema,
  cycleDetailSchema,
  cycleOrderBody,
  cycleSchema,
  entrepreneurBody,
  entrepreneurDetailSchema,
  entrepreneursSchema,
  marketApi,
  priceForApi,
  productBody,
  productDetailSchema,
  productSchema,
} from '../api';
import { cycleFormErrors, invalidColors } from '../validation';

const body = (name: string) => fixture<{ data: unknown; meta?: unknown; message?: string }>(name);
const data = (name: string) => body(name).data;

describe('mercado: schemas con las formas de la API', () => {
  it('emprendedores con grupos, cantidad de productos y permisos', () => {
    const d = entrepreneursSchema.parse(data('market_entrepreneurs_200'));
    expect(d.entrepreneurs[0]).toMatchObject({ business_name: 'La Huerta', products_count: 1, groups: [{ id: 1, name: 'Feria de los sábados' }] });
    expect(d.entrepreneurs[1]).toMatchObject({ description: null, user_id: null });
    expect(d.can).toEqual({ create: true, update: true });
  });

  it('ficha del emprendedor con marca, productos y consignaciones', () => {
    const e = entrepreneurDetailSchema.parse(data('market_entrepreneur_show_200'));
    expect(e.brand.colors).toEqual(['#1e8081', '#c94a2d']);
    expect(e.contact).toMatchObject({ phone: '11 5555-0000' });
    expect(e.products[0]).toMatchObject({ name: 'Miel', price_cents: 500000 });
    expect(e.consignments[0]!.balance.owed_cents).toBe(450000);
  });

  it('productos paginados y ficha con movimientos firmados', () => {
    const list = z.array(productSchema).parse(data('market_products_200'));
    expect(list[1]).toMatchObject({ name: 'Pan', category: null, min_stock: null, stock_quantity: 0.5 });
    const p = productDetailSchema.parse(data('market_product_show_200'));
    expect(p.movements[0]).toMatchObject({ type: 'VENTA', quantity: -1, balance_after: 2 });
    expect(p.can.update).toBe(true);
  });

  it('consignaciones: total adeudado, ítems, liquidación', () => {
    const l = consignmentsSchema.parse(data('market_consignments_200'));
    expect(l.total_owed_cents).toBe(450000);
    expect(l.consignments[0]!.balance).toMatchObject({ gross_cents: 500000, commission_cents: 50000, pending_qty: 1 });
    const d = consignmentDetailSchema.parse(data('market_consignment_show_200'));
    expect(d.items[0]).toMatchObject({ product: { name: 'Miel' }, pending: 1, sold_cents: 500000 });
    expect(d.can).toEqual({ update: true, settle: true });
  });

  it('ciclos: lista paginada y detalle con pedidos, consolidado y contactos', () => {
    const [c] = z.array(cycleSchema).parse(data('market_cycles_200'));
    expect(c).toMatchObject({ status: 'ABIERTO', accepts_orders: true, orders_count: 1, delivery_on: '2026-12-20' });
    const d = cycleDetailSchema.parse(data('market_cycle_show_200'));
    expect(d.orders[0]).toMatchObject({ status: 'PENDIENTE', paid_cents: null, total_cents: 1000000 });
    expect(d.orders[0]!.items[0]).toMatchObject({ market_product_id: 7, line_cents: 1000000 });
    expect(d.consolidated[0]).toMatchObject({ quantity: 2, stock: 2 });
    expect(d.contacts).toEqual([{ id: 30, name: 'Marta' }]);
    expect(d.can.manage).toBe(true);
  });
});

describe('mercado: cuerpos que se envían', () => {
  it('precios en pesos como texto', () => {
    expect(priceForApi('1.500,50')).toBe('1500,50');
    expect(priceForApi('2000')).toBe('2000');
    expect(priceForApi('abc')).toBeNull();
  });

  it('producto: en el alta va el emprendedor; en la edición siempre is_active', () => {
    const input = { name: ' Miel ', category: '', unit: 'frasco', price: '5000', min_stock: '1,5', entrepreneur_id: 3, is_active: false };
    expect(productBody(input, false)).toEqual({ name: 'Miel', category: null, unit: 'frasco', price: '5000', min_stock: 1.5, entrepreneur_id: 3 });
    expect(productBody(input, true)).toEqual({ name: 'Miel', category: null, unit: 'frasco', price: '5000', min_stock: 1.5, is_active: false });
  });

  it('emprendedor: vacíos a null y is_active explícito', () => {
    const b = entrepreneurBody({
      business_name: 'La Huerta',
      description: ' ',
      payment_alias: 'alias',
      is_active: true,
      group_ids: [1],
      brand_tagline: '',
      brand_colors: '#1e8081',
      brand_font_primary: '',
      brand_font_secondary: '',
      brand_values: '',
      brand_usage: '',
    });
    expect(b).toMatchObject({ description: null, payment_alias: 'alias', is_active: true, group_ids: [1], brand_colors: '#1e8081', brand_tagline: null });
  });

  it('pedido de ciclo: contacto existente o nuevo, sin cantidades en cero', () => {
    expect(cycleOrderBody({ contact_id: 30, new_name: 'x', new_phone: '', qty: { 7: 2, 8: 0 }, note: '' })).toEqual({ contact_id: 30, qty: { 7: 2 }, note: null });
    expect(cycleOrderBody({ contact_id: null, new_name: ' Ana ', new_phone: '', qty: { 7: 1 }, note: 'sin TACC' })).toEqual({
      new_name: 'Ana',
      new_phone: null,
      qty: { 7: 1 },
      note: 'sin TACC',
    });
  });

  it('valida el ciclo como el backend', () => {
    expect(cycleFormErrors({ name: 'Bolsón', opens_at: '2026-12-01 09:00', closes_at: '2026-12-18 20:00', delivery_on: '2026-12-20', notes: '' })).toEqual({});
    const e = cycleFormErrors({ name: '', opens_at: '2026-12-10 09:00', closes_at: '2026-12-01 09:00', delivery_on: '2026-11-30', notes: '' });
    expect(e.name).toBeDefined();
    expect(e.closes_at).toMatch(/después de la apertura/);
  });

  it('colores de marca inválidos', () => {
    expect(invalidColors('#1e8081, c94a2d')).toEqual([]);
    expect(invalidColors('#12, rojo')).toEqual(['#12', 'rojo']);
  });
});

describe('mercado: liquidación por la API (idempotente)', () => {
  it('manda Idempotency-Key y lee la consignación liquidada', async () => {
    const api = installFakeApi({ 'POST /market/consignments/5/settle': () => ({ status: 201, body: body('market_consignment_settle_201') }) });
    try {
      const r = await marketApi.settle(5, { paid_on: '2026-12-15', method: 'Efectivo', note: '' }, '01JFAKEIDEMPOTENCYKEY00000');
      expect(api.calls[0]!.headers['Idempotency-Key']).toBe('01JFAKEIDEMPOTENCYKEY00000');
      expect(api.calls[0]!.body).toEqual({ paid_on: '2026-12-15', method: 'Efectivo', note: null });
      expect(r.data.settlement.paid_cents).toBe(450000);
      expect(r.data.consignment.balance.owed_cents).toBe(0);
    } finally {
      api.restore();
    }
  });

  it('422 sin saldo llega como error de validación con el mensaje del backend', async () => {
    const api = installFakeApi({
      'POST /market/consignments/5/settle': () => ({
        status: 422,
        body: { success: false, message: 'No hay ventas pendientes de liquidar.', code: 'VALIDATION_ERROR', errors: { settlement: ['No hay ventas pendientes de liquidar.'] } },
      }),
    });
    try {
      await expect(marketApi.settle(5, { paid_on: '2026-12-15', method: '', note: '' }, 'k')).rejects.toMatchObject({ kind: 'validation', message: 'No hay ventas pendientes de liquidar.' });
    } finally {
      api.restore();
    }
  });

  it('productos paginados: query con filtros y meta', async () => {
    const api = installFakeApi({ 'GET /market/products': () => ({ body: body('market_products_200') }) });
    try {
      const r = await marketApi.products({ q: 'miel', low: true, entrepreneurId: 3, page: 1 });
      expect(api.calls[0]!.query).toEqual({ q: 'miel', low: '1', entrepreneur_id: '3', page: '1' });
      expect(r.meta).toMatchObject({ current_page: 1, last_page: 1 });
      expect(r.data).toHaveLength(2);
    } finally {
      api.restore();
    }
  });
});
