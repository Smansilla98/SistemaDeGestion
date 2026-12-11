import { z } from 'zod';

import { zList } from '@/core/schemas/common';
import { fixture } from '@/test/helpers';

import { fullMatrix, permissionKeys, permissionModulesSchema, userMatrixSchema, userSchema } from '../../users/api';
import { adminApi, fixedExpenseSchema, formValues, paymentConfigSchema } from '../api';
import { validateCrud } from '../components/CrudScreen';

const data = (name: string) => fixture<{ data: unknown }>(name).data;

describe('usuarios y permisos (respuestas reales)', () => {
  it('lista paginada de usuarios', () => {
    const users = zList(userSchema).parse(data('users_200'));
    expect(users.map((u) => u.username)).toContain('caja');
  });
  it('módulos, roles y matriz por rol', () => {
    const m = permissionModulesSchema.parse(data('permission_modules_200'));
    expect(m.roles).toContain('MOZO');
    expect(m.matrix_by_role['tables.view']!.MOZO).toBe(true);
    expect(m.action_labels.attendance).toBe('Tomar asistencia');
  });
  it('matriz de un usuario; overrides vacíos vienen como []', () => {
    const u = userMatrixSchema.parse(data('permission_user_matrix_200'));
    expect(u.user.role).toBe('MOZO');
    expect(u.overrides).toEqual({});
    expect(u.matrix['orders.create']).toBe(true);
  });
  it('se manda la matriz completa (lo que falta = false)', () => {
    const modules = [{ key: 'tables', label: 'Mesas', actions: ['view', 'create'] }];
    expect(permissionKeys(modules)).toEqual(['tables.view', 'tables.create']);
    expect(fullMatrix(modules, { 'tables.view': true, 'otro.x': true })).toEqual({ 'tables.view': true, 'tables.create': false });
  });
});

describe('ABM de administración', () => {
  it('medios de cobro', () => {
    const p = z.array(paymentConfigSchema).parse(data('payment_configs_200'));
    expect(p[0]).toMatchObject({ type: 'EFECTIVO', label: 'Efectivo', is_active: true });
  });
  it('gasto fijo en centavos y formulario', () => {
    const f = fixedExpenseSchema.parse({ id: 1, name: 'Alquiler', type: 'GASTO', category: 'Local', amount: '150000.50', frequency: 'MENSUAL', start_date: '2026-01-01T00:00:00-03:00', is_active: 1 });
    expect(f.amount).toBe(15000050);
    expect(formValues.fixedExpense(f)).toMatchObject({ amount: 15000050, start_date: '2026-01-01', type: 'GASTO' });
  });
  it('validación local de campos', () => {
    const fields = [
      { key: 'name', label: 'Nombre', type: 'text' as const, required: true },
      { key: 'date', label: 'Fecha', type: 'date' as const },
      { key: 'time', label: 'Hora', type: 'time' as const },
      { key: 'n', label: 'N', type: 'number' as const },
    ];
    expect(validateCrud(fields, { name: ' ', date: '10/12/2026', time: '25:00', n: '1.5' })).toEqual({ name: 'Requerido', date: 'Usá AAAA-MM-DD', time: 'Usá HH:MM', n: 'Número entero' });
    expect(validateCrud(fields, { name: 'Ok', date: '2026-12-10', time: '20:30', n: '3' })).toEqual({});
  });
  it('expone los ABM esperados', () => {
    expect(Object.keys(adminApi)).toEqual(expect.arrayContaining(['saveClient', 'saveEvent', 'saveRecurring', 'saveFixedExpense', 'saveRegister', 'savePaymentConfig']));
  });
});
