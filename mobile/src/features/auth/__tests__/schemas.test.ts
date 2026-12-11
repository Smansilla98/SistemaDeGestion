import { fixture } from '@/test/helpers';

import { authPayloadSchema, branchSchema, loginFormSchema, userSchema } from '../schemas/auth';

type Envelope = { success: boolean; data: unknown };

describe('schemas de auth contra respuestas reales de Conurbania', () => {
  it.each(['login_admin_200', 'select_branch_200', 'refresh_200', 'login_mozo_200'])('%s', (name) => {
    const parsed = authPayloadSchema.safeParse(fixture<Envelope>(name).data);
    expect(parsed.success).toBe(true);
  });

  it('login de ADMIN con dos sucursales pide elegir', () => {
    const p = authPayloadSchema.parse(fixture<Envelope>('login_admin_200').data);
    expect(p.user.requires_branch_selection).toBe(true);
    expect(p.user.branches.map((b) => b.name)).toEqual(['Restaurante Ejemplo', 'Sucursal Centro']);
    expect(p.user.modules.tables).toBe(true);
    expect(p.user.modules.radio).toBe(false);
    expect(p.user.permissions).toContain('tables.pay');
  });

  it('select-branch deja la sesión atada a la sucursal elegida', () => {
    const p = authPayloadSchema.parse(fixture<Envelope>('select_branch_200').data);
    expect(p.user.restaurant_id).toBe(2);
    expect(p.user.restaurant_name).toBe('Sucursal Centro');
    expect(p.user.requires_branch_selection).toBe(false);
  });

  it('MOZO: una sola sucursal y permisos de Capabilities (incluye cobrar mesa)', () => {
    const p = authPayloadSchema.parse(fixture<Envelope>('login_mozo_200').data);
    expect(p.user.requires_branch_selection).toBe(false);
    expect(p.user.branches).toHaveLength(1);
    expect(p.user.permissions).toEqual(expect.arrayContaining(['orders.write', 'tables.pay', 'cash.write']));
    expect(p.user.permissions).not.toContain('kitchen.read');
  });

  it('/auth/me', () => {
    expect(userSchema.safeParse(fixture<Envelope>('me_admin_200').data).success).toBe(true);
  });

  it('modules vacío serializado por PHP como [] → {}', () => {
    const base = userSchema.parse(fixture<Envelope>('me_admin_200').data);
    expect(userSchema.parse({ ...base, modules: [] }).modules).toEqual({});
  });

  it('branch: is_main 0/1 y address null', () => {
    expect(branchSchema.parse({ id: 3, name: 'X', is_main: 0, address: null })).toEqual({
      id: 3,
      name: 'X',
      is_main: false,
      address: null,
      kind: 'RESTAURANTE',
    });
  });
});

describe('loginFormSchema', () => {
  it('exige usuario y contraseña, recorta espacios', () => {
    expect(loginFormSchema.safeParse({ username: ' ', password: '' }).success).toBe(false);
    expect(loginFormSchema.parse({ username: ' admin ', password: 'x' }).username).toBe('admin');
  });
});
