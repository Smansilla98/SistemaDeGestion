import { z } from 'zod';

import { fixture } from '@/test/helpers';

import { notificationSchema } from '../api';
import { NOTIFICATIONS_ROUTE, pathOf, routeForNotification } from '../routes';

describe('notificaciones (respuesta real)', () => {
  it('pedido listo para el mozo', () => {
    const [n] = z.array(notificationSchema).parse(fixture<{ data: unknown }>('notifications_mozo_200').data);
    expect(n).toMatchObject({ message: 'Pedido #ORD-2026-0001 LISTO - listo para entregar', read: false });
    expect(routeForNotification(n!.data)).toBe('/orders/1');
  });
});

describe('deep links desde push', () => {
  it('order_id del push de pedido listo', () => {
    expect(routeForNotification({ type: 'order_ready', order_id: 42 })).toBe('/orders/42');
  });
  it('url absoluta de la web → pantalla de la app', () => {
    expect(routeForNotification({ url: 'https://patuka.test/talleres/7?tab=1' })).toBe('/workshops/7');
    expect(routeForNotification({ url: 'https://patuka.test/agenda' })).toBe('/agenda');
    expect(routeForNotification({ url: 'https://patuka.test/radio' })).toBe(NOTIFICATIONS_ROUTE); // sin radio en Patuka
    expect(routeForNotification({ url: 'https://patuka.test/formularios/3' })).toBe('/forms/3');
    expect(routeForNotification({ url: 'https://patuka.test/cash-register' })).toBe('/cash');
    expect(routeForNotification({ url: '/stock' })).toBe('/stock');
  });
  it('lo desconocido abre la bandeja; los módulos pueden resolver', () => {
    expect(routeForNotification({ url: 'https://x.test/market/cycles/2' })).toBe(NOTIFICATIONS_ROUTE);
    expect(routeForNotification({ url: 'https://x.test/market/cycles/2' }, [(p) => (p.startsWith('/market') ? '/market' : null)])).toBe('/market');
    expect(routeForNotification(undefined)).toBe(NOTIFICATIONS_ROUTE);
    expect(routeForNotification({ order_id: 'abc' })).toBe(NOTIFICATIONS_ROUTE);
  });
  it('pathOf', () => {
    expect(pathOf('http://127.0.0.1:8799/orders/1')).toBe('/orders/1');
    expect(pathOf('https://host')).toBe('/');
    expect(pathOf('orders/1#x')).toBe('/orders/1');
    expect(pathOf('  ')).toBeNull();
  });
});
