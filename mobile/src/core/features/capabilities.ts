import type { BackendFeature, Brand, ClientModuleId } from '@/core/brand/brands';

/**
 * Capacidades = licencia ∧ permiso ∧ contrato del backend (ADR-10, ARCHITECTURE §10.4).
 *
 * - Licencia: `auth/me.modules` (ModuleLicenseService::mapFor). SUPERADMIN siempre pasa
 *   (`EnsureLicensedModule`), igual que en la web.
 * - Permiso: `auth/me.permissions`. En Conurbania sale de `Capabilities::keysFor`
 *   (`app/Core/Access/Capabilities.php`), alineado con las Policies: es confiable para mostrar/ocultar.
 * - Contrato: lo que la rama desplegada soporta (`brand.backendFeatures`, hasta que exista B2).
 */

export type CapabilityUser = {
  role: string;
  permissions: readonly string[];
  modules: Readonly<Record<string, boolean>>;
};

export function isSuperAdmin(user: CapabilityUser): boolean {
  return user.role === 'SUPERADMIN';
}

export function hasPermission(user: CapabilityUser, permission: string): boolean {
  return user.permissions.includes(permission);
}

export function hasAnyPermission(user: CapabilityUser, permissions: readonly string[]): boolean {
  return permissions.length === 0 || permissions.some((p) => hasPermission(user, p));
}

/** Módulo licenciado para el local actual. Un módulo desconocido por el backend se considera apagado. */
export function hasModule(user: CapabilityUser, module: string): boolean {
  if (isSuperAdmin(user)) return true;
  return user.modules[module] === true;
}

export type FeatureId =
  | 'tables'
  | 'orders'
  | 'kitchen'
  | 'cash'
  | 'quickSale'
  | 'stock'
  | 'products'
  | 'catalog'
  | 'admin'
  | 'dashboard'
  | 'reports'
  | 'users'
  | 'workshops'
  | 'agenda'
  | 'events'
  | 'radio'
  | 'conurtv'
  | 'contacts'
  | 'market';

export type FeatureDefinition = {
  id: FeatureId;
  title: string;
  description: string;
  /** Ícono de @expo/vector-icons (Ionicons). */
  icon: string;
  /** Etapa del IMPLEMENTATION_PLAN donde se implementa. */
  stage: string;
  /** Clave de licencia (`config/sellable_modules.php`). */
  module?: string;
  /** Alcanza con uno de estos permisos. */
  anyPermission: string[];
  /** Además, hacen falta todos estos permisos. */
  allPermissions?: string[];
  /** Contratos de backend requeridos. */
  backend?: BackendFeature[];
  /** Módulo de cliente que tiene que estar registrado en la variante. */
  clientModule?: ClientModuleId;
  /** Ruta de la pantalla ya implementada (sin ruta: aviso "llega en la etapa X"). */
  route?: string;
};

export const FEATURES: Record<FeatureId, FeatureDefinition> = {
  tables: { id: 'tables', title: 'Mesas', description: 'Salón, ocupar, liberar y transferir mesas.', icon: 'grid-outline', stage: 'Etapa 3', module: 'tables', anyPermission: ['tables.read'], route: '/tables' },
  orders: { id: 'orders', title: 'Pedidos', description: 'Tomar pedidos, agregar ítems y enviar a cocina.', icon: 'receipt-outline', stage: 'Etapa 3', module: 'orders', anyPermission: ['orders.read'], route: '/orders' },
  kitchen: { id: 'kitchen', title: 'Cocina', description: 'Tablero de comandas por estado.', icon: 'flame-outline', stage: 'Etapa 4', module: 'kitchen', anyPermission: ['kitchen.read'], route: '/kitchen' },
  cash: { id: 'cash', title: 'Caja', description: 'Apertura, cobros, movimientos y cierre.', icon: 'wallet-outline', stage: 'Etapa 5', module: 'cash', anyPermission: ['cash.read'], route: '/cash' },
  quickSale: { id: 'quickSale', title: 'Venta rápida', description: 'Venta sin mesa con cobro inmediato.', icon: 'flash-outline', stage: 'Etapa 5', module: 'orders', anyPermission: ['cash.write'], allPermissions: ['orders.write', 'cash.write'], backend: ['orders.quick'], route: '/quick-sale' },
  stock: { id: 'stock', title: 'Stock', description: 'Existencias, movimientos e insumos.', icon: 'cube-outline', stage: 'Etapa 6', module: 'stock', anyPermission: ['stock.read', 'stock_mozo.create'], route: '/stock' },
  products: { id: 'products', title: 'Productos', description: 'Catálogo, precios y variantes.', icon: 'pricetags-outline', stage: 'Etapa 6', module: 'catalog', anyPermission: ['products.write'], route: '/products' },
  catalog: { id: 'catalog', title: 'Catálogo', description: 'Categorías, sectores y descuentos.', icon: 'albums-outline', stage: 'Etapa 6', module: 'catalog', anyPermission: ['catalog.write'], route: '/catalog' },
  admin: {
    id: 'admin',
    title: 'Administración',
    description: 'Clientes, eventos, gastos, cajas y medios de cobro.',
    icon: 'settings-outline',
    stage: 'Etapa 8',
    anyPermission: ['clients.read', 'events.read', 'expenses.read', 'payment-methods.write', 'users.write'],
    route: '/admin',
  },
  dashboard: { id: 'dashboard', title: 'Resumen', description: 'Indicadores del día.', icon: 'speedometer-outline', stage: 'Etapa 7', anyPermission: ['dashboard.read'], route: '/dashboard' },
  reports: { id: 'reports', title: 'Reportes', description: 'Ventas, productos y personal.', icon: 'bar-chart-outline', stage: 'Etapa 7', module: 'reports', anyPermission: ['reports.read'], route: '/reports' },
  users: { id: 'users', title: 'Usuarios', description: 'Equipo y accesos.', icon: 'people-outline', stage: 'Etapa 8', anyPermission: ['users.read'], route: '/users' },
  workshops: { id: 'workshops', title: 'Talleres', description: 'Clases, asistencia e inscripciones.', icon: 'school-outline', stage: 'Etapa 9', module: 'workshops', anyPermission: ['workshops.read'], route: '/workshops' },
  agenda: { id: 'agenda', title: 'Agenda', description: 'Clases, eventos y actividades.', icon: 'calendar-outline', stage: 'Etapa 9', module: 'workshops', anyPermission: ['agenda.read'], route: '/agenda' },
  events: {
    id: 'events',
    title: 'Eventos',
    description: 'Eventos con fecha y actividades del espacio.',
    icon: 'musical-notes-outline',
    stage: 'Etapa 8',
    module: 'events',
    anyPermission: ['events.read'],
    route: '/admin/events',
  },
  radio: { id: 'radio', title: 'Radio', description: 'Tu agenda de emisiones y avisos de Conur TV.', icon: 'radio-outline', stage: 'Etapa C1', anyPermission: ['radio.panel'], clientModule: 'radio', route: '/radio' },
  conurtv: {
    id: 'conurtv',
    title: 'Conur TV',
    description: 'Grilla, programas, operadores, horas y pagos.',
    icon: 'tv-outline',
    stage: 'Etapa C3',
    module: 'radio',
    anyPermission: ['radio.view', 'radio.horas', 'radio.pagos'],
    clientModule: 'radio',
    route: '/conurtv',
  },
  market: {
    id: 'market',
    title: 'Mercado',
    description: 'Consignaciones, productos, stock y ciclos de pedido.',
    icon: 'basket-outline',
    stage: 'Etapa C3',
    module: 'market',
    anyPermission: ['market.read'],
    clientModule: 'market',
    route: '/market',
  },
  contacts: { id: 'contacts', title: 'Contactos', description: 'Contactos y formularios vinculados.', icon: 'person-circle-outline', stage: 'Etapa C2', module: 'contacts', anyPermission: ['contacts.read'], clientModule: 'contacts', route: '/contacts' },
};

export type FeatureContext = {
  user: CapabilityUser;
  brand: Pick<Brand, 'backendFeatures' | 'modules'>;
  /** Módulos de cliente realmente registrados en este build. */
  registeredModules: readonly ClientModuleId[];
};

export function isFeatureEnabled(feature: FeatureDefinition, ctx: FeatureContext): boolean {
  if (feature.module && !hasModule(ctx.user, feature.module)) return false;
  if (!hasAnyPermission(ctx.user, feature.anyPermission)) return false;
  if (feature.allPermissions && !feature.allPermissions.every((p) => hasAnyPermission(ctx.user, [p]))) return false;
  if (feature.backend && !feature.backend.every((b) => ctx.brand.backendFeatures.includes(b))) return false;
  if (feature.clientModule && !ctx.registeredModules.includes(feature.clientModule)) return false;
  return true;
}

export function enabledFeatures(ctx: FeatureContext): FeatureDefinition[] {
  return Object.values(FEATURES).filter((f) => isFeatureEnabled(f, ctx));
}
