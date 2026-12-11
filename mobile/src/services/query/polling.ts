import { useIsFocused } from 'expo-router';

/**
 * Presupuesto de polling (ARCHITECTURE §5): solo con la pantalla visible y la app en primer plano
 * (TanStack Query no refresca en background porque `focusManager` sigue a AppState).
 * Los GET de polling van con `conditional: true` → ETag/304 sin bajar el cuerpo si no cambió.
 */
export const POLL = {
  kitchen: 5_000,
  tables: 10_000,
  orders: 15_000,
  cash: 20_000,
  notifications: 30_000,
} as const;

export function usePollInterval(ms: number, enabled = true): number | false {
  const focused = useIsFocused();
  return focused && enabled ? ms : false;
}
