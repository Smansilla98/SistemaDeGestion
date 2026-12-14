import type { FeatureDefinition, FeatureId } from '@/core/features/capabilities';

/**
 * Orden del inicio por rol: lo que más usa cada rol va primero. Las features que el usuario no puede
 * usar ya vienen filtradas por capacidades; esto solo ordena. En Patuka, administración y gerencia
 * ven primero el espacio cultural (agenda, talleres, contactos) y después la barra.
 */
const ROLE_PRIORITY: Record<string, FeatureId[]> = {
  MOZO: ['tables', 'orders', 'stock', 'cash'],
  COCINA: ['kitchen'],
  CAJERO: ['cash', 'quickSale', 'tables', 'orders', 'reports'],
  ENCARGADO: ['tables', 'orders', 'kitchen', 'cash', 'stock'],
  SUPERVISOR: ['tables', 'orders', 'cash'],
  GERENTE: ['dashboard', 'agenda', 'workshops', 'contacts', 'cash', 'reports', 'tables', 'stock', 'users'],
  ADMIN: ['dashboard', 'agenda', 'workshops', 'contacts', 'tables', 'orders', 'kitchen', 'cash', 'reports', 'stock', 'products', 'users', 'catalog', 'admin'],
  SUPERADMIN: ['dashboard', 'agenda', 'workshops', 'contacts', 'tables', 'orders', 'kitchen', 'cash', 'reports', 'stock', 'products', 'users', 'catalog', 'admin'],
  COORDINADOR: ['workshops', 'agenda', 'contacts'],
  PROFESOR: ['workshops', 'agenda'],
  ALUMNO: ['agenda', 'workshops'],
  MARKETING: ['contacts', 'agenda'],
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
