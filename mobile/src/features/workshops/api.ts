import { z } from 'zod';

import { zBool, zNum, zStr } from '@/core/schemas/common';
import { http } from '@/services/api/http';

/** Talleres, clases, asistencia, inscripciones, evaluaciones y agenda (`CommunityOpsController`, `WorkshopOpsController`). */

export const WORKSHOP_STATUS: Record<string, string> = { PROPUESTA: 'Propuesta', ABIERTO: 'Inscripción abierta', EN_CURSO: 'En curso', CERRADO: 'Cerrado', FINALIZADO: 'Finalizado' };
export const SESSION_STATUS: Record<string, string> = { PROGRAMADA: 'Programada', CANCELADA: 'Suspendida', REPROGRAMADA: 'Reprogramada' };
export const ENROLLMENT_STATUS: Record<string, string> = { ACTIVA: 'Activa', EN_ESPERA: 'Lista de espera', CANCELADA: 'Cancelada', FINALIZADA: 'Finalizada' };

export const workshopSchema = z.looseObject({
  id: z.number(),
  name: z.string(),
  status: z.string(),
  room: zStr,
  teacher: zStr,
  schedules: z.array(z.string()).catch([]),
  capacity: z.number().nullable().catch(null),
  active_count: zNum.catch(0),
});
export type Workshop = z.infer<typeof workshopSchema>;

export const sessionSchema = z.looseObject({
  id: z.number(),
  date: z.string(),
  start: zStr,
  end: zStr,
  status: z.string(),
  note: zStr,
  attendance_taken: zBool.catch(false),
});
export type WorkshopSession = z.infer<typeof sessionSchema>;

export const workshopDetailSchema = workshopSchema.extend({ description: zStr, sessions: z.array(sessionSchema).catch([]) });

export const enrollmentSchema = z.looseObject({
  id: z.number(),
  contact_id: z.number(),
  name: z.string(),
  phone: zStr,
  email: zStr,
  status: z.string(),
  status_label: zStr,
  waitlist_position: z.number().nullable().catch(null),
  enrolled_at: zStr,
  note: zStr,
});
export type Enrollment = z.infer<typeof enrollmentSchema>;

const enrollmentsSchema = z.looseObject({ capacity: z.number().nullable().catch(null), active_count: zNum.catch(0), enrollments: z.array(enrollmentSchema).catch([]) });

export const attendanceSchema = z.looseObject({
  session: z.looseObject({ id: z.number(), date: z.string(), start: zStr, status: z.string() }),
  statuses: z.record(z.string(), z.string()),
  students: z.array(z.looseObject({ contact_id: z.number(), name: z.string(), status: z.string().nullable() })).catch([]),
});
export type Attendance = z.infer<typeof attendanceSchema>;

export const evaluationSchema = z.looseObject({
  id: z.number(),
  contact_id: z.number(),
  contact_name: z.string(),
  title: z.string(),
  grade: zStr,
  comment: zStr,
  evaluated_on: z.string(),
});
export type Evaluation = z.infer<typeof evaluationSchema>;

export const agendaSchema = z.looseObject({
  from: z.string(),
  to: z.string(),
  days: z
    .array(
      z.looseObject({
        date: z.string(),
        items: z.array(z.looseObject({ time: zStr, kind: zStr, type: zStr, title: z.string(), detail: zStr, cancelled: zBool, category: zStr, color: zStr })).catch([]),
      }),
    )
    .catch([]),
});
export type Agenda = z.infer<typeof agendaSchema>;

const W = (id: number) => `/workshops/${id}`;
const blank = (v?: string | null) => (v && v.trim() ? v.trim() : null);

export type EnrollInput = { contactId: number } | { name: string; phone?: string; email?: string; note?: string };
export type EvaluationInput = { contactId: number; title: string; grade?: string; comment?: string; evaluatedOn: string };

export const workshopsApi = {
  list: () => http.get('/workshops', z.array(workshopSchema)),
  show: (id: number) => http.get(W(id), workshopDetailSchema),
  generateSessions: (id: number, from: string, to: string) => http.send('POST', `${W(id)}/sessions/generate`, { from, to }, z.looseObject({ created: zNum })),
  rescheduleSession: (id: number, sessionId: number, v: { date: string; start: string; end: string; note?: string }) =>
    http.send('PUT', `${W(id)}/sessions/${sessionId}`, { action: 'reschedule', date: v.date, start_time: v.start, end_time: v.end, note: blank(v.note) }, z.unknown()),
  cancelSession: (id: number, sessionId: number, note?: string) => http.send('PUT', `${W(id)}/sessions/${sessionId}`, { action: 'cancel', note: blank(note) }, z.unknown()),
  attendance: (id: number, sessionId: number) => http.get(`${W(id)}/sessions/${sessionId}/attendance`, attendanceSchema),
  saveAttendance: (id: number, sessionId: number, statuses: Record<number, string>) =>
    http.send('POST', `${W(id)}/sessions/${sessionId}/attendance`, { statuses }, z.looseObject({ saved: zNum, alerts: zNum.catch(0) })),
  contacts: (id: number) => http.get(`${W(id)}/contacts`, z.array(z.looseObject({ id: z.number(), name: z.string(), kind: zStr }))),
  enrollments: (id: number) => http.get(`${W(id)}/enrollments`, enrollmentsSchema),
  enroll: (id: number, input: EnrollInput) =>
    http.send(
      'POST',
      `${W(id)}/enrollments`,
      'contactId' in input ? { contact_id: input.contactId } : { new_name: input.name.trim(), new_phone: blank(input.phone), new_email: blank(input.email), note: blank(input.note) },
      enrollmentSchema.extend({ message: zStr }),
    ),
  updateEnrollment: (id: number, e: { id: number; name: string; phone?: string | null; email?: string | null; status: string; note?: string | null }) =>
    http.send('PUT', `${W(id)}/enrollments/${e.id}`, { name: e.name.trim(), phone: blank(e.phone), email: blank(e.email), status: e.status, note: blank(e.note) }, z.unknown()),
  cancelEnrollment: (id: number, enrollmentId: number) => http.send('POST', `${W(id)}/enrollments/${enrollmentId}/cancel`, {}, z.unknown()),
  deleteEnrollment: (id: number, enrollmentId: number) => http.send('DELETE', `${W(id)}/enrollments/${enrollmentId}`, undefined, z.unknown()),
  evaluations: (id: number) => http.get(`${W(id)}/evaluations`, z.array(evaluationSchema)),
  saveEvaluation: (id: number, evaluationId: number | null, v: EvaluationInput) => {
    const body = { contact_id: v.contactId, title: v.title.trim(), grade: blank(v.grade), comment: blank(v.comment), evaluated_on: v.evaluatedOn };
    return evaluationId ? http.send('PUT', `${W(id)}/evaluations/${evaluationId}`, body, z.unknown()) : http.send('POST', `${W(id)}/evaluations`, body, evaluationSchema);
  },
  deleteEvaluation: (id: number, evaluationId: number) => http.send('DELETE', `${W(id)}/evaluations/${evaluationId}`, undefined, z.unknown()),
  agenda: (desde: string, dias = 14) => http.get('/agenda', agendaSchema, { query: { desde, dias } }),
};

export const isIsoDate = (s: string) => /^\d{4}-\d{2}-\d{2}$/.test(s) && !Number.isNaN(Date.parse(s));
export const isHhMm = (s: string) => /^([01]\d|2[0-3]):[0-5]\d$/.test(s);

export function addDays(iso: string, days: number): string {
  const [y, m, d] = iso.split('-').map(Number);
  const dt = new Date(Date.UTC(y!, m! - 1, d! + days));
  return dt.toISOString().slice(0, 10);
}

const DIAS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
/** "lunes 14/12" a partir de AAAA-MM-DD (sin zona horaria). */
export function dayLabel(iso: string): string {
  const [y, m, d] = iso.split('-').map(Number);
  const wd = new Date(Date.UTC(y!, m! - 1, d!)).getUTCDay();
  return `${DIAS[wd]} ${String(d).padStart(2, '0')}/${String(m).padStart(2, '0')}`;
}
