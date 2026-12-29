/**
 * Dinero en centavos enteros en toda la app (ADR-04).
 * La API manda strings decimales ("14000.00"), enteros `*_cents` o floats según el endpoint (AUDIT L13).
 */

export type Cents = number;

/** Convierte un valor de la API a centavos. Acepta number, string decimal con punto y null. */
export function toCents(value: unknown): Cents | null {
  if (value === null || value === undefined || value === '') return null;
  if (typeof value === 'number') {
    return Number.isFinite(value) ? Math.round(value * 100) : null;
  }
  if (typeof value === 'string') {
    const trimmed = value.trim();
    if (!/^-?\d+(\.\d+)?$/.test(trimmed)) return null;
    const negative = trimmed.startsWith('-');
    const [intPart = '0', decPart = ''] = trimmed.replace('-', '').split('.');
    // Redondeo a 2 decimales sin pasar por float.
    const dec = (decPart + '000').slice(0, 3);
    let cents = Number(intPart) * 100 + Number(dec.slice(0, 2));
    if (Number(dec[2]) >= 5) cents += 1;
    return negative ? -cents : cents;
  }
  return null;
}

/** Prefiere el entero `*_cents` si viene; si no, convierte el decimal. */
export function pickCents(decimal: unknown, cents: unknown): Cents | null {
  if (typeof cents === 'number' && Number.isInteger(cents) && cents !== 0) return cents;
  // Centavos en 0 con importe cargado: registro viejo sin centavos; vale el importe.
  return toCents(decimal) ?? (cents === 0 ? 0 : null);
}

function groupThousands(digits: string): string {
  return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

/**
 * Formato es-AR sin depender de Intl (Hermes no garantiza todos los locales).
 * formatCents(1400050) → "$ 14.000,50"; con `hideZeroDecimals` → "$ 14.000".
 */
export function formatCents(
  cents: Cents,
  options: { symbol?: string; hideZeroDecimals?: boolean } = {},
): string {
  const { symbol = '$', hideZeroDecimals = true } = options;
  const negative = cents < 0;
  const abs = Math.abs(Math.round(cents));
  const intPart = groupThousands(String(Math.floor(abs / 100)));
  const dec = String(abs % 100).padStart(2, '0');
  const amount = hideZeroDecimals && dec === '00' ? intPart : `${intPart},${dec}`;
  return `${negative ? '-' : ''}${symbol} ${amount}`;
}

/** Centavos → número decimal para el cuerpo de la API (`amount: 1500.5`). */
export function centsToApi(cents: Cents): number {
  return Math.round(cents) / 100;
}

/**
 * Lo que escribe el usuario → centavos. Acepta "1500", "1.500", "1500,50", "1.500,50" y "1500.50".
 * Devuelve null si no es un importe válido.
 */
export function parseMoneyInput(text: string): Cents | null {
  const t = text.replace(/\$/g, '').replace(/\s/g, '');
  if (t === '') return null;
  let normalized: string;
  if (t.includes(',')) {
    normalized = t.replace(/\./g, '').replace(',', '.');
  } else if (/^\d{1,3}(\.\d{3})+$/.test(t)) {
    normalized = t.replace(/\./g, '');
  } else {
    normalized = t;
  }
  if (!/^\d+(\.\d{1,2})?$/.test(normalized)) return null;
  return toCents(normalized);
}

/** Centavos → texto editable ("1500,50" / "1500"). */
export function centsToInput(cents: Cents): string {
  const abs = Math.abs(Math.round(cents));
  const dec = abs % 100;
  return `${cents < 0 ? '-' : ''}${Math.floor(abs / 100)}${dec ? `,${String(dec).padStart(2, '0')}` : ''}`;
}
