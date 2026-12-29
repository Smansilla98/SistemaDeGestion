import type { FeatureDefinition, FeatureId } from '@/core/features/capabilities';

/**
 * Navegación principal (diseño dic/2026): 5 pestañas fijas + hoja "Más" con el resto de módulos.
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

const TAB_FEATURES = new Set<FeatureId>(TABS.flatMap((tab) => (tab.feature ? [tab.feature] : [])));

/** Grupos de la hoja "Más", en el orden en que se muestran. */
const MORE_GROUPS: { title: string; features: FeatureId[] }[] = [
  { title: 'Operación', features: ['kitchen', 'quickSale', 'dashboard', 'reports'] },
  { title: 'Carta y stock', features: ['products', 'catalog', 'stock'] },
  { title: 'Local', features: ['users', 'admin'] },
  { title: 'Comunidad', features: ['workshops', 'agenda', 'events', 'market', 'radio', 'conurtv', 'contacts'] },
];

/** Nombre corto para la grilla de 3 columnas (el título completo va en accesibilidad). */
const SHORT_LABEL: Partial<Record<FeatureId, string>> = {
  admin: 'Administración',
  quickSale: 'Venta rápida',
};

export type MoreGroup = { title: string; items: { feature: FeatureDefinition; label: string }[] };

/** Módulos habilitados que no tienen pestaña, agrupados. Los grupos vacíos no se muestran. */
export function moreGroups(enabled: readonly FeatureDefinition[]): MoreGroup[] {
  const byId = new Map(enabled.map((f) => [f.id, f]));
  const placed = new Set<FeatureId>();
  const groups: MoreGroup[] = [];
  for (const g of MORE_GROUPS) {
    const items = g.features
      .map((id) => byId.get(id))
      .filter((f): f is FeatureDefinition => !!f && !TAB_FEATURES.has(f.id))
      .map((f) => {
        placed.add(f.id);
        return { feature: f, label: SHORT_LABEL[f.id] ?? f.title };
      });
    if (items.length) groups.push({ title: g.title, items });
  }
  // Red de seguridad: una feature nueva sin grupo igual aparece (no se pierde un módulo).
  const rest = enabled.filter((f) => !TAB_FEATURES.has(f.id) && !placed.has(f.id));
  if (rest.length) groups.push({ title: 'Otros', items: rest.map((f) => ({ feature: f, label: f.title })) });
  return groups;
}
