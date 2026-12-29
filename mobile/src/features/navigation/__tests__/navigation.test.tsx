import { getBrand } from '@/core/brand/brands';
import { enabledFeatures, type FeatureContext, FEATURES } from '@/core/features/capabilities';
import { formatLongDate } from '@/core/format/dates';
import { authPayloadSchema } from '@/features/auth/schemas/auth';
import { orderSchema } from '@/features/orders/api';
import { orderAgeLabel } from '@/features/orders/components/OrderCard';
import { closedToday, openOrders } from '@/features/orders/selectors';
import { tableSchema } from '@/features/tables/api';
import { tablesSummary } from '@/features/tables/status';
import { registeredModuleIds } from '@/modules/registry';
import { fixture } from '@/test/helpers';

import { moreGroups, visibleTabs } from '../navConfig';

const userOf = (name: string) => authPayloadSchema.parse(fixture<{ data: unknown }>(name).data).user;
const featuresOf = (user: FeatureContext['user']) => {
  const brand = getBrand('conurbania');
  return enabledFeatures({ user, brand, registeredModules: registeredModuleIds('conurbania', brand.modules) });
};

describe('pestañas y hoja "Más" por rol', () => {
  it('ADMIN: las 4 pestañas; el resto de los módulos en "Más", sin repetir los de las pestañas', () => {
    const features = featuresOf(userOf('login_admin_200'));
    expect(visibleTabs(features).map((t) => t.name)).toEqual(['index', 'tables', 'orders', 'cash']);
    const groups = moreGroups(features);
    const inMore = groups.flatMap((g) => g.items.map((i) => i.feature.id));
    expect(inMore).toEqual(expect.arrayContaining(['kitchen', 'dashboard', 'reports', 'products', 'users']));
    expect(inMore).not.toContain('tables');
    expect(inMore).not.toContain('orders');
    expect(inMore).not.toContain('cash');
    // Ningún módulo habilitado se pierde: pestaña o "Más".
    const tabbed = ['tables', 'orders', 'cash'];
    expect(new Set([...inMore, ...tabbed].filter((id) => features.some((f) => f.id === id))).size).toBe(features.length);
  });

  it('MOZO: sin cocina ni usuarios en "Más"', () => {
    const groups = moreGroups(featuresOf(userOf('login_mozo_200')));
    const inMore = groups.flatMap((g) => g.items.map((i) => i.feature.id));
    expect(inMore).not.toContain('kitchen');
    expect(inMore).not.toContain('users');
  });

  it('COCINA: solo Inicio como pestaña y cocina en "Más"', () => {
    const features = [FEATURES.kitchen];
    expect(visibleTabs(features).map((t) => t.name)).toEqual(['index']);
    expect(moreGroups(features)).toEqual([{ title: 'Operación', items: [{ feature: FEATURES.kitchen, label: 'Cocina' }] }]);
  });

  it('Eventos, Mercado y Conur TV van en Comunidad, no en "Otros"', () => {
    const groups = moreGroups([FEATURES.market, FEATURES.conurtv, FEATURES.events]);
    expect(groups.map((g) => g.title)).toEqual(['Comunidad']);
    expect(groups[0]?.items.map((i) => i.feature.id)).toEqual(['events', 'market', 'conurtv']);
  });

  it('no muestra grupos vacíos', () => {
    expect(moreGroups([FEATURES.tables, FEATURES.orders])).toEqual([]);
  });
});

describe('datos del inicio y de pedidos', () => {
  const base = orderSchema.parse(fixture<{ data: unknown }>('order_show_200').data);
  const at = (status: typeof base.status, created: string) => ({ ...base, id: Math.random(), status, createdAt: created });

  it('openOrders: sin cerrados ni anulados, el más viejo primero (fechas en formatos mezclados)', () => {
    const list = [at('ABIERTO', '2026-12-29T12:00:00Z'), at('CERRADO', '2026-12-29T08:00:00Z'), at('ENVIADO', '2026-12-29 07:00:00'), at('CANCELADO', '2026-12-29T06:00:00Z')];
    expect(openOrders(list).map((o) => o.status)).toEqual(['ENVIADO', 'ABIERTO']);
  });

  it('closedToday: CERRADO y creado hoy (mismo criterio que ventas_hoy)', () => {
    const now = new Date(2026, 11, 29, 15, 0);
    const today = new Date(2026, 11, 29, 10, 0).toISOString();
    const yesterday = new Date(2026, 11, 28, 23, 0).toISOString();
    const list = [at('CERRADO', today), at('CERRADO', yesterday), at('ABIERTO', today)];
    expect(closedToday(list, now)).toHaveLength(1);
  });

  it('orderAgeLabel: minutos, horas y días', () => {
    const created = new Date(2026, 11, 29, 10, 0);
    const o = at('ABIERTO', created.toISOString());
    expect(orderAgeLabel(o, created.getTime() + 30_000)).toBe('Abierto recién');
    expect(orderAgeLabel(o, created.getTime() + 75 * 60_000)).toBe('Abierto hace 1 h 15 min');
    expect(orderAgeLabel(o, created.getTime() + 3 * 24 * 60 * 60_000)).toBe('Abierto hace 3 d');
  });

  it('formatLongDate', () => {
    expect(formatLongDate(new Date(2026, 11, 29))).toBe('Martes 29 de diciembre');
  });

  it('tablesSummary cuenta solo los estados presentes', () => {
    const tables = (fixture<{ data: unknown[] }>('tables_200').data).map((t) => tableSchema.parse(t));
    const libres = tables.filter((t) => t.status === 'LIBRE').length;
    expect(tablesSummary(tables)).toContain(`${libres} libre`);
    expect(tablesSummary([])).toBe('Sin mesas');
  });
});
