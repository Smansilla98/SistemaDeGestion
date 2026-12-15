import { z } from 'zod';

import { fixture } from '@/test/helpers';

import { canTestPush, notificationSchema, testPushErrorMessage } from '../api';
import { NOTIFICATIONS_ROUTE, pathOf, routeForNotification } from '../routes';

describe('notificaciones (respuesta real)', () => {
  it('pedido listo para el mozo', () => {
    const [n] = z.array(notificationSchema).parse(fixture<{ data: unknown }>('notifications_mozo_200').data);
    expect(n).toMatchObject({ message: 'Pedido #ORD-2026-0001 LISTO - listo para entregar', read: false });
    expect(routeForNotification(n!.data)).toBe('/orders/1');
  });
});

describe('push de prueba', () => {
  it('solo los roles que el backend acepta', () => {
    expect(canTestPush('ADMIN')).toBe(true);
    expect(canTestPush('GERENTE')).toBe(true);
    expect(canTestPush('SUPERADMIN')).toBe(true);
    expect(canTestPush('COORDINADOR')).toBe(false);
    expect(canTestPush('MOZO')).toBe(false);
  });
  it('traduce NO_DEVICES y deja pasar el resto', () => {
    expect(testPushErrorMessage('NO_DEVICES', 'Sin devices registrados')).toMatch(/no tiene teléfonos registrados/);
    expect(testPushErrorMessage('SERVER_ERROR', 'Error del servidor')).toBe('Error del servidor');
  });
});

describe('deep links desde push', () => {
  it('order_id del push de pedido listo', () => {
    expect(routeForNotification({ type: 'order_ready', order_id: 42 })).toBe('/orders/42');
  });
  it('url absoluta de la web → pantalla de la app', () => {
    expect(routeForNotification({ url: 'https://conurbania.test/talleres/7?tab=1' })).toBe('/workshops/7');
    expect(routeForNotification({ url: 'https://conurbania.test/agenda' })).toBe('/agenda');
    expect(routeForNotification({ url: 'https://conurbania.test/radio' })).toBe('/radio');
    expect(routeForNotification({ url: 'https://conurbania.test/formularios/3' })).toBe('/forms/3');
    expect(routeForNotification({ url: 'https://conurbania.test/cash-register' })).toBe('/cash');
    expect(routeForNotification({ url: '/stock' })).toBe('/stock');
  });
  it('rutas de administración y de la web móvil (/m)', () => {
    expect(routeForNotification({ url: 'https://conurbania.test/events/5' })).toBe('/admin/events');
    expect(routeForNotification({ url: '/recurring-activities' })).toBe('/admin/recurring');
    expect(routeForNotification({ url: '/fixed-expenses/2/edit' })).toBe('/admin/expenses');
    expect(routeForNotification({ url: '/reports/sales' })).toBe('/reports');
    expect(routeForNotification({ url: '/m/pedidos/9' })).toBe('/orders/9');
    expect(routeForNotification({ url: '/m/caja' })).toBe('/cash');
    expect(routeForNotification({ url: '/m/dashboard' })).toBe('/dashboard');
    expect(routeForNotification({ url: '/products/12/edit' })).toBe('/products/12');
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
