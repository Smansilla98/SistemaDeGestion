import type { ClientModuleManifest } from '../types';

/** Contactos y formularios vinculados (Google Forms) — Conurbania. Permisos `contacts.*`, licencia `contacts`. */
export const contactsModule: ClientModuleManifest = {
  id: 'contacts',
  variants: ['conurbania'],
  featureId: 'contacts',
  entryRoute: '/contacts',
  queryKeyPrefixes: ['contacts'],
  routeForNotificationPath: (path) => (path.startsWith('/contacts') ? '/contacts' : path.startsWith('/forms') ? '/forms' : null),
};
