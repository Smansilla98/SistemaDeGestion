import { getBrand } from '@/core/brand/brands';
import { authPayloadSchema } from '@/features/auth/schemas/auth';
import { registeredModuleIds } from '@/modules/registry';
import { fixture } from '@/test/helpers';

import { enabledFeatures, type FeatureContext, FEATURES, hasBackendFeature, hasModule, isFeatureEnabled } from '../capabilities';

const userOf = (name: string) => authPayloadSchema.parse(fixture<{ data: unknown }>(name).data).user;
const ctx = (user: FeatureContext['user']): FeatureContext => {
  const brand = getBrand('patuka');
  return { user, brand, registeredModules: registeredModuleIds('patuka', brand.modules) };
};

describe('capacidades en Patuka', () => {
  it('MOZO ve mesas, pedidos, caja, venta rápida y stock; no cocina ni usuarios', () => {
    const ids = enabledFeatures(ctx(userOf('login_mozo_200'))).map((f) => f.id);
    expect(ids).toEqual(expect.arrayContaining(['tables', 'orders', 'cash', 'quickSale', 'stock']));
    expect(ids).not.toContain('kitchen');
    expect(ids).not.toContain('users');
    expect(ids).not.toContain('workshops'); // licencia workshops apagada en el seed
  });

  it('ADMIN ve gestión y no hay radio (módulo de Conurbania)', () => {
    const ids = enabledFeatures(ctx(userOf('login_admin_200'))).map((f) => f.id);
    expect(ids).toEqual(expect.arrayContaining(['dashboard', 'kitchen', 'reports', 'users', 'products']));
    expect(ids).not.toContain('radio');
    expect(Object.keys(FEATURES)).not.toContain('radio');
  });

  it('comunidad: contactos se registra y depende de licencia y permiso', () => {
    expect(registeredModuleIds('patuka', getBrand('patuka').modules)).toEqual(['contacts']);
    const mkt = { role: 'MARKETING', permissions: ['contacts.read', 'agenda.read'], modules: { contacts: true } };
    expect(isFeatureEnabled(FEATURES.contacts, ctx(mkt))).toBe(true);
    expect(isFeatureEnabled(FEATURES.contacts, ctx({ ...mkt, modules: { contacts: false } }))).toBe(false);
    expect(isFeatureEnabled(FEATURES.contacts, ctx({ ...mkt, permissions: ['agenda.read'] }))).toBe(false);
  });

  it('venta rápida: Patuka tiene el contrato; CAJERO sin orders.write no la ve', () => {
    const mozo = { role: 'MOZO', permissions: ['cash.write', 'cash.read', 'orders.write'], modules: { orders: true, cash: true } };
    expect(isFeatureEnabled(FEATURES.quickSale, ctx(mozo))).toBe(true);
    const cajero = { role: 'CAJERO', permissions: ['cash.write', 'cash.read'], modules: { orders: true, cash: true } };
    expect(isFeatureEnabled(FEATURES.quickSale, ctx(cajero))).toBe(false);
  });

  it('Patuka no tiene impresión por API', () => {
    const brand = getBrand('patuka');
    expect(hasBackendFeature(brand, 'print')).toBe(false);
    expect(hasBackendFeature(brand, 'orders.payments')).toBe(true);
    expect(hasBackendFeature(brand, 'tables.account')).toBe(true);
  });

  it('SUPERADMIN pasa la licencia, como en el backend', () => {
    expect(hasModule({ role: 'SUPERADMIN', permissions: [], modules: {} }, 'kitchen')).toBe(true);
    expect(hasModule({ role: 'ADMIN', permissions: [], modules: {} }, 'kitchen')).toBe(false);
  });
});

describe('orden del inicio en Patuka', () => {
  it('la comunidad va antes que la barra', () => {
    const ids = Object.keys(FEATURES);
    expect(ids.slice(0, 3)).toEqual(['agenda', 'workshops', 'contacts']);
    expect(ids.indexOf('workshops')).toBeLessThan(ids.indexOf('tables'));
  });
});
