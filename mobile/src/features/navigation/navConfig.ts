import type { FeatureDefinition, FeatureId } from '@/core/features/capabilities';

/**
 * Navegación principal (prototipo dic/2026): pestañas fijas + menú lateral con todos los módulos.
 * Es TypeScript puro para poder testear qué ve cada rol.
 */

export type TabRouteName = 'index' | 'tables' | 'orders' | 'cash';

export type TabDefinition = {
  name: TabRouteName;
  label: string;
  icon: string;
  iconActive: string;
  /** Feature que tiene que estar habilitada; Inicio no depende de ninguna. */
  feature?: FeatureId;
};

export const TABS: TabDefinition[] = [
  { name: 'index', label: 'Inicio', icon: 'home-outline', iconActive: 'home' },
  { name: 'tables', label: 'Mesas', icon: 'grid-outline', iconActive: 'grid', feature: 'tables' },
  { name: 'orders', label: 'Pedidos', icon: 'receipt-outline', iconActive: 'receipt', feature: 'orders' },
  { name: 'cash', label: 'Caja', icon: 'wallet-outline', iconActive: 'wallet', feature: 'cash' },
];

/** Pestañas visibles según las features habilitadas (licencia ∧ permiso ∧ backend ∧ módulo). */
export function visibleTabs(enabled: readonly FeatureDefinition[]): TabDefinition[] {
  const ids = new Set(enabled.map((f) => f.id));
  return TABS.filter((tab) => !tab.feature || ids.has(tab.feature));
}

/** Entrada del menú lateral. `badge` se completa con los conteos reales. */
export type DrawerItem = { key: string; label: string; icon: string; route: string; description: string; params?: Record<string, string>; badgeKey?: 'tables' | 'orders' | 'stock' };
export type DrawerGroup = { title: string; items: DrawerItem[] };

type DrawerEntry = { feature: FeatureId; label?: string; extra?: DrawerItem[]; badgeKey?: DrawerItem['badgeKey'] };

/** Grupos del menú lateral, en el orden del prototipo. */
const DRAWER_GROUPS: { title: string; entries: DrawerEntry[] }[] = [
  {
    title: 'Operaciones',
    entries: [
      { feature: 'tables', badgeKey: 'tables' },
      { feature: 'orders', badgeKey: 'orders' },
      { feature: 'kitchen' },
      { feature: 'cash' },
      { feature: 'quickSale' },
      { feature: 'dashboard' },
      { feature: 'reports' },
    ],
  },
  {
    title: 'Restaurante',
    entries: [
      { feature: 'products' },
      {
        feature: 'catalog',
        label: 'Categorías',
        // La pantalla de catálogo reúne las tres listas; cada entrada abre la suya.
        extra: [
          { key: 'sectors', label: 'Sectores', icon: 'business-outline', route: '/catalog', params: { kind: 'sectors' }, description: 'Sectores del salón.' },
          { key: 'discounts', label: 'Descuentos', icon: 'pricetag-outline', route: '/catalog', params: { kind: 'discounts' }, description: 'Descuentos disponibles.' },
        ],
      },
      { feature: 'stock', badgeKey: 'stock' },
      { feature: 'users' },
      { feature: 'admin' },
    ],
  },
  {
    title: 'Planificación',
    entries: [{ feature: 'events' }, { feature: 'agenda' }],
  },
  {
    title: 'Comunidad',
    entries: [{ feature: 'workshops' }, { feature: 'market' }, { feature: 'radio' }, { feature: 'conurtv' }, { feature: 'contacts' }],
  },
];

export const HOME_ITEM: DrawerItem = { key: 'home', label: 'Página Principal', icon: 'apps-outline', route: '/', description: 'Resumen del día.' };

function toItem(f: FeatureDefinition, entry?: DrawerEntry): DrawerItem {
  return {
    key: f.id,
    label: entry?.label ?? f.title,
    icon: f.icon,
    route: f.route ?? `/feature/${f.id}`,
    description: f.description,
    ...(f.id === 'catalog' ? { params: { kind: 'categories' } } : null),
    ...(entry?.badgeKey ? { badgeKey: entry.badgeKey } : null),
  };
}

/** Todos los módulos habilitados para el usuario, agrupados. Los grupos vacíos no se muestran. */
export function drawerGroups(enabled: readonly FeatureDefinition[]): DrawerGroup[] {
  const byId = new Map(enabled.map((f) => [f.id, f]));
  const placed = new Set<FeatureId>();
  const groups: DrawerGroup[] = DRAWER_GROUPS.map((g) => ({
    title: g.title,
    items: g.entries.flatMap((e) => {
      const f = byId.get(e.feature);
      if (!f) return [];
      placed.add(f.id);
      return [toItem(f, e), ...(e.extra ?? [])];
    }),
  }));
  groups[0]!.items.unshift(HOME_ITEM);
  // Red de seguridad: una feature nueva sin grupo igual aparece (no se pierde un módulo).
  const rest = enabled.filter((f) => !placed.has(f.id));
  if (rest.length) groups.push({ title: 'Otros', items: rest.map((f) => toItem(f)) });
  return groups.filter((g) => g.items.length > 0);
}

/** Búsqueda de módulos sin distinguir mayúsculas ni acentos. */
export function searchItems(groups: readonly DrawerGroup[], text: string): DrawerItem[] {
  const norm = (v: string) => v.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  const q = norm(text.trim());
  return groups.flatMap((g) => g.items).filter((i) => !q || norm(`${i.label} ${i.description}`).includes(q));
}
