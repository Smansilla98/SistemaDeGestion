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

describe('inicio de administración en Patuka', () => {
  it('después del resumen vienen agenda, talleres y contactos, antes que la barra', () => {
    const ids = orderFeaturesForRole('ADMIN', Object.values(FEATURES)).map((f) => f.id);
    expect(ids.slice(0, 4)).toEqual(['dashboard', 'agenda', 'workshops', 'contacts']);
    expect(ids.indexOf('contacts')).toBeLessThan(ids.indexOf('tables'));
  });
});
