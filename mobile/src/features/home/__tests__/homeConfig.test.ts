import { FEATURES } from '@/core/features/capabilities';

import { greetingFor, orderFeaturesForRole } from '../homeConfig';

describe('orderFeaturesForRole', () => {
  const all = [FEATURES.users, FEATURES.cash, FEATURES.kitchen, FEATURES.tables];
  it('COCINA tiene la cocina primero', () => {
    expect(orderFeaturesForRole('COCINA', all)[0]?.id).toBe('kitchen');
  });
  it('MOZO: mesas antes que caja', () => {
    const ids = orderFeaturesForRole('MOZO', all).map((f) => f.id);
    expect(ids.indexOf('tables')).toBeLessThan(ids.indexOf('cash'));
  });
  it('roles de comunidad tienen prioridad propia', () => {
    const comunidad = [FEATURES.dashboard, FEATURES.events, FEATURES.contacts, FEATURES.agenda];
    expect(orderFeaturesForRole('MARKETING', comunidad)[0]?.id).toBe('contacts');
    expect(orderFeaturesForRole('ARTISTA', comunidad)[0]?.id).toBe('agenda');
    expect(orderFeaturesForRole('EMPRENDEDOR', comunidad)[0]?.id).toBe('agenda');
    expect(orderFeaturesForRole('INVENTARIO', comunidad)[0]?.id).toBe('agenda');
  });
  it('Mercado y Conur TV primero para quienes los operan', () => {
    const mix = [FEATURES.dashboard, FEATURES.agenda, FEATURES.market, FEATURES.radio, FEATURES.conurtv];
    expect(orderFeaturesForRole('EMPRENDEDOR', mix)[0]?.id).toBe('market');
    expect(orderFeaturesForRole('INVENTARIO', mix)[0]?.id).toBe('market');
    expect(orderFeaturesForRole('JEFE_OPERADORES', mix)[0]?.id).toBe('conurtv');
    expect(orderFeaturesForRole('OPERADOR_RADIO', mix).map((f) => f.id).slice(0, 2)).toEqual(['radio', 'conurtv']);
  });
  it('rol desconocido conserva todo', () => {
    expect(orderFeaturesForRole('X', all)).toHaveLength(4);
  });
});

describe('greetingFor', () => {
  it.each([
    [9, 'Buen día'],
    [15, 'Buenas tardes'],
    [22, 'Buenas noches'],
  ])('%p h → %p', (h, g) => {
    expect(greetingFor(new Date(2026, 11, 10, h))).toBe(g);
  });
});
