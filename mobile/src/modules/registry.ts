import type { ClientModuleId, Variant } from '@/core/brand/brands';

import { contactsModule } from './contacts/manifest';
import type { ClientModuleManifest } from './types';

/**
 * Registro de módulos de cliente. Un módulo se registra solo si:
 * 1) está en `brand.modules` de la variante, y
 * 2) su manifiesto declara esa variante.
 * En Patuka: `contacts` (contactos y formularios vinculados). La radio de Conurbania no se incluye.
 */
const ALL_MODULES: readonly ClientModuleManifest[] = [contactsModule];

export function registeredModules(variant: Variant, brandModules: readonly ClientModuleId[]): ClientModuleManifest[] {
  return ALL_MODULES.filter((m) => brandModules.includes(m.id) && m.variants.includes(variant));
}

export function registeredModuleIds(variant: Variant, brandModules: readonly ClientModuleId[]): ClientModuleId[] {
  return registeredModules(variant, brandModules).map((m) => m.id);
}
