import { catalogApi } from '@/features/catalog/api';
import { kitchenApi } from '@/features/kitchen/api';
import { ordersApi } from '@/features/orders/api';
import { tablesApi } from '@/features/tables/api';
import { ApiError } from '@/services/api/errors';
import { createOfflineQueue, type QueueState } from '@/services/offline/queue';

import { done, loginAs, ok, ulid } from './harness';

/**
 * Criterio de la Etapa 9: "modo avión durante la toma de pedido → al volver la red el pedido se crea una
 * sola vez; fallidos visibles y descartables". Se simula la falta de red en el ejecutor y la respuesta
 * perdida (el servidor procesó pero el teléfono no se enteró).
 */
(async () => {
  const me = await loginAs('mozo', 'mozo123');
  let offline = true;
  let saved: QueueState | null = null;
  const realCreate = (args: unknown, key: string) => ordersApi.create(args as Parameters<typeof ordersApi.create>[0], key);
  const queue = createOfflineQueue({
    storage: { load: async () => saved, save: async (s) => void (saved = s) },
    executors: {
      'orders.create': async (args, key) => {
        if (offline) throw new ApiError({ kind: 'network', message: 'Sin conexión' });
        return realCreate(args, key);
      },
      'kitchen.itemStatus': (args) => kitchenApi.setItemStatus((args as { itemId: number }).itemId, (args as { status: 'LISTO' }).status),
    },
    owner: () => `${me.id}@${me.restaurant_id}`,
    now: () => 0,
  });

  const products = await catalogApi.sellable();
  const table = (await tablesApi.list()).find((t) => t.status === 'LIBRE')!;
  const payload = { tableId: table.id, lines: [{ productId: products[0]!.id, variantId: null, quantity: 2 }], sendToKitchen: true };
  const key = ulid();
  const before = (await ordersApi.list({})).data.length;

  await queue.enqueue('orders.create', `Mesa ${table.number}`, payload, key);
  await queue.flush(true);
  ok('sin red: queda pendiente con el error', queue.getState().pending.length === 1 && queue.getState().pending[0]!.lastError === 'Sin conexión');

  // Respuesta perdida: el servidor lo crea pero el teléfono cree que falló → se vuelve a enviar con la misma clave.
  await realCreate(payload, key);
  offline = false;
  const r = await queue.flush(true);
  ok('al volver la red se envía', r.sent === 1 && queue.getState().pending.length === 0, JSON.stringify(r));
  const after = await ordersApi.list({});
  const forTable = after.data.filter((o) => o.tableId === table.id);
  ok('el pedido existe una sola vez', after.data.length === before + 1 && forTable.length === 1, `antes ${before}, después ${after.data.length}, mesa ${forTable.length}`);

  // Un error de negocio va a fallidos (visible y descartable).
  await queue.enqueue('kitchen.itemStatus', 'Ítem inexistente', { itemId: 999999, status: 'LISTO' }, 'kitchen:999999:LISTO');
  const r2 = await queue.flush(true);
  ok('error de negocio → fallidos', r2.failed === 1 && queue.getState().failed.length === 1, queue.getState().failed[0]?.lastError ?? '');
  await queue.discard(queue.getState().failed[0]!.id);
  ok('descartar fallido', queue.getState().failed.length === 0 && (saved as QueueState | null)?.failed.length === 0);
  done();
})().catch((e) => {
  console.error(e);
  process.exit(1);
});
