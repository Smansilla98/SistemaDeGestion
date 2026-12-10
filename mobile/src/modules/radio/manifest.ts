import type { ClientModuleManifest } from '../types';

/**
 * Radio (Conur TV) — panel del operador. Solo Conurbania.
 * Endpoints (API_CONTRACTS §11.7): GET radio/mi-agenda, GET radio/avisos, POST radio/avisos/{id}/leer,
 * permiso `radio.panel` (sin chequeo de licencia, igual que la API). Pantalla: app/(app)/radio.tsx.
 */
export const radioModule: ClientModuleManifest = {
  id: 'radio',
  variants: ['conurbania'],
  featureId: 'radio',
  entryRoute: '/radio',
  queryKeyPrefixes: ['radio'],
  routeForNotificationPath: (path) => (path.startsWith('/radio') ? '/radio' : null),
};
