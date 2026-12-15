import { type CycleInput, isIsoDate } from './api';

/** Validaciones locales de formularios del mercado (mismas reglas que el backend). */

const DATETIME = /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/;

/** Valida el formulario de ciclo como el backend: cierre después de la apertura y entrega el día del cierre o después. */
export function cycleFormErrors(f: CycleInput): Partial<Record<keyof CycleInput, string>> {
  const e: Partial<Record<keyof CycleInput, string>> = {};
  if (!f.name.trim()) e.name = 'El nombre es obligatorio.';
  if (!DATETIME.test(f.opens_at.trim())) e.opens_at = 'Usá AAAA-MM-DD HH:MM.';
  if (!DATETIME.test(f.closes_at.trim())) e.closes_at = 'Usá AAAA-MM-DD HH:MM.';
  else if (!e.opens_at && f.closes_at.trim() <= f.opens_at.trim()) e.closes_at = 'El cierre tiene que ser después de la apertura.';
  if (!isIsoDate(f.delivery_on)) e.delivery_on = 'Usá AAAA-MM-DD.';
  else if (!e.closes_at && f.delivery_on.trim() < f.closes_at.trim().slice(0, 10)) e.delivery_on = 'La entrega tiene que ser el día del cierre o después.';
  return e;
}

/** Colores "#aabbcc, #112233" válidos (como el backend, que descarta los inválidos). */
export function invalidColors(text: string): string[] {
  return text
    .split(/[\s,;]+/)
    .map((c) => c.trim())
    .filter(Boolean)
    .filter((c) => !/^#?[0-9a-fA-F]{6}$/.test(c));
}
