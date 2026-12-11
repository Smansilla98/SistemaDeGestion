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
