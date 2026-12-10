import type { ClientModuleId, Variant } from '@/core/brand/brands';

import { radioModule } from './radio/manifest';
import type { ClientModuleManifest } from './types';

/**
 * Registro de módulos de cliente. Un módulo se registra solo si:
 * 1) está en `brand.modules` de la variante, y
 * 2) su manifiesto declara esa variante.
 * Hoy solo existe el hueco de `radio` (sin pantallas, Etapa C1). `contacts` llega en la Etapa C2.
 */
const ALL_MODULES: readonly ClientModuleManifest[] = [radioModule];

export function registeredModules(variant: Variant, brandModules: readonly ClientModuleId[]): ClientModuleManifest[] {
  return ALL_MODULES.filter((m) => brandModules.includes(m.id) && m.variants.includes(variant));
}

export function registeredModuleIds(variant: Variant, brandModules: readonly ClientModuleId[]): ClientModuleId[] {
  return registeredModules(variant, brandModules).map((m) => m.id);
}
