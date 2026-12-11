import { z } from 'zod';

import type { ApiClient } from '../client';

/** Registro de dispositivos para push (`app/Http/Controllers/Api/DeviceController.php:21-58`). */
export const devicePlatformSchema = z.enum(['ios', 'android', 'web']);
export type DevicePlatform = z.infer<typeof devicePlatformSchema>;

const deviceSchema = z.object({ id: z.number(), platform: devicePlatformSchema }).passthrough();
const deletedSchema = z.object({ deleted: z.boolean() }).passthrough();

export function deviceEndpoints(api: ApiClient) {
  return {
    /** POST /devices — permiso devices.write (todos en Conurbania). Upsert por token. */
    register: (token: string, platform: DevicePlatform, appVersion: string) =>
      api.request('/devices', {
        method: 'POST',
        body: { token, platform, app_version: appVersion.slice(0, 32) },
        schema: deviceSchema,
      }),

    /** DELETE /devices — desvincula el token (al cerrar sesión). */
    unregister: (token: string) =>
      api.request('/devices', { method: 'DELETE', body: { token }, schema: deletedSchema, timeoutMs: 8000 }),
  };
}
