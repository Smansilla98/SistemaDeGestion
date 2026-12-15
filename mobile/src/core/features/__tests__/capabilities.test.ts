import { getBrand } from '@/core/brand/brands';
import { authPayloadSchema } from '@/features/auth/schemas/auth';
import { registeredModuleIds } from '@/modules/registry';
import { fixture } from '@/test/helpers';

import { enabledFeatures, type FeatureContext, FEATURES, hasModule, isFeatureEnabled } from '../capabilities';

const userOf = (name: string) => authPayloadSchema.parse(fixture<{ data: unknown }>(name).data).user;
const ctx = (user: FeatureContext['user'], variant: 'conurbania' | 'patuka' | 'base' = 'conurbania'): FeatureContext => {
  const brand = getBrand(variant);
  return { user, brand, registeredModules: registeredModuleIds(variant, brand.modules) };
};

describe('capacidades con usuarios reales de Conurbania', () => {
  it('MOZO ve mesas, pedidos, caja, venta rápida y stock; no cocina ni usuarios', () => {
    const ids = enabledFeatures(ctx(userOf('login_mozo_200'))).map((f) => f.id);
    expect(ids).toEqual(expect.arrayContaining(['tables', 'orders', 'cash', 'quickSale', 'stock']));
    expect(ids).not.toContain('kitchen');
    expect(ids).not.toContain('users');
    expect(ids).not.toContain('workshops'); // licencia workshops apagada en el seed
  });

  it('ADMIN ve gestión y radio (radio depende solo del permiso, no de la licencia)', () => {
    const ids = enabledFeatures(ctx(userOf('login_admin_200'))).map((f) => f.id);
    expect(ids).toEqual(expect.arrayContaining(['dashboard', 'kitchen', 'reports', 'users', 'products', 'radio']));
  });

  it('OPERADOR_RADIO con radio.panel ve Radio solo en Conurbania, con o sin licencia', () => {
    const op = { role: 'OPERADOR_RADIO', permissions: ['radio.panel', 'agenda.read'], modules: { radio: true, workshops: true } };
    expect(isFeatureEnabled(FEATURES.radio, ctx(op, 'conurbania'))).toBe(true);
    expect(isFeatureEnabled(FEATURES.radio, ctx(op, 'patuka'))).toBe(false); // módulo no registrado
    expect(isFeatureEnabled(FEATURES.radio, ctx({ ...op, modules: { radio: false } }))).toBe(true); // backend: solo permiso
    expect(isFeatureEnabled(FEATURES.radio, ctx({ ...op, permissions: ['agenda.read'] }))).toBe(false);
  });

  it('venta rápida requiere el contrato de backend (no existe en Patuka/main)', () => {
    const mozo = { role: 'MOZO', permissions: ['cash.write', 'cash.read', 'orders.write'], modules: { orders: true, cash: true } };
    expect(isFeatureEnabled(FEATURES.quickSale, ctx(mozo, 'conurbania'))).toBe(true);
    expect(isFeatureEnabled(FEATURES.quickSale, ctx(mozo, 'patuka'))).toBe(false);
    // La venta rápida se habilita por permisos, no por rol: el backend da orders.write al CAJERO
    // (Capabilities::PEDIDOS_OPERAR); sin ese permiso no aparece.
    const cajero = { role: 'CAJERO', permissions: ['cash.write', 'cash.read', 'orders.write'], modules: { orders: true, cash: true } };
    expect(isFeatureEnabled(FEATURES.quickSale, ctx(cajero, 'conurbania'))).toBe(true);
    expect(isFeatureEnabled(FEATURES.quickSale, ctx({ ...cajero, permissions: ['cash.write', 'cash.read'] }, 'conurbania'))).toBe(false);
  });

  it('Eventos: permiso events.read y licencia events (la API corta por licencia)', () => {
    const coord = { role: 'COORDINADOR', permissions: ['events.read', 'agenda.read'], modules: { events: true } };
    expect(isFeatureEnabled(FEATURES.events, ctx(coord))).toBe(true);
    expect(isFeatureEnabled(FEATURES.events, ctx({ ...coord, modules: { events: false } }))).toBe(false);
    expect(isFeatureEnabled(FEATURES.events, ctx({ ...coord, permissions: ['agenda.read'] }))).toBe(false);
  });

  it('Mercado: licencia market y permiso market.read, sólo en Conurbania (módulo de cliente)', () => {
    const empr = { role: 'EMPRENDEDOR', permissions: ['market.read', 'agenda.read'], modules: { market: true } };
    expect(isFeatureEnabled(FEATURES.market, ctx(empr))).toBe(true);
    expect(isFeatureEnabled(FEATURES.market, ctx({ ...empr, modules: { market: false } }))).toBe(false);
    expect(isFeatureEnabled(FEATURES.market, ctx({ ...empr, permissions: ['agenda.read'] }))).toBe(false);
    expect(isFeatureEnabled(FEATURES.market, ctx(empr, 'patuka'))).toBe(false);
    // SUPERADMIN ve el módulo aunque la licencia esté apagada.
    expect(isFeatureEnabled(FEATURES.market, ctx({ role: 'SUPERADMIN', permissions: ['market.read'], modules: { market: false } }))).toBe(true);
  });

  it('Conur TV (administración): licencia radio y cualquier permiso de gestión; el panel del operador no cambia', () => {
    const jefe = { role: 'JEFE_OPERADORES', permissions: ['radio.view', 'radio.panel', 'radio.horas', 'radio.pagos'], modules: { radio: true } };
    expect(isFeatureEnabled(FEATURES.conurtv, ctx(jefe))).toBe(true);
    expect(isFeatureEnabled(FEATURES.conurtv, ctx({ ...jefe, modules: { radio: false } }))).toBe(false);
    expect(isFeatureEnabled(FEATURES.radio, ctx({ ...jefe, modules: { radio: false } }))).toBe(true);
    expect(isFeatureEnabled(FEATURES.conurtv, ctx({ ...jefe, permissions: ['radio.panel'] }))).toBe(false);
    expect(isFeatureEnabled(FEATURES.conurtv, ctx({ ...jefe, permissions: ['radio.pagos'] }))).toBe(true);
    expect(isFeatureEnabled(FEATURES.conurtv, ctx(jefe, 'patuka'))).toBe(false);
    expect(isFeatureEnabled(FEATURES.conurtv, ctx({ role: 'SUPERADMIN', permissions: ['radio.view'], modules: {} }))).toBe(true);
  });

  it('SUPERADMIN pasa la licencia, como en el backend', () => {
    expect(hasModule({ role: 'SUPERADMIN', permissions: [], modules: {} }, 'kitchen')).toBe(true);
    expect(hasModule({ role: 'ADMIN', permissions: [], modules: {} }, 'kitchen')).toBe(false);
  });
});
