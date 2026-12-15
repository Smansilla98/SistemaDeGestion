import type { ClientModuleManifest } from '../types';

/**
 * Mercado de emprendedores (consignaciones, stock, ciclos de pedido) — Conurbania.
 * Endpoints `market/*` (ApiRouterMercadoRadio), licencia `market`, permisos `market.*`.
 * El código vive en src/features/market; los deep links de `/mercado` están en notifications/routes.ts.
 */
export const marketModule: ClientModuleManifest = {
  id: 'market',
  variants: ['conurbania'],
  featureId: 'market',
  entryRoute: '/market',
  queryKeyPrefixes: ['market'],
};
