import AsyncStorage from '@react-native-async-storage/async-storage';
import { createAsyncStoragePersister } from '@tanstack/query-async-storage-persister';
import type { Query } from '@tanstack/react-query';

/**
 * Cache persistida de lecturas (ARCHITECTURE §7): permite ver mesas, pedidos, cocina, catálogo y agenda
 * sin red, con el banner "Sin conexión". No se persisten datos de administración (usuarios, permisos).
 * Al cerrar sesión `queryClient.clear()` vacía también lo persistido.
 */
export const PERSISTED_PREFIXES = new Set([
  'tables',
  'orders',
  'kitchen',
  'catalog',
  'products',
  'stock',
  'cash',
  'dashboard',
  'agenda',
  'workshops',
  'radio',
  'contacts',
  'notifications',
]);

export const PERSIST_MAX_AGE = 24 * 60 * 60 * 1000;

export function shouldPersistQuery(query: Pick<Query, 'queryKey' | 'state'>): boolean {
  const head = query.queryKey[0];
  return query.state.status === 'success' && typeof head === 'string' && PERSISTED_PREFIXES.has(head);
}

export const queryPersister = createAsyncStoragePersister({ storage: AsyncStorage, key: 'altoque.query-cache.v1', throttleTime: 1000 });
