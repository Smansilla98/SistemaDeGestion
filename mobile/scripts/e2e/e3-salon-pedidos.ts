import { catalogApi, sellableOptions } from '@/features/catalog/api';
import { ordersApi } from '@/features/orders/api';
import { tablesApi } from '@/features/tables/api';

import { done, expectError, loginAs, ok, ulid } from './harness';

(async () => {
  await loginAs('mozo', 'mozo123');
  const tables = await tablesApi.list({ sort: 'status' });
  ok('mesas', tables.length > 0, `${tables.length} mesas`);
  const layout = await tablesApi.layout(null);
  ok('plano', layout.tables.length > 0 && layout.sectors.length > 0, `canvas ${layout.canvas.width}x${layout.canvas.height}`);
  const products = await catalogApi.sellable();
  const options = sellableOptions(products);
  ok('catálogo vendible', options.length > 0, `${options.length} opciones`);
  const free = tables.find((t) => t.status === 'LIBRE')!;
  const lines = [
    { productId: options[0]!.product.id, variantId: options[0]!.variantId, quantity: 2, observations: 'sin sal' },
    { productId: options[1]!.product.id, variantId: options[1]!.variantId, quantity: 1 },
  ];
  const key = ulid();
  const created = await ordersApi.create({ tableId: free.id, lines }, key);
  const again = await ordersApi.create({ tableId: free.id, lines }, key);
  ok('crear pedido ocupando la mesa', created.data.items.length === 2 && created.data.tableId === free.id, created.data.number);
  ok('reintento con la misma clave no duplica', again.data.id === created.data.id, `replayed=${again.replayed}`);
  const id = created.data.id;
  const k2 = ulid();
  const add = await ordersApi.addItem(id, { productId: options[2]!.product.id, variantId: null, quantity: 1 }, k2);
  const add2 = await ordersApi.addItem(id, { productId: options[2]!.product.id, variantId: null, quantity: 1 }, k2);
  ok('agregar ítem idempotente', add2.data.items.length === add.data.items.length, `ítems=${add.data.items.length} replayed=${add2.replayed}`);
  const shown = await ordersApi.show(id);
  ok('detalle', shown.items.length === 3 && shown.total === shown.items.reduce((s, i) => s + i.lineTotal, 0), `total ${shown.total}`);
  const replaced = await ordersApi.replaceItem(id, shown.items[2]!.id, { productId: options[3]!.product.id, variantId: null, quantity: 2 });
  ok('reemplazar ítem', replaced.data.items.some((i) => i.productId === options[3]!.product.id));
  const sent = await ordersApi.sendToKitchen(id);
  ok('enviar a cocina', sent.data.status === 'ENVIADO' && !!sent.data.sentAt);
  const tableNow = (await tablesApi.list()).find((t) => t.id === free.id)!;
  ok('mesa ocupada con mozo', tableNow.status === 'OCUPADA' && !!tableNow.waiter, `${tableNow.status} ${tableNow.waiter}`);
  const cuenta = await tablesApi.cuenta(free.id);
  ok('cuenta', cuenta.total === replaced.data.total, `total ${cuenta.total}`);
  const removed = await ordersApi.removeItems(id, [shown.items[0]!.id]);
  ok('quitar ítem enviado', removed.data.items.length === 2);
  const notes = await ordersApi.update(id, { observations: 'cumpleaños', lock_version: removed.data.lockVersion });
  ok('notas con lock_version', notes.status === 200);
  await expectError('lock_version viejo → 409', () => ordersApi.update(id, { observations: 'x', lock_version: 999 }), 'STALE_ORDER');
  await expectError('transición inválida', () => ordersApi.transition(id, 'CERRADO'), 'TRANSITION_ERROR');
  const ready = await ordersApi.transition(id, 'LISTO');
  ok('marcar listo', ready.data.status === 'LISTO');
  const target = tables.find((t) => t.status === 'LIBRE' && t.id !== free.id)!;
  await tablesApi.transfer(free.id, target.id);
  const moved = (await tablesApi.list()).find((t) => t.id === target.id)!;
  ok('transferir mesa', moved.status === 'OCUPADA', `→ ${moved.number}`);
  const counter = await ordersApi.create({ customerName: 'Mostrador', lines: [lines[1]!] }, ulid());
  ok('pedido sin mesa', counter.data.tableId === null && counter.data.customerName === 'Mostrador');
  const cancelled = await ordersApi.cancel(counter.data.id, 'error de carga');
  ok('anular', cancelled.status === 200);
  const list = await ordersApi.list({ status: 'LISTO' });
  ok('lista filtrada', list.data.every((o) => o.status === 'LISTO') && list.data.length >= 1, `meta total=${list.meta?.total}`);
  const third = tables.find((t) => t.status === 'LIBRE' && t.id !== free.id && t.id !== target.id)!;
  await tablesApi.occupy(third.id);
  await expectError('transferir a mesa ocupada', () => tablesApi.transfer(target.id, third.id), 'INVALID_TARGET');
  await tablesApi.free(third.id);
  ok('ocupar y liberar', (await tablesApi.list()).find((t) => t.id === third.id)!.status === 'LIBRE');
  await loginAs('admin', 'admin123');
  const disc = await catalogApi.discounts();
  await ordersApi.discount(id, disc[0]!.id);
  const withDisc = await ordersApi.show(id);
  ok('descuento', withDisc.discount > 0, `−${withDisc.discount}`);
  const created2 = await tablesApi.create({ sector_id: layout.sectors[0]!.id, number: 'E2E 99', capacity: 2 });
  ok('crear mesa', created2.status === 201 || created2.status === 200);
  const all = await tablesApi.layout(layout.sectors[0]!.id);
  const mine = all.tables.find((t) => t.number === 'E2E 99')!;
  await tablesApi.saveLayout(layout.sectors[0]!.id, [{ id: mine.id, position_x: 300, position_y: 200 }]);
  const after = (await tablesApi.layout(layout.sectors[0]!.id)).tables.find((t) => t.id === mine.id)!;
  ok('guardar plano', after.x === 300 && after.y === 200);
  await tablesApi.update(mine.id, { capacity: 6 });
  await tablesApi.remove(mine.id);
  ok('editar y borrar mesa', !(await tablesApi.list()).some((t) => t.id === mine.id));
  // Patuka no tiene impresión por API (sin 'print' en backendFeatures): la app oculta esos botones.
  await expectError('sin impresión de cuenta por API', () => tablesApi.printCuenta(target.id), 'NOT_FOUND');
  await expectError('sin impresión de comanda por API', () => ordersApi.printKitchen(id), 'NOT_FOUND');
  done();
})().catch((e) => {
  console.log('FAIL excepción', e);
  process.exitCode = 1;
});
