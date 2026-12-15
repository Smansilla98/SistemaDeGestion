import type { FeatureDefinition, FeatureId } from '@/core/features/capabilities';

/**
 * Orden del inicio por rol: lo que más usa cada rol va primero. Las features que el usuario no puede
 * usar ya vienen filtradas por capacidades; esto solo ordena.
 */
const ROLE_PRIORITY: Record<string, FeatureId[]> = {
  MOZO: ['tables', 'orders', 'stock', 'cash'],
  COCINA: ['kitchen'],
  CAJERO: ['cash', 'quickSale', 'tables', 'orders', 'reports'],
  ENCARGADO: ['tables', 'orders', 'kitchen', 'cash', 'stock'],
  SUPERVISOR: ['tables', 'orders', 'cash'],
  GERENTE: ['dashboard', 'cash', 'reports', 'tables', 'stock', 'users'],
  ADMIN: ['dashboard', 'tables', 'orders', 'kitchen', 'cash', 'reports', 'stock', 'products', 'users', 'catalog', 'admin', 'market', 'conurtv'],
  SUPERADMIN: ['dashboard', 'tables', 'orders', 'kitchen', 'cash', 'reports', 'stock', 'products', 'users', 'catalog', 'admin', 'market', 'conurtv'],
  OPERADOR_RADIO: ['radio', 'conurtv', 'agenda'],
  JEFE_OPERADORES: ['conurtv', 'radio', 'agenda'],
  COORDINADOR: ['workshops', 'agenda', 'contacts', 'events', 'market', 'dashboard'],
  PROFESOR: ['workshops', 'agenda'],
  ALUMNO: ['agenda', 'workshops'],
  // Roles de comunidad (config/permissions.php): su módulo principal primero; el resto lo filtran las capacidades.
  EMPRENDEDOR: ['market', 'agenda', 'dashboard'],
  ARTISTA: ['agenda', 'events', 'dashboard'],
  MARKETING: ['contacts', 'agenda', 'events', 'dashboard'],
  INVENTARIO: ['market', 'agenda', 'dashboard'],
};

export function orderFeaturesForRole(role: string, features: FeatureDefinition[]): FeatureDefinition[] {
  const priority = ROLE_PRIORITY[role] ?? [];
  const rank = (id: FeatureId) => {
    const i = priority.indexOf(id);
    return i === -1 ? priority.length + 1 : i;
  };
  return [...features].sort((a, b) => rank(a.id) - rank(b.id));
}

export function greetingFor(date: Date): string {
  const h = date.getHours();
  if (h < 6) return 'Buenas noches';
  if (h < 13) return 'Buen día';
  if (h < 20) return 'Buenas tardes';
  return 'Buenas noches';
}
