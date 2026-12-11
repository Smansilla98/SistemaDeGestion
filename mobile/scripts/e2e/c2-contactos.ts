import { contactsApi } from '@/modules/contacts/api';

import { done, expectError, loginAs, ok } from './harness';

/** Requiere SEED=mobile/scripts/e2e/seed-comunidad.php. */
(async () => {
  // PROFESOR no tiene contacts.read en config/rbac.php de Patuka.
  await loginAs('profe', 'profe123');
  await expectError('el profesor no ve contactos', () => contactsApi.list({}), 'FORBIDDEN');

  await loginAs('admin', 'admin123');
  const list = await contactsApi.list({ q: 'pedro' });
  ok('buscar contactos', list.data.length === 1 && list.data[0]!.name === 'Pedro Alumno', JSON.stringify(list.data.map((c) => c.name)));
  const profes = await contactsApi.list({ kind: 'PROFESOR' });
  ok('filtrar por tipo', profes.data.length > 0 && profes.data.every((c) => c.kind === 'PROFESOR'));
  const created = await contactsApi.save(null, { name: 'Nueva Vecina', kind: 'PUBLICO', phone: '1144445555', email: '' });
  ok('crear contacto', created.data.name === 'Nueva Vecina');
  await expectError('email inválido', () => contactsApi.save(null, { name: 'X', kind: 'PUBLICO', email: 'no-es-email' }), 'VALIDATION_ERROR');
  const updated = await contactsApi.save(created.data.id, { name: 'Nueva Vecina', kind: 'ALUMNO', notes: 'Percusión' });
  ok('editar contacto', updated.data.kind === 'ALUMNO' && updated.data.notes === 'Percusión');
  await contactsApi.remove(created.data.id);
  await expectError('contacto eliminado', () => contactsApi.show(created.data.id), 'NOT_FOUND');
  await expectError('formulario con enlace que no es de Google', () => contactsApi.createForm({ name: 'F', target: 'CONTACTOS', sheet_url: 'https://example.com/x' }), 'VALIDATION_ERROR');
  ok('lista de formularios', Array.isArray(await contactsApi.forms()));
  done();
})().catch((e) => {
  console.error(e);
  process.exit(1);
});
