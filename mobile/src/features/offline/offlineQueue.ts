import AsyncStorage from '@react-native-async-storage/async-storage';
import { onlineManager, type QueryClient } from '@tanstack/react-query';
import { useSyncExternalStore } from 'react';
import { AppState } from 'react-native';

import { useSessionStore } from '@/features/auth/store/sessionStore';
import { kitchenApi, type KitchenItemStatus } from '@/features/kitchen/api';
import { type CartLine, ordersApi } from '@/features/orders/api';
import { qk } from '@/services/query/keys';
import { createOfflineQueue, type QueueState } from '@/services/offline/queue';

const STORAGE_KEY = 'altoque.offline-queue.v1';

export type CreateOrderArgs = Parameters<typeof ordersApi.create>[0];
export type AddItemArgs = { orderId: number; line: CartLine };
export type ItemStatusArgs = { itemId: number; status: KitchenItemStatus };

export const offlineQueue = createOfflineQueue({
  storage: {
    load: async () => {
      const raw = await AsyncStorage.getItem(STORAGE_KEY);
      return raw ? (JSON.parse(raw) as QueueState) : null;
    },
    save: (s) => AsyncStorage.setItem(STORAGE_KEY, JSON.stringify(s)),
  },
  executors: {
    'orders.create': (args, key) => ordersApi.create(args as CreateOrderArgs, key),
    'orders.addItem': (args, key) => {
      const a = args as AddItemArgs;
      return ordersApi.addItem(a.orderId, a.line, key);
    },
    'kitchen.itemStatus': (args) => {
      const a = args as ItemStatusArgs;
      return kitchenApi.setItemStatus(a.itemId, a.status);
    },
  },
  owner: () => {
    const u = useSessionStore.getState().user;
    return u ? `${u.id}@${u.restaurant_id ?? 0}` : null;
  },
});

export function useOfflineQueueState(): QueueState {
  return useSyncExternalStore(offlineQueue.subscribe, offlineQueue.getState, offlineQueue.getState);
}

/**
 * Envía la cola al recuperar la red, al volver la app al frente y cada 30 s mientras haya pendientes.
 * Tras enviar, refresca pedidos, mesas y cocina. Devuelve la función para desuscribir.
 */
export function startOfflineSync(queryClient: QueryClient): () => void {
  const flush = async () => {
    if (!onlineManager.isOnline() || offlineQueue.getState().pending.length === 0) return;
    const r = await offlineQueue.flush();
    if (r.sent || r.failed) await Promise.all([qk.orders, qk.tables, qk.kitchen].map((queryKey) => queryClient.invalidateQueries({ queryKey })));
  };
  void offlineQueue.load().then(flush);
  const unOnline = onlineManager.subscribe((online) => online && void flush());
  const app = AppState.addEventListener('change', (s) => s === 'active' && void flush());
  const timer = setInterval(() => void flush(), 30_000);
  return () => {
    unOnline();
    app.remove();
    clearInterval(timer);
  };
}
