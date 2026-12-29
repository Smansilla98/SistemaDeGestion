/**
 * La API devuelve fechas en tres formatos (AUDIT L13):
 * - Eloquent: "2026-12-10T12:23:26.000000Z" (UTC)
 * - toIso8601String: "2026-12-10T09:23:27-03:00"
 * - filas PDO: "2026-12-10 09:23:26" (hora de Argentina, sin zona)
 */

/** Argentina no usa horario de verano desde 2009. */
export const BACKEND_UTC_OFFSET = '-03:00';

const NAIVE = /^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}(?::\d{2})?)(\.\d+)?$/;
const WITH_ZONE = /^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}(?::\d{2})?)(\.\d+)?(Z|[+-]\d{2}:?\d{2})$/;

export function parseApiDate(value: unknown): Date | null {
  if (typeof value !== 'string' || value.trim() === '') return null;
  const v = value.trim();

  const zoned = WITH_ZONE.exec(v);
  if (zoned) {
    const [, day, time, frac = '', zone] = zoned;
    const ms = frac ? `.${frac.slice(1, 4).padEnd(3, '0')}` : '';
    const z = zone === 'Z' ? 'Z' : zone!.includes(':') ? zone : `${zone!.slice(0, 3)}:${zone!.slice(3)}`;
    return validOrNull(new Date(`${day}T${withSeconds(time!)}${ms}${z}`));
  }

  const naive = NAIVE.exec(v);
  if (naive) {
    const [, day, time] = naive;
    return validOrNull(new Date(`${day}T${withSeconds(time!)}${BACKEND_UTC_OFFSET}`));
  }

  if (/^\d{4}-\d{2}-\d{2}$/.test(v)) {
    return validOrNull(new Date(`${v}T00:00:00${BACKEND_UTC_OFFSET}`));
  }
  return null;
}

function withSeconds(time: string): string {
  return time.length === 5 ? `${time}:00` : time;
}

function validOrNull(d: Date): Date | null {
  return Number.isNaN(d.getTime()) ? null : d;
}

/** Normaliza booleanos de filas PDO (0/1, "0"/"1") y Eloquent (true/false). */
export function toBool(value: unknown): boolean {
  if (typeof value === 'boolean') return value;
  if (typeof value === 'number') return value !== 0;
  if (typeof value === 'string') return value === '1' || value.toLowerCase() === 'true';
  return false;
}

const pad = (n: number) => String(n).padStart(2, '0');

/** "21:05" en la hora del dispositivo. */
export function formatTime(value: unknown): string {
  const d = value instanceof Date ? value : parseApiDate(value);
  return d ? `${pad(d.getHours())}:${pad(d.getMinutes())}` : '—';
}

/** "10/12/2026 21:05" (o sin hora). */
export function formatDateTime(value: unknown, withTime = true): string {
  const d = value instanceof Date ? value : parseApiDate(value);
  if (!d) return '—';
  const day = `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()}`;
  return withTime ? `${day} ${pad(d.getHours())}:${pad(d.getMinutes())}` : day;
}

/** Minutos transcurridos desde `value` hasta `now` (para comandas). */
export function minutesSince(value: unknown, now: Date | number = Date.now()): number | null {
  const d = parseApiDate(value);
  if (!d) return null;
  const ref = typeof now === 'number' ? now : now.getTime();
  return Math.max(0, Math.floor((ref - d.getTime()) / 60000));
}

/** "Hace 5 min", "Hace 2 h 10 min". */
export function formatElapsed(minutes: number | null): string {
  if (minutes === null) return '—';
  if (minutes < 1) return 'Recién';
  if (minutes < 60) return `${minutes} min`;
  const h = Math.floor(minutes / 60);
  const m = minutes % 60;
  return m ? `${h} h ${m} min` : `${h} h`;
}

/** Fecha local YYYY-MM-DD (para filtros y formularios de la API). */
export function toApiDate(d: Date): string {
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

const WEEKDAYS = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
const MONTHS = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

/** "Martes 29 de diciembre" (fecha local del dispositivo, sin depender de Intl). */
export function formatLongDate(d: Date): string {
  return `${WEEKDAYS[d.getDay()]} ${d.getDate()} de ${MONTHS[d.getMonth()]}`;
}
