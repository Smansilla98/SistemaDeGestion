import { z } from 'zod';

import { fixture } from '@/test/helpers';

import { addDays, agendaSchema, attendanceSchema, dayLabel, evaluationSchema, isHhMm, isIsoDate, workshopDetailSchema, workshopSchema } from '../api';

const data = (name: string) => fixture<{ data: unknown }>(name).data;

describe('talleres (respuestas reales)', () => {
  it('lista y detalle con clases', () => {
    const [w] = z.array(workshopSchema).parse(data('workshops_200'));
    expect(w).toMatchObject({ name: 'Percusión', status: 'EN_CURSO', capacity: 10, schedules: ['Lunes 18:00–20:00', 'Miércoles 18:00–20:00'] });
    const d = workshopDetailSchema.parse(data('workshop_show_200'));
    expect(d.description).toBe('Taller inicial');
    expect(d.sessions[0]).toMatchObject({ date: '2026-12-14', start: '18:00', status: 'PROGRAMADA', attendance_taken: false });
  });

  it('inscripciones, asistencia y evaluaciones', () => {
    const e = data('workshop_enrollments_200') as { enrollments: unknown[] };
    expect(e.enrollments).toHaveLength(1);
    const a = attendanceSchema.parse(data('workshop_attendance_200'));
    expect(Object.keys(a.statuses)).toEqual(['PRESENTE', 'TARDE', 'AUSENTE', 'JUSTIFICADA']);
    expect(a.students[0]).toEqual({ contact_id: 2, name: 'Pedro Alumno', status: null });
    expect(z.array(evaluationSchema).parse(data('workshop_evaluations_200'))[0]).toMatchObject({ title: 'Parcial', grade: '8' });
  });

  it('agenda agrupada por día con clases suspendidas', () => {
    const a = agendaSchema.parse(data('agenda_200'));
    expect(a.days[0]!.items[0]).toMatchObject({ kind: 'Emisión', title: 'Conur TV · Vinilos del sur' });
    expect(a.days[1]!.items[0]).toMatchObject({ kind: 'Clase', cancelled: true });
  });
});

describe('fechas sin zona horaria', () => {
  it('addDays cruza meses y años', () => {
    expect(addDays('2026-12-25', 14)).toBe('2027-01-08');
    expect(addDays('2026-03-01', -1)).toBe('2026-02-28');
  });
  it('dayLabel', () => expect(dayLabel('2026-12-14')).toBe('lunes 14/12'));
  it('validaciones', () => {
    expect(isIsoDate('2026-12-14')).toBe(true);
    expect(isIsoDate('14/12/2026')).toBe(false);
    expect(isHhMm('18:30')).toBe(true);
    expect(isHhMm('25:00')).toBe(false);
  });
});
