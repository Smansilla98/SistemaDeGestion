import type { ClientModuleId, Variant } from '@/core/brand/brands';

/**
 * Manifiesto de un módulo de cliente (ARCHITECTURE §10.5). El núcleo no conoce los módulos:
 * solo itera el registro para armar menú, deep links y claves de query.
 */
export type ClientModuleManifest = {
  id: ClientModuleId;
  /** Variantes donde se registra el módulo. */
  variants: readonly Variant[];
  /** Feature del registro de capacidades que lo representa en el menú. */
  featureId: 'radio' | 'contacts' | 'market';
  /** Ruta de entrada en expo-router; null mientras no tenga pantallas (se muestra como "próximamente"). */
  entryRoute: string | null;
  /** Prefijos de query keys propias (para invalidar al cambiar de sucursal). */
  queryKeyPrefixes: readonly string[];
  /** Mapea la URL web de una notificación a una ruta del módulo. */
  routeForNotificationPath?: (path: string) => string | null;
};
