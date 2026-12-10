import { catalogApi } from '@/features/catalog/api';
import { z } from 'zod';

import { applyItemStatus, kitchenApi, kitchenBoardSchema } from '@/features/kitchen/api';
import { ordersApi } from '@/features/orders/api';
import { tablesApi } from '@/features/tables/api';
import { client, done, expectError, loginAs, ok, ulid } from './harness';

(async () => {
  await loginAs('mozo', 'mozo123');
  const products = await catalogApi.sellable();
  const table = (await tablesApi.list()).find((t) => t.status === 'LIBRE')!;
  const order = await ordersApi.create({ tableId: table.id, lines: [{ productId: products[0]!.id, variantId: null, quantity: 1 }, { productId: products[1]!.id, variantId: null, quantity: 2 }], sendToKitchen: true }, ulid());
  ok('pedido enviado desde el salón', order.data.status === 'ENVIADO');
  await expectError('el mozo no ve cocina', () => kitchenApi.board(), 'FORBIDDEN');

  await loginAs('cocina', 'cocina123');
  const b1 = await kitchenApi.board();
  const ticket = b1.orders.find((o) => o.id === order.data.id)!;
  ok('comanda en el tablero', !!ticket && ticket.status === 'ENVIADO', `${ticket?.place} · ${ticket?.items.length} ítems`);
  const r1 = await client.request('/kitchen/board', { schema: kitchenBoardSchema, conditional: true });
  const r2 = await client.request('/kitchen/board', { schema: kitchenBoardSchema, conditional: true });
  ok('polling con ETag: 304 sin cambios', r2.notModified && r2.data === r1.data);
  await kitchenApi.setItemStatus(ticket.items[0]!.id, 'EN_PREPARACION');
  const b2 = await kitchenApi.board();
  const expected = applyItemStatus(b1, ticket.items[0]!.id, 'EN_PREPARACION').orders.find((o) => o.id === ticket.id)!.status;
  ok('tomar comanda → EN_PREPARACION (igual que el optimista)', b2.orders.find((o) => o.id === ticket.id)!.status === expected, expected);
  for (const i of ticket.items) await kitchenApi.setItemStatus(i.id, 'LISTO');
  const b3 = await kitchenApi.board();
  ok('todo listo → LISTO', b3.orders.find((o) => o.id === ticket.id)!.status === 'LISTO');
  await expectError('cocina no puede marcar entregado el pedido', () => ordersApi.transition(ticket.id, 'ENTREGADO'), 'FORBIDDEN');

  await loginAs('mozo', 'mozo123');
  const notif = await client.request('/notifications', { schema: z.array(z.looseObject({ data: z.looseObject({ type: z.string() }) })) });
  ok('el mozo recibe aviso de pedido listo', notif.data.some((n) => n.data.type === 'order_dispatched'));
  const delivered = await ordersApi.transition(ticket.id, 'ENTREGADO');
  ok('mozo marca entregado', delivered.data.status === 'ENTREGADO');
  done();
})().catch((e) => {
  console.log('FAIL excepción', e);
  process.exitCode = 1;
});
