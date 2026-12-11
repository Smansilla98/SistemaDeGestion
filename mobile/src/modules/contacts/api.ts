import { z } from 'zod';

import { zBool, zNum, zStr } from '@/core/schemas/common';
import { http } from '@/services/api/http';

/** Contactos y formularios vinculados (`ContactOpsController`, `FormsOpsController`). */

export const CONTACT_KINDS: Record<string, string> = {
  ALUMNO: 'Alumno',
  PROFESOR: 'Profesor',
  ARTISTA: 'Artista',
  EMPRENDEDOR: 'Emprendedor',
  CLIENTE: 'Cliente',
  PROVEEDOR: 'Proveedor',
  PARTICIPANTE: 'Participante de eventos',
  PUBLICO: 'Público general',
};

export const FORM_TARGETS: Record<string, string> = {
  ALUMNOS: 'Inscripciones a talleres',
  TALLERISTAS: 'Propuestas de talleristas',
  CONTACTOS: 'Contactos',
  AGENDA: 'Actividades para la agenda',
};

const named = z.array(z.looseObject({ id: z.number(), name: z.string() })).catch([]);

export const contactSchema = z.looseObject({
  id: z.number(),
  name: z.string(),
  alias: zStr,
  kind: z.string(),
  kind_label: zStr,
  email: zStr,
  phone: zStr,
  document: zStr,
  birth_date: zStr,
  notes: zStr,
  accepts_marketing: zBool,
  is_active: zBool,
  tags: named,
  groups: named,
});
export type Contact = z.infer<typeof contactSchema>;

const contactPageSchema = z.looseObject({
  data: z.array(contactSchema),
  meta: z.looseObject({ current_page: zNum, last_page: zNum, total: zNum }).optional(),
});

export type ContactInput = {
  name: string;
  kind: string;
  alias?: string | null;
  email?: string | null;
  phone?: string | null;
  document?: string | null;
  birth_date?: string | null;
  notes?: string | null;
  accepts_marketing?: boolean;
};

export const formSourceSchema = z.looseObject({
  id: z.number(),
  name: z.string(),
  target: z.string(),
  target_label: zStr,
  sheet_url: zStr,
  is_active: zBool,
  auto_sync: zBool,
  last_synced_at: zStr,
  last_error: zStr,
  pending_count: zNum.catch(0),
  imported_count: zNum.catch(0),
  error_count: zNum.catch(0),
});
export type FormSource = z.infer<typeof formSourceSchema>;

export const FORM_ROW_STATUSES = ['IMPORTADA', 'ERROR', 'OMITIDA'] as const;

const formDetailSchema = z.looseObject({
  source: formSourceSchema,
  counts: z.preprocess((v) => (Array.isArray(v) ? {} : v), z.record(z.string(), zNum)).catch({}),
  rows: z.array(z.looseObject({ id: z.number(), status: z.string(), message: zStr, contact_id: z.number().nullable().optional(), data: z.unknown() })).catch([]),
  rows_meta: z.looseObject({ current_page: zNum, last_page: zNum, total: zNum }).optional(),
});
export type FormDetail = z.infer<typeof formDetailSchema>;

const clean = (v?: string | null) => (v && v.trim() ? v.trim() : null);

export const contactsApi = {
  list: (params: { q?: string; kind?: string | null; page?: number }) =>
    http.get('/contacts', contactPageSchema, { query: { q: params.q || undefined, kind: params.kind ?? undefined, page: params.page } }),
  show: (id: number) => http.get(`/contacts/${id}`, contactSchema),
  save: (id: number | null, input: ContactInput) => {
    const body = {
      name: input.name.trim(),
      kind: input.kind,
      alias: clean(input.alias),
      email: clean(input.email),
      phone: clean(input.phone),
      document: clean(input.document),
      birth_date: clean(input.birth_date),
      notes: clean(input.notes),
      accepts_marketing: input.accepts_marketing ?? false,
    };
    return id ? http.send('PUT', `/contacts/${id}`, body, contactSchema) : http.send('POST', '/contacts', body, contactSchema);
  },
  remove: (id: number) => http.send('DELETE', `/contacts/${id}`, undefined, z.unknown()),
  forms: () => http.get('/forms', z.array(formSourceSchema)),
  form: (id: number, estado?: string | null) => http.get(`/forms/${id}`, formDetailSchema, { query: { estado: estado ?? undefined } }),
  createForm: (body: { name: string; target: string; sheet_url: string; contact_kind?: string | null; tags?: string; auto_sync?: boolean }) =>
    http.send('POST', '/forms', { ...body, contact_kind: body.contact_kind || undefined, tags: body.tags?.trim() || undefined }, formSourceSchema),
  syncForm: (id: number) => http.send('POST', `/forms/${id}/sync`, {}, z.unknown(), { timeoutMs: 60_000 }),
  deleteForm: (id: number) => http.send('DELETE', `/forms/${id}`, undefined, z.unknown()),
};

/** Texto legible de una fila importada (`data` es el registro de la planilla). */
export function rowSummary(data: unknown): string {
  if (!data || typeof data !== 'object') return '';
  const rec = data as Record<string, unknown>;
  const pick = ['name', 'nombre', 'email', 'phone', 'telefono'].map((k) => rec[k]).filter((v) => typeof v === 'string' && v.trim());
  if (pick.length) return pick.join(' · ');
  return Object.values(rec)
    .filter((v) => typeof v === 'string' && v.trim())
    .slice(0, 3)
    .join(' · ');
}
