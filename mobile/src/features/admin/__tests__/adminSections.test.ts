import { visibleAdminSections } from '../sections';

type User = Parameters<typeof visibleAdminSections>[0];
const titles = (u: User) => visibleAdminSections(u).map((s) => s.title);

describe('secciones de administración (permiso y licencia)', () => {
  it('sin usuario no hay secciones', () => {
    expect(visibleAdminSections(null)).toEqual([]);
  });
  it('COORDINADOR con events.read ve eventos solo si la licencia events está activa', () => {
    const coord = { role: 'COORDINADOR', permissions: ['events.read', 'clients.read'], modules: { events: true, catalog: false } };
    expect(titles(coord)).toEqual(['Eventos', 'Actividades recurrentes']);
    expect(titles({ ...coord, modules: { events: false, catalog: false } })).toEqual([]);
  });
  it('gastos fijos dependen de la licencia fixed-expenses', () => {
    const admin = { role: 'ADMIN', permissions: ['expenses.read'], modules: { 'fixed-expenses': true } };
    expect(titles(admin)).toEqual(['Gastos fijos']);
    expect(titles({ ...admin, modules: {} })).toEqual([]);
  });
  it('usuarios no dependen de licencia', () => {
    expect(titles({ role: 'GERENTE', permissions: ['users.read'], modules: {} })).toEqual(['Usuarios']);
  });
  it('SUPERADMIN ve todo', () => {
    expect(visibleAdminSections({ role: 'SUPERADMIN', permissions: [], modules: {} })).toHaveLength(11);
  });
});
