/**
 * ULID (26 caracteres, Crockford base32). La columna `orders.idempotency_key` es CHAR(26)
 * (AUDIT L9) y el header `Idempotency-Key` admite hasta 64: un ULID sirve para los dos.
 */

const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

export type RandomBytes = (length: number) => Uint8Array;

function defaultRandomBytes(length: number): Uint8Array {
  // expo-crypto se carga perezoso para que este módulo sea usable en tests de Node.
  // eslint-disable-next-line @typescript-eslint/no-require-imports
  const { getRandomBytes } = require('expo-crypto') as { getRandomBytes: (n: number) => Uint8Array };
  return getRandomBytes(length);
}

export function ulid(now: number = Date.now(), randomBytes: RandomBytes = defaultRandomBytes): string {
  let time = '';
  let t = now;
  for (let i = 0; i < 10; i += 1) {
    time = ALPHABET[t % 32] + time;
    t = Math.floor(t / 32);
  }
  const bytes = randomBytes(16);
  let rand = '';
  for (let i = 0; i < 16; i += 1) {
    rand += ALPHABET[bytes[i]! % 32];
  }
  return time + rand;
}

export function isUlid(value: string): boolean {
  return /^[0-9A-HJKMNP-TV-Z]{26}$/.test(value);
}
