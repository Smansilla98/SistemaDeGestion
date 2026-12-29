import { z } from 'zod';

import { zBool, zMoney, zNum, zStr } from '@/core/schemas/common';
import { http } from '@/services/api/http';

/** Resumen por rol (`DashboardOpsController`): operativo para todos, gestión e indicadores para ADMIN/GERENTE. */

const named = z.looseObject({ name: z.string() });
export const dashboardSchema = z.looseObject({
  role: zStr,
  operational: z.looseObject({
    mesas_libres: zNum.catch(0),
    mesas_ocupadas: zNum.catch(0),
    total_tables: zNum.catch(0),
    pedidos_pendientes: zNum.catch(0),
    ventas_sesion: zMoney.catch(0),
    tiene_sesion_abierta: zBool.catch(false),
    low_stock_products: zNum.catch(0),
  }),
  management: z
    .looseObject({
      low_stock_products: zNum.catch(0),
      stock_ok_products: zNum.catch(0),
      open_cash_sessions: zNum.catch(0),
      open_cash_session_labels: z.array(z.string()).catch([]),
      recent_stock_movements: z.array(z.looseObject({ id: z.number(), type: z.string(), quantity: zNum, product: zStr, user: zStr, created_at: zStr })).catch([]),
      ventas_hoy: zMoney.catch(0),
      pedidos_cobrados_hoy: zNum.catch(0),
      ticket_promedio_hoy: zMoney.catch(0),
    })
    .nullable()
    .catch(null),
  insights: z
    .looseObject({
      top_products: z.array(named.extend({ total_quantity: zNum })).catch([]),
      low_stock_list: z.array(z.looseObject({ name: zStr, current_stock: zNum.optional(), stock_minimum: zNum.optional() })).catch([]),
      out_of_stock_list: z.array(z.looseObject({ name: zStr })).catch([]),
      sales_by_waiter: z.array(named.extend({ total_sales: zMoney, payment_count: zNum.catch(0) })).catch([]),
      income_by_method: z.array(z.looseObject({ payment_method: z.string(), total: zMoney })).catch([]),
      today_orders: zNum.catch(0),
    })
    .nullable()
    .catch(null),
});
export type Dashboard = z.infer<typeof dashboardSchema>;

/** Productos bajo mínimo o sin stock según el resumen. */
export function lowStockCount(d: Dashboard | undefined): number {
  if (!d) return 0;
  return (d.management?.low_stock_products ?? d.operational.low_stock_products) + (d.insights?.out_of_stock_list.length ?? 0);
}

export const dashboardApi = {
  show: () => http.get('/dashboard', dashboardSchema),
};
