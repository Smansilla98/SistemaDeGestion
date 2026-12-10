/**
 * Lectura de claims del JWT (sin verificar firma: eso lo hace el servidor).
 * Solo se usa para saber cuándo vence el access token y refrescarlo antes.
 */

const B64 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';

function base64UrlDecode(input: string): string {
  const b64 = input.replace(/-/g, '+').replace(/_/g, '/');
  let bits = 0;
  let buffer = 0;
  const bytes: number[] = [];
  for (const ch of b64) {
    if (ch === '=') break;
    const idx = B64.indexOf(ch);
    if (idx < 0) throw new Error('base64 inválido');
    buffer = (buffer << 6) | idx;
    bits += 6;
    if (bits >= 8) {
      bits -= 8;
      bytes.push((buffer >> bits) & 0xff);
    }
  }
  // Los claims de este backend son ASCII (ids, rol, timestamps).
  let out = '';
  for (let i = 0; i < bytes.length; i += 1) out += String.fromCharCode(bytes[i]!);
  return out;
}

export type JwtClaims = {
  sub?: string;
  exp?: number;
  iat?: number;
  role?: string;
  restaurant_id?: number;
  branch_selected?: boolean;
};

export function decodeJwt(token: string): JwtClaims | null {
  const parts = token.split('.');
  if (parts.length !== 3 || !parts[1]) return null;
  try {
    return JSON.parse(base64UrlDecode(parts[1])) as JwtClaims;
  } catch {
    return null;
  }
}

/** Segundos que le quedan al token (negativo si venció). null si no se puede leer. */
export function secondsUntilExpiry(token: string, nowMs: number = Date.now()): number | null {
  const exp = decodeJwt(token)?.exp;
  return typeof exp === 'number' ? exp - Math.floor(nowMs / 1000) : null;
}
