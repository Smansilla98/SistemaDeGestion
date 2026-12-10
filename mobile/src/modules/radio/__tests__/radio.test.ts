import { z } from 'zod';

import { fixture } from '@/test/helpers';

import { radioAgendaSchema, radioAvisoSchema } from '../api';

const data = (name: string) => fixture<{ data: unknown }>(name).data;

describe('panel del operador (respuestas reales)', () => {
  it('agenda con emisiones, compañeros, disponibilidad y banco de horas', () => {
    const a = radioAgendaSchema.parse(data('radio_agenda_200'));
    expect(a.operador).toEqual({ id: 1, name: 'Ana' });
    expect(a.emisiones[0]).toMatchObject({ program: 'Vinilos del sur', start: '18:00', companeros: ['Luis'], cancelled: false });
    expect(a.disponibilidad[0]).toMatchObject({ dia: 'Lunes', desde: '09:00', hasta: '12:00' });
    expect(a.banco).toMatchObject({ horas: '1:00', monto: 300000, pendiente: 300000 });
    expect(a.banco!.filas[0]).toMatchObject({ task: 'Video (emisión)', amount: 300000, paid: false });
  });

  it('cuenta sin operador vinculado: operador y banco nulos', () => {
    const a = radioAgendaSchema.parse({ operador: null, emisiones: [], disponibilidad: [], programas: [], banco: null });
    expect(a.operador).toBeNull();
    expect(a.banco).toBeNull();
  });

  it('avisos', () => {
    const list = z.array(radioAvisoSchema).parse(data('radio_avisos_200'));
    expect(list[0]).toMatchObject({ title: 'Te asignaron una emisión', read: false, trigger: 'ASIGNACION' });
  });
});
