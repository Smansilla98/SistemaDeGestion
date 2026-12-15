import { z } from 'zod';

import { zStr } from '@/core/schemas/common';
import { http } from '@/services/api/http';

/** Bandeja de notificaciones del usuario (`AdminExtrasOpsController::notifications`, últimas 30). */
export const notificationSchema = z
  .looseObject({
    id: z.string(),
    type: zStr,
    data: z.record(z.string(), z.unknown()).catch({}),
    read_at: zStr,
    created_at: zStr,
  })
  .transform((n) => ({
    id: n.id,
    type: n.type,
    title: typeof n.data.title === 'string' ? n.data.title : null,
    message: typeof n.data.message === 'string' ? n.data.message : typeof n.data.body === 'string' ? n.data.body : (n.type ?? 'Notificación'),
    data: n.data,
    read: !!n.read_at,
    createdAt: n.created_at,
  }));
export type AppNotification = z.infer<typeof notificationSchema>;

export const notificationsApi = {
  list: () => http.get('/notifications', z.array(notificationSchema)),
  read: (id: string) => http.send('POST', `/notifications/${encodeURIComponent(id)}/read`, {}, z.unknown()),
  readAll: () => http.send('POST', '/notifications/read-all', {}, z.unknown()),
  /**
   * Push de prueba a los dispositivos del propio usuario (`DeviceController::testPush`).
   * El backend lo permite solo a ADMIN, GERENTE y SUPERADMIN (ver `canTestPush`).
   */
  testPush: () =>
    http.send(
      'POST',
      '/devices/test-push',
      { title: 'Prueba de notificaciones', body: 'Si ves este aviso, las notificaciones llegan a este teléfono.' },
      z.looseObject({ queued: z.number() }),
    ),
};

/** Roles a los que `DeviceController::testPush` responde (el resto recibe 403). */
const TEST_PUSH_ROLES = ['ADMIN', 'GERENTE', 'SUPERADMIN'];

export function canTestPush(role: string): boolean {
  return TEST_PUSH_ROLES.includes(role);
}

/** Mensaje del error de la prueba: el 422 NO_DEVICES llega en inglés desde la API. */
export function testPushErrorMessage(code: string | undefined, fallback: string): string {
  if (code === 'NO_DEVICES') return 'Este usuario no tiene teléfonos registrados. Aceptá los permisos de notificaciones y volvé a entrar.';
  return fallback;
}
