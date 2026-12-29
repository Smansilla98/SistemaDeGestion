import type { Ionicons } from '@expo/vector-icons';
import type { Href } from 'expo-router';
import type { ComponentProps } from 'react';

import { type CapabilityUser, hasAnyPermission, hasModule, isSuperAdmin } from '@/core/features/capabilities';

/** `module`: licencia (`config/sellable_modules.php`) que la API exige para esa sección. */
export type AdminSection = {
  title: string;
  description: string;
  icon: ComponentProps<typeof Ionicons>['name'];
  route: Href;
  any: string[];
  module?: string;
};

export const ADMIN_SECTIONS: AdminSection[] = [
  { title: 'Usuarios', description: 'Equipo, roles y contraseñas.', icon: 'people-outline', route: '/users', any: ['users.read'] },
  { title: 'Permisos por rol', description: 'Qué puede hacer cada rol.', icon: 'key-outline', route: '/users/permissions', any: ['permissions.write'] },
  { title: 'Productos', description: 'Catálogo, variantes y precios.', icon: 'pricetags-outline', route: '/products', any: ['products.write'], module: 'catalog' },
  { title: 'Catálogo', description: 'Categorías, sectores y descuentos.', icon: 'albums-outline', route: '/catalog', any: ['catalog.write'], module: 'catalog' },
  { title: 'Cajas', description: 'Cajas registradoras.', icon: 'wallet-outline', route: '/admin/registers', any: ['cash.registers'], module: 'cash' },
  { title: 'Medios de cobro', description: 'Activos, alias y CVU.', icon: 'card-outline', route: '/admin/payment-methods', any: ['payment-methods.write'], module: 'cash' },
  { title: 'Clientes', description: 'Clientes frecuentes.', icon: 'person-outline', route: '/admin/clients', any: ['clients.read'], module: 'catalog' },
  { title: 'Eventos', description: 'Eventos con fecha.', icon: 'calendar-outline', route: '/admin/events', any: ['events.read'], module: 'events' },
  { title: 'Actividades recurrentes', description: 'Lo que se repite cada semana.', icon: 'repeat-outline', route: '/admin/recurring', any: ['events.read'], module: 'events' },
  { title: 'Gastos fijos', description: 'Gastos e ingresos periódicos.', icon: 'receipt-outline', route: '/admin/expenses', any: ['expenses.read'], module: 'fixed-expenses' },
  { title: 'Reportes', description: 'Ventas, productos y personal.', icon: 'bar-chart-outline', route: '/reports', any: ['reports.read'], module: 'reports' },
];

/** Sección visible: permiso (alguno de `any`) y licencia del módulo, igual que la API. SUPERADMIN pasa todo. */
export function visibleAdminSections(user: CapabilityUser | null | undefined): AdminSection[] {
  if (!user) return [];
  return ADMIN_SECTIONS.filter((s) => isSuperAdmin(user) || (hasAnyPermission(user, s.any) && (!s.module || hasModule(user, s.module))));
}
