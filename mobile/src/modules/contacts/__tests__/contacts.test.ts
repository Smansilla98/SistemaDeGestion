import { fixture } from '@/test/helpers';

import { contactSchema, rowSummary } from '../api';

const data = (name: string) => fixture<{ data: unknown }>(name).data;

describe('contactos (respuestas reales)', () => {
  it('lista paginada anidada en data', () => {
    const page = data('contacts_200') as { data: unknown[]; meta: { total: number } };
    const rows = page.data.map((c) => contactSchema.parse(c));
    expect(rows.map((r) => r.kind)).toEqual(['PROFESOR', 'ALUMNO']);
    expect(page.meta.total).toBe(2);
  });

  it('detalle', () => {
    expect(contactSchema.parse(data('contact_show_200'))).toMatchObject({ id: 2, name: 'Pedro Alumno', email: 'pedro@example.test', tags: [] });
  });

  it('resumen legible de una fila de planilla', () => {
    expect(rowSummary({ nombre: 'Ana', email: 'a@b.c', extra: 'x' })).toBe('Ana · a@b.c');
    expect(rowSummary({ 'Marca temporal': '1/1', Pregunta: 'Sí' })).toBe('1/1 · Sí');
    expect(rowSummary(null)).toBe('');
  });
});
