/**
 * Claves de TanStack Query. Todas empiezan por el dominio para invalidar en bloque
 * (`invalidateQueries({ queryKey: ['orders'] })`). La caché entera se limpia al cambiar de sucursal.
 */
export const qk = {
  tables: ['tables'] as const,
  tablesList: (sectorId: number | null, sort: string) => ['tables', 'list', sectorId, sort] as const,
  tablesLayout: (sectorId: number | null) => ['tables', 'layout', sectorId] as const,
  table: (id: number) => ['tables', 'detail', id] as const,
  tableCuenta: (id: number) => ['tables', 'cuenta', id] as const,

  orders: ['orders'] as const,
  ordersList: (status: string | null) => ['orders', 'list', status] as const,
  ordersOpen: ['orders', 'open'] as const,
  ordersClosedOn: (date: string) => ['orders', 'closed', date] as const,
  order: (id: number) => ['orders', 'detail', id] as const,

  catalog: ['catalog'] as const,
  sellable: ['catalog', 'sellable'] as const,
  categories: ['catalog', 'categories'] as const,
  discounts: ['catalog', 'discounts'] as const,
  stockLevels: ['catalog', 'stock-levels'] as const,

  kitchen: ['kitchen'] as const,

  cash: ['cash'] as const,
  cashSession: ['cash', 'session'] as const,
  cashSummary: (sessionId: number | null) => ['cash', 'summary', sessionId] as const,
  cashRegisters: ['cash', 'registers'] as const,
  cashSessions: ['cash', 'sessions'] as const,
  cashSessionDetail: (id: number) => ['cash', 'sessions', id] as const,
  paymentMethods: ['cash', 'payment-methods'] as const,
  quickOrders: ['cash', 'quick-orders'] as const,

  notifications: ['notifications'] as const,
};
