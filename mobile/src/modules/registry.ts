import type { ClientModuleId, Variant } from '@/core/brand/brands';

import { contactsModule } from './contacts/manifest';
import { marketModule } from './market/manifest';
import { radioModule } from './radio/manifest';
import type { ClientModuleManifest } from './types';

/**
 * Registro de módulos de cliente. Un módulo se registra solo si:
 * 1) está en `brand.modules` de la variante, y
 * 2) su manifiesto declara esa variante.
 * Hoy: `radio` (panel del operador y administración de Conur TV), `contacts` (contactos y formularios)
 * y `market` (mercado de emprendedores), todos de Conurbania.
 */
const ALL_MODULES: readonly ClientModuleManifest[] = [radioModule, contactsModule, marketModule];

export function registeredModules(variant: Variant, brandModules: readonly ClientModuleId[]): ClientModuleManifest[] {
  return ALL_MODULES.filter((m) => brandModules.includes(m.id) && m.variants.includes(variant));
}

export function registeredModuleIds(variant: Variant, brandModules: readonly ClientModuleId[]): ClientModuleId[] {
  return registeredModules(variant, brandModules).map((m) => m.id);
}
