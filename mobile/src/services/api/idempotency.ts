import { useState } from 'react';

import { ulid } from '@/core/ids/ulid';

/**
 * Clave de idempotencia estable por intención (ARCHITECTURE §6, idea de la app v1 de Conurbania).
 * - Se genera al primer envío y se reusa mientras el contenido (fingerprint) no cambie:
 *   un reintento tras timeout manda la MISMA clave y el servidor no duplica.
 * - Si el contenido cambia, clave nueva. Tras un éxito confirmado, `reset()`.
 * - Formato ULID (26): sirve para `Idempotency-Key` y para `orders.idempotency_key` (CHAR(26)).
 */

/** JSON con claves ordenadas: el mismo contenido da el mismo fingerprint. */
export function stableFingerprint(value: unknown): string {
  const normalize = (v: unknown): unknown => {
    if (Array.isArray(v)) return v.map(normalize);
    if (v && typeof v === 'object') {
      return Object.keys(v as Record<string, unknown>)
        .sort()
        .reduce<Record<string, unknown>>((acc, k) => {
          const inner = (v as Record<string, unknown>)[k];
          if (inner !== undefined) acc[k] = normalize(inner);
          return acc;
        }, {});
    }
    return v;
  };
  return JSON.stringify(normalize(value));
}

export type IdempotencyKeeper = {
  keyFor(payload: unknown): string;
  reset(): void;
};

export function createIdempotencyKeeper(generate: () => string = () => ulid()): IdempotencyKeeper {
  let current: { key: string; fingerprint: string } | null = null;
  return {
    keyFor(payload) {
      const fingerprint = stableFingerprint(payload);
      if (!current || current.fingerprint !== fingerprint) {
        current = { key: generate(), fingerprint };
      }
      return current.key;
    },
    reset() {
      current = null;
    },
  };
}

export function useIdempotencyKey(): IdempotencyKeeper {
  const [keeper] = useState(() => createIdempotencyKeeper());
  return keeper;
}
