import { useQueryClient } from '@tanstack/react-query';
import * as Device from 'expo-device';
import { type Href, useRouter } from 'expo-router';
import * as Notifications from 'expo-notifications';
import { useEffect, useMemo } from 'react';

import { getEnv } from '@/core/config/env';
import { registeredModules } from '@/modules/registry';

import { routeForNotification } from './routes';

/** Resolutores de rutas de los módulos de cliente registrados en esta variante. */
export function useModuleNotificationResolvers(): ((path: string) => string | null)[] {
  return useMemo(() => {
    const { variant, brand } = getEnv();
    return registeredModules(variant, brand.modules)
      .map((m) => m.routeForNotificationPath)
      .filter((f): f is (path: string) => string | null => !!f);
  }, []);
}

/**
 * Con sesión: al tocar una notificación (también con la app cerrada) abre la pantalla que corresponde;
 * si llega con la app abierta, refresca la bandeja y lo que la notificación afecta.
 */
export function usePushNavigation(active: boolean): void {
  const router = useRouter();
  const qc = useQueryClient();
  const resolvers = useModuleNotificationResolvers();

  useEffect(() => {
    if (!active || !Device.isDevice) return;
    const open = (r: Notifications.NotificationResponse | null) => {
      if (!r || r.actionIdentifier !== Notifications.DEFAULT_ACTION_IDENTIFIER) return;
      void qc.invalidateQueries({ queryKey: ['notifications'] });
      const data = r.notification.request.content.data as Record<string, unknown> | undefined;
      router.push(routeForNotification(data, resolvers) as Href);
      Notifications.clearLastNotificationResponse();
    };
    open(Notifications.getLastNotificationResponse());
    const taps = Notifications.addNotificationResponseReceivedListener(open);
    const received = Notifications.addNotificationReceivedListener((n) => {
      void qc.invalidateQueries({ queryKey: ['notifications'] });
      const data = n.request.content.data as Record<string, unknown> | undefined;
      if (data?.order_id) {
        void qc.invalidateQueries({ queryKey: ['orders'] });
        void qc.invalidateQueries({ queryKey: ['tables'] });
      }
    });
    return () => {
      taps.remove();
      received.remove();
    };
  }, [active, qc, router, resolvers]);
}
