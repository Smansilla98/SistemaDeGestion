import { adminApi } from '@/features/admin/api';
import { usersApi } from '@/features/users/api';

import { done, expectError, loginAs, ok } from './harness';

(async () => {
  await loginAs('admin', 'admin123');
  // Usuarios
  const created = await usersApi.create({ name: 'Moza Nueva', username: 'moza_e2e', email: '', password: 'secreta123', role: 'MOZO', isActive: true });
  ok('crear usuario', created.data.username === 'moza_e2e');
  await expectError('usuario repetido', () => usersApi.create({ name: 'X', username: 'moza_e2e', password: 'secreta123', role: 'MOZO', isActive: true }), 'VALIDATION_ERROR');
  await usersApi.update(created.data.id, { name: 'Moza Nueva', username: 'moza_e2e', role: 'CAJERO', isActive: true });
  ok('editar rol', (await usersApi.show(created.data.id)).role === 'CAJERO');
  await expectError('la contraseña temporal es sólo del superadmin', () => usersApi.resetPassword(created.data.id), 'FORBIDDEN');
  await usersApi.update(created.data.id, { name: 'Moza Nueva', username: 'moza_e2e', role: 'CAJERO', isActive: true, password: 'otraClave99' });
  await loginAs('moza_e2e', 'otraClave99');
  ok('el admin le cambia la contraseña y ingresa', true);
  await usersApi.list().then(
    () => ok('cajero no administra usuarios', false, 'no falló'),
    (e: { status?: number }) => ok('cajero no administra usuarios', e.status === 403, String(e.status)),
  );

  // Permisos por usuario y por rol
  await loginAs('admin', 'admin123');
  const um = await usersApi.userMatrix(created.data.id);
  ok('matriz del usuario', um.user.role === 'CAJERO' && Object.keys(um.matrix).length > 10);
  const extra = Object.keys(um.matrix).find((k) => !um.matrix[k])!;
  await usersApi.saveUserPermissions(created.data.id, um.modules, { ...um.matrix, [extra]: true });
  const um2 = await usersApi.userMatrix(created.data.id);
  ok('excepción por usuario', um2.matrix[extra] === true && extra in um2.overrides, `${extra} ${JSON.stringify(um2.overrides)}`);
  await usersApi.saveUserPermissions(created.data.id, um.modules, um.matrix);
  ok('volver al rol quita la excepción', Object.keys((await usersApi.userMatrix(created.data.id)).overrides).length === 0);
  const mods = await usersApi.modules();
  const before = Object.fromEntries(Object.entries(mods.matrix_by_role).map(([k, r]) => [k, !!r.COCINA]));
  await usersApi.saveRolePermissions('COCINA', mods.modules, { ...before, 'stock.view': true });
  ok('permiso por rol', (await usersApi.modules()).matrix_by_role['stock.view']!.COCINA === true);
  await usersApi.saveRolePermissions('COCINA', mods.modules, before);
  await usersApi.remove(created.data.id);
  await expectError('usuario eliminado', () => usersApi.show(created.data.id), 'NOT_FOUND');

  // Clientes, eventos, recurrentes, gastos
  await adminApi.saveClient(null, { name: 'Club Social', phone: '1144', email: 'club@x.test', notes: '' });
  const client = (await adminApi.clients()).find((c) => c.name === 'Club Social')!;
  ok('crear cliente', !!client);
  await adminApi.saveClient(client.id, { name: 'Club Social y Deportivo', phone: '1144', email: '', notes: 'Paga a fin de mes' });
  ok('editar cliente', (await adminApi.clients()).find((c) => c.id === client.id)?.notes === 'Paga a fin de mes');
  await adminApi.deleteClient(client.id);
  ok('eliminar cliente', !(await adminApi.clients()).some((c) => c.id === client.id));

  await adminApi.saveEvent(null, { name: 'Peña', date: '2026-12-20', time: '21:00', expected_attendance: '80', status: 'PROGRAMADO', description: '' });
  const ev = (await adminApi.events()).find((e) => e.name === 'Peña')!;
  ok('crear evento', ev?.date?.slice(0, 10) === '2026-12-20', JSON.stringify(ev));
  await adminApi.saveEvent(ev.id, { name: 'Peña', date: '2026-12-20', time: '21:00', expected_attendance: '80', status: 'CANCELADO', description: '' });
  ok('editar evento', (await adminApi.events()).find((e) => e.id === ev.id)?.status === 'CANCELADO');
  await adminApi.deleteEvent(ev.id);

  await expectError('recurrente con fin antes del inicio', () => adminApi.saveRecurring(null, { name: 'Milonga', day_of_week: 'FRIDAY', start_time: '20:00', start_date: '2026-12-10', end_date: '2026-12-01', is_active: true }), 'VALIDATION_ERROR');
  await adminApi.saveRecurring(null, { name: 'Milonga', day_of_week: 'FRIDAY', start_time: '20:00', end_time: '23:00', is_active: true });
  const rec = (await adminApi.recurring()).find((r) => r.name === 'Milonga')!;
  ok('crear actividad recurrente', rec?.day_of_week === 'FRIDAY');
  await adminApi.deleteRecurring(rec.id);

  await expectError('categoría inválida da 422', () => adminApi.saveFixedExpense(null, { name: 'X', type: 'GASTO', category: 'GENERAL', amount: 100, frequency: 'MENSUAL', start_date: '2026-01-01', is_active: true }), 'VALIDATION_ERROR');
  await adminApi.saveFixedExpense(null, { name: 'Alquiler', type: 'GASTO', category: 'ALQUILER', amount: 25000050, frequency: 'MENSUAL', due_day: '10', start_date: '2026-01-01', is_active: true });
  const fx = (await adminApi.fixedExpenses()).find((f) => f.name === 'Alquiler')!;
  ok('gasto fijo en centavos', fx?.amount === 25000050, JSON.stringify(fx));
  await adminApi.deleteFixedExpense(fx.id);

  // Cajas y medios de cobro
  await adminApi.saveRegister(null, { name: 'Barra', is_active: true });
  const reg = (await adminApi.registers()).find((r) => r.name === 'Barra')!;
  await adminApi.saveRegister(reg.id, { name: 'Barra', is_active: false });
  ok('caja inactiva sigue en gestión', (await adminApi.registers()).find((r) => r.id === reg.id)?.is_active === false);
  await adminApi.deleteRegister(reg.id);
  await adminApi.savePaymentConfig(null, 'QR', { label: 'QR', alias: 'patuka.qr', is_active: true });
  const qr = (await adminApi.paymentConfigs()).find((p) => p.type === 'QR')!;
  ok('configurar QR', qr?.alias === 'patuka.qr' && qr.is_active, JSON.stringify(qr));
  await adminApi.disablePaymentConfig(qr.id!);
  ok('desactivar medio', (await adminApi.paymentConfigs()).find((p) => p.type === 'QR')?.is_active === false);
  await expectError('Mercado Pago no existe en Patuka', () => adminApi.savePaymentConfig(null, 'MERCADOPAGO', { label: 'MP', is_active: true }), 'VALIDATION_ERROR');
  done();
})().catch((e) => {
  console.error(e);
  process.exit(1);
});
