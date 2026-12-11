import { catalogApi } from '@/features/catalog/api';
import { dashboardApi } from '@/features/dashboard/api';
import { kitchenApi } from '@/features/kitchen/api';
import { notificationsApi } from '@/features/notifications/api';
import { routeForNotification } from '@/features/notifications/routes';
import { ordersApi } from '@/features/orders/api';
import { presetRange, reportsApi } from '@/features/reports/api';
import { tablesApi } from '@/features/tables/api';

import { done, expectError, loginAs, ok, ulid } from './harness';

(async () => {
  await loginAs('mozo', 'mozo123');
  const d0 = await dashboardApi.show();
  ok('dashboard operativo del mozo (sin gestión)', d0.management === null && d0.operational.total_tables > 0, JSON.stringify(d0.operational));
  await expectError('el mozo no ve reportes', () => reportsApi.sales(presetRange('7d')), 'FORBIDDEN');
  const before = await notificationsApi.list();
  const products = await catalogApi.sellable();
  const table = (await tablesApi.list()).find((t) => t.status === 'LIBRE')!;
  const created = await ordersApi.create({ tableId: table.id, lines: [{ productId: products[0]!.id, variantId: null, quantity: 1 }], sendToKitchen: true }, ulid());
  const orderId = created.data.id;

  await loginAs('cocina', 'cocina123');
  const board = await kitchenApi.board();
  const order = board.orders.find((o) => o.id === orderId)!;
  for (const it of order.items) await kitchenApi.setItemStatus(it.id, 'LISTO');

  await loginAs('mozo', 'mozo123');
  const after = await notificationsApi.list();
  const fresh = after.find((n) => !before.some((b) => b.id === n.id) && Number(n.data.order_id) === orderId);
  ok('al mozo le llega "pedido listo"', !!fresh && !fresh.read, JSON.stringify(after.map((n) => n.message)));
  ok('deep link al pedido', routeForNotification(fresh!.data) === `/orders/${orderId}`);
  await notificationsApi.read(fresh!.id);
  ok('marcar leída', (await notificationsApi.list()).find((n) => n.id === fresh!.id)?.read === true);
  await notificationsApi.readAll();
  ok('marcar todas leídas', (await notificationsApi.list()).every((n) => n.read));

  await loginAs('admin', 'admin123');
  const d1 = await dashboardApi.show();
  ok('dashboard de gestión del admin', d1.management !== null && d1.insights !== null && d1.operational.pedidos_pendientes >= 1, JSON.stringify(d1.operational));
  const r = presetRange('30d');
  const sales = await reportsApi.sales(r);
  ok('reporte de ventas', sales.date_from === r.from && sales.date_to === r.to, JSON.stringify({ from: sales.date_from, to: sales.date_to }));
  ok('reporte de productos', Array.isArray((await reportsApi.products(r)).top_products));
  ok('reporte de personal', Array.isArray((await reportsApi.staff(r)).sales_by_staff));
  done();
})().catch((e) => {
  console.error(e);
  process.exit(1);
});
