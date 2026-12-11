import { z } from 'zod';

import { toBool } from '../format/dates';
import { type Cents, toCents } from '../format/money';

/**
 * Piezas Zod compartidas para el borde con la API (ADR-04: dinero en centavos, fechas ISO).
 * Los schemas de cada feature son tolerantes con campos extra (`looseObject`).
 */

/** Importe de la API ("850.00", 850, null) → centavos (null → 0). */
export const zMoney = z
  .union([z.number(), z.string(), z.null(), z.undefined()])
  .transform((v): Cents => toCents(v) ?? 0);

/** Importe opcional: null se conserva (p. ej. `final_amount` de una caja abierta). */
export const zMoneyOrNull = z
  .union([z.number(), z.string(), z.null(), z.undefined()])
  .transform((v): Cents | null => toCents(v));

/** Booleano tolerante (0/1, "0"/"1", true/false). */
export const zBool = z.union([z.boolean(), z.number(), z.string(), z.null(), z.undefined()]).transform((v) => toBool(v));

/** Número que a veces llega como string ("3", "3.000"). */
export const zNum = z.union([z.number(), z.string()]).transform((v) => (typeof v === 'number' ? v : Number(v)));

/** Texto opcional (null/undefined → null). */
export const zStr = z.string().nullable().optional().transform((v) => v ?? null);

/** Lista que puede venir como array o paginada `{ data: [...] }`. */
export function zList<T extends z.ZodType>(item: T) {
  return z.preprocess((v) => {
    if (Array.isArray(v)) return v;
    if (v && typeof v === 'object' && Array.isArray((v as { data?: unknown }).data)) return (v as { data: unknown[] }).data;
    if (v && typeof v === 'object') return Object.values(v);
    return v;
  }, z.array(item));
}
