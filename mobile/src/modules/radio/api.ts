import { z } from 'zod';

import { zBool, zMoney, zNum, zStr } from '@/core/schemas/common';
import { http } from '@/services/api/http';

/** Panel del operador de Conur TV (`RadioOpsController`, `RadioPanelService`). */

export const radioAgendaSchema = z.looseObject({
  operador: z.looseObject({ id: z.number(), name: z.string() }).nullable(),
  emisiones: z
    .array(
      z.looseObject({
        id: z.number(),
        date: z.string(),
        start: z.string(),
        end: z.string(),
        program: z.string(),
        host: zStr,
        status: z.string(),
        cancelled: zBool,
        companeros: z.array(z.string()).catch([]),
        notes: zStr,
      }),
    )
    .catch([]),
  disponibilidad: z.array(z.looseObject({ weekday: zNum, dia: z.string(), desde: z.string(), hasta: z.string() })).catch([]),
  programas: z.array(z.looseObject({ id: z.number(), name: z.string(), host: zStr, duration_minutes: zNum })).catch([]),
  banco: z
    .looseObject({
      mes: z.string(),
      horas: z.string(),
      monto: zMoney,
      pendiente: zMoney,
      filas: z.array(z.looseObject({ date: z.string(), task: z.string(), program: zStr, start: z.string(), end: z.string(), horas: z.string(), amount: zMoney, paid: zBool })).catch([]),
      pagos: z.array(z.looseObject({ id: z.number(), numero: zStr, concept: zStr, amount: zMoney, paid_at: z.string() })).catch([]),
    })
    .nullable()
    .optional(),
});
export type RadioAgenda = z.infer<typeof radioAgendaSchema>;

export const radioAvisoSchema = z.looseObject({ id: z.number(), title: z.string(), message: zStr, url: zStr, trigger: zStr, read: zBool, created_at: zStr });
export type RadioAviso = z.infer<typeof radioAvisoSchema>;

export const radioApi = {
  agenda: () => http.get('/radio/mi-agenda', radioAgendaSchema),
  avisos: () => http.get('/radio/avisos', z.array(radioAvisoSchema)),
  leer: (id: number) => http.send('POST', `/radio/avisos/${id}/leer`, {}, z.unknown()),
};
