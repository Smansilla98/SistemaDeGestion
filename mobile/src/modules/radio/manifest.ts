import type { ClientModuleManifest } from '../types';

/**
 * Radio (Conur TV) — panel del operador. Solo Conurbania.
 * Endpoints (API_CONTRACTS §11.7): GET radio/mi-agenda, GET radio/avisos, POST radio/avisos/{id}/leer,
 * permiso `radio.panel`. Pantallas: Etapa C1 (todavía no implementadas).
 */
export const radioModule: ClientModuleManifest = {
  id: 'radio',
  variants: ['conurbania'],
  featureId: 'radio',
  entryRoute: null,
  queryKeyPrefixes: ['radio'],
  routeForNotificationPath: () => null,
};
