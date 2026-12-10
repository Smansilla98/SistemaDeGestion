import { z } from 'zod';

import { zMoney, zNum } from '@/core/schemas/common';
import { http } from '@/services/api/http';

/** Reportes (`AdminExtrasOpsController`): ventas, productos y personal por rango de fechas. */

const range = { date_from: z.string(), date_to: z.string() };

export const salesReportSchema = z.looseObject({
  ...range,
  total_sales: zMoney,
  total_orders: zNum.catch(0),
  sales_by_day: z.array(z.looseObject({ day: z.string(), total: zMoney, count: zNum.catch(0) })).catch([]),
  sales_by_method: z.array(z.looseObject({ payment_method: z.string(), total: zMoney })).catch([]),
});
export const productsReportSchema = z.looseObject({
  ...range,
  top_products: z.array(z.looseObject({ id: z.number(), name: z.string(), total_quantity: zNum, total_revenue: zMoney })).catch([]),
});
export const staffReportSchema = z.looseObject({
  ...range,
  sales_by_staff: z.array(z.looseObject({ id: z.number(), name: z.string(), total_orders: zNum.catch(0), total_sales: zMoney })).catch([]),
});

export type DateRange = { from: string; to: string };
const q = (r: DateRange) => ({ query: { date_from: r.from, date_to: r.to } });

export const reportsApi = {
  sales: (r: DateRange) => http.get('/reports/sales', salesReportSchema, q(r)),
  products: (r: DateRange) => http.get('/reports/products', productsReportSchema, q(r)),
  staff: (r: DateRange) => http.get('/reports/staff', staffReportSchema, q(r)),
};

export type RangePreset = 'today' | '7d' | '30d' | 'month';
export const RANGE_LABEL: Record<RangePreset, string> = { today: 'Hoy', '7d': '7 días', '30d': '30 días', month: 'Este mes' };

const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

/** Rango (fecha local) para un preset. */
export function presetRange(preset: RangePreset, now: Date = new Date()): DateRange {
  const to = iso(now);
  const back = (days: number) => iso(new Date(now.getFullYear(), now.getMonth(), now.getDate() - days));
  switch (preset) {
    case 'today':
      return { from: to, to };
    case '7d':
      return { from: back(6), to };
    case '30d':
      return { from: back(29), to };
    case 'month':
      return { from: iso(new Date(now.getFullYear(), now.getMonth(), 1)), to };
  }
}

export const avgTicket = (total: number, orders: number) => (orders > 0 ? Math.round(total / orders) : 0);
