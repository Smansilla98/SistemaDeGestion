import { workshopsApi } from '@/features/workshops/api';

import { done, expectError, loginAs, ok } from './harness';

/** Requiere SEED=mobile/scripts/e2e/seed-comunidad.php. */
(async () => {
  await loginAs('admin', 'admin123');
  const [w] = await workshopsApi.list();
  ok('lista de talleres', w?.name === 'Percusión');
  const today = new Date().toISOString().slice(0, 10);
  const to = new Date(Date.now() + 21 * 864e5).toISOString().slice(0, 10);
  const gen = await workshopsApi.generateSessions(w!.id, today, to);
  ok('generar clases', gen.data.created > 0, `creadas ${gen.data.created}`);
  const again = await workshopsApi.generateSessions(w!.id, today, to);
  ok('generar de nuevo no duplica', again.data.created === 0, `creadas ${again.data.created}`);
  await expectError('rango invertido', () => workshopsApi.generateSessions(w!.id, to, today), 'VALIDATION_ERROR');
  const detail = await workshopsApi.show(w!.id);
  ok('detalle con clases', detail.sessions.length >= gen.data.created);

  const contacts = await workshopsApi.contacts(w!.id);
  const pedro = contacts.find((c) => c.name === 'Pedro Alumno')!;
  const en = await workshopsApi.enroll(w!.id, { contactId: pedro.id });
  ok('inscribir contacto existente', en.data.status === 'ACTIVA', en.message);
  const nuevo = await workshopsApi.enroll(w!.id, { name: 'Vecina Nueva', phone: '1155556666' });
  ok('inscribir persona nueva (crea contacto)', nuevo.data.name === 'Vecina Nueva');
  await workshopsApi.updateEnrollment(w!.id, { id: nuevo.data.id, name: 'Vecina Nueva', phone: '1155556666', status: 'ACTIVA', note: 'Trae tambor' });
  const ens = await workshopsApi.enrollments(w!.id);
  ok('editar inscripción', ens.enrollments.find((e) => e.id === nuevo.data.id)?.note === 'Trae tambor');
  await workshopsApi.cancelEnrollment(w!.id, nuevo.data.id);
  ok('dar de baja', (await workshopsApi.enrollments(w!.id)).enrollments.find((e) => e.id === nuevo.data.id)?.status === 'CANCELADA');
  await workshopsApi.deleteEnrollment(w!.id, nuevo.data.id);
  ok('eliminar inscripción', !(await workshopsApi.enrollments(w!.id)).enrollments.some((e) => e.id === nuevo.data.id));

  const s0 = detail.sessions.find((s) => s.date >= today && s.status === 'PROGRAMADA')!;
  const att = await workshopsApi.attendance(w!.id, s0.id);
  ok('planilla de asistencia con inscriptos', att.students.some((s) => s.contact_id === pedro.id));
  const saved = await workshopsApi.saveAttendance(w!.id, s0.id, { [pedro.id]: 'PRESENTE' });
  ok('guardar asistencia', saved.data.saved === 1);
  ok('asistencia persistida', (await workshopsApi.attendance(w!.id, s0.id)).students.find((s) => s.contact_id === pedro.id)?.status === 'PRESENTE');

  const s1 = detail.sessions.filter((s) => s.date > s0.date && s.status === 'PROGRAMADA')[0]!;
  await expectError('reprogramar con fin antes del inicio', () => workshopsApi.rescheduleSession(w!.id, s1.id, { date: s1.date, start: '20:00', end: '19:00' }), 'VALIDATION_ERROR');
  await workshopsApi.rescheduleSession(w!.id, s1.id, { date: s1.date, start: '19:00', end: '21:00' });
  const s1b = (await workshopsApi.show(w!.id)).sessions.find((s) => s.id === s1.id)!;
  ok('reprogramar clase', s1b.start === '19:00' && s1b.status === 'REPROGRAMADA', JSON.stringify(s1b));
  await workshopsApi.cancelSession(w!.id, s1.id, 'Feriado');
  ok('suspender clase', (await workshopsApi.show(w!.id)).sessions.find((s) => s.id === s1.id)?.status === 'CANCELADA');

  const ev = await workshopsApi.saveEvaluation(w!.id, null, { contactId: pedro.id, title: 'Muestra', grade: '9', evaluatedOn: today });
  ok('registrar evaluación', (ev.data as { title: string }).title === 'Muestra');
  const evId = (ev.data as { id: number }).id;
  await workshopsApi.saveEvaluation(w!.id, evId, { contactId: pedro.id, title: 'Muestra final', grade: '10', evaluatedOn: today });
  ok('editar evaluación', (await workshopsApi.evaluations(w!.id)).find((e) => e.id === evId)?.grade === '10');
  await expectError('evaluar a alguien no inscripto', () => workshopsApi.saveEvaluation(w!.id, null, { contactId: 999999, title: 'X', evaluatedOn: today }), 'VALIDATION_ERROR');
  await workshopsApi.deleteEvaluation(w!.id, evId);
  ok('eliminar evaluación', !(await workshopsApi.evaluations(w!.id)).some((e) => e.id === evId));

  const ag = await workshopsApi.agenda(today, 21);
  const items = ag.days.flatMap((d) => d.items);
  ok('agenda con clases y sin emisiones de radio', items.some((i) => i.kind === 'Clase') && !items.some((i) => i.kind === 'Emisión'), items.map((i) => i.kind).join(','));
  ok('la clase suspendida figura tachada', items.some((i) => i.kind === 'Clase' && i.cancelled));

  await loginAs('mozo', 'mozo123');
  await expectError('el mozo no ve talleres', () => workshopsApi.list(), 'FORBIDDEN');
  done();
})().catch((e) => {
  console.error(e);
  process.exit(1);
});
