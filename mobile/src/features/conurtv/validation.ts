import { type HourInput, isDate, isHexColor, isTime, parsePesos, type ProgramInput } from './api';

/** Validaciones locales de los formularios de Conur TV (mismas reglas que el backend). */

export function slotErrors(f: { radio_program_id: number | null; date: string; time: string; operator_ids: number[] }) {
  const e: Record<string, string> = {};
  if (!f.radio_program_id) e.program = 'Elegí el programa.';
  if (!isDate(f.date)) e.date = 'Usá el formato AAAA-MM-DD.';
  if (!isTime(f.time)) e.time = 'Usá el formato HH:MM (24 h).';
  if (!f.operator_ids.length) e.operators = 'Elegí al menos un operador.';
  return e;
}

export function programErrors(f: ProgramInput): Record<string, string> {
  const e: Record<string, string> = {};
  if (!f.name.trim()) e.name = 'El nombre es obligatorio.';
  if (!Number.isInteger(f.duration_minutes) || f.duration_minutes < 15 || f.duration_minutes > 360) e.duration_minutes = 'Entre 15 y 360 minutos.';
  if (!Number.isInteger(f.operators_needed) || f.operators_needed < 1 || f.operators_needed > 5) e.operators_needed = 'Entre 1 y 5.';
  if (f.preferred_start.trim() && !isTime(f.preferred_start)) e.preferred_start = 'Usá HH:MM (24 h).';
  if (f.color.trim() && !isHexColor(f.color)) e.color = 'Color hex, por ejemplo #1e8081.';
  return e;
}

export function windowErrors(w: { starts_at: string; ends_at: string }): string | undefined {
  if (!isTime(w.starts_at) || !isTime(w.ends_at)) return 'Usá HH:MM (24 h).';
  if (w.ends_at.trim() <= w.starts_at.trim()) return 'El fin tiene que ser después del inicio.';
  return undefined;
}

export function hourErrors(f: HourInput): Record<string, string> {
  const e: Record<string, string> = {};
  if (!f.radio_operator_id) e.operator = 'Elegí el operador.';
  if (!isDate(f.date)) e.date = 'Usá AAAA-MM-DD.';
  if (!isTime(f.starts_at)) e.starts_at = 'Usá HH:MM.';
  if (!isTime(f.ends_at)) e.ends_at = 'Usá HH:MM.';
  else if (f.ends_at.trim() === f.starts_at.trim()) e.ends_at = 'El fin tiene que ser distinto del inicio.';
  if (f.rate.trim() && !/^\d+([.,]\d{1,2})?$/.test(f.rate.trim())) e.rate = 'Importe inválido.';
  return e;
}

export function paymentErrors(f: { concept: string; amount: string; paid_at: string }): Record<string, string> {
  const e: Record<string, string> = {};
  if (!f.concept.trim()) e.concept = 'Escribí el concepto.';
  if (parsePesos(f.amount) === null) e.amount = 'Importe inválido (mayor a cero).';
  if (!isDate(f.paid_at)) e.paid_at = 'Usá AAAA-MM-DD.';
  return e;
}
