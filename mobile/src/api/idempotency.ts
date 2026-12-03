import { useRef } from 'react';

function newKey(prefix: string): string {
  return `${prefix}-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`;
}

/**
 * Clave de idempotencia estable por intención. Un reintento con el mismo contenido (p. ej.
 * tras un timeout) reutiliza la clave, así el servidor no duplica el cobro ni el pedido.
 * Si el contenido cambia, se genera una clave nueva. `reset()` tras un éxito.
 */
export function useIdempotencyKey(prefix: string) {
  const ref = useRef<{ key: string; fingerprint: string } | null>(null);
  return {
    keyFor(fingerprint: string): string {
      if (!ref.current || ref.current.fingerprint !== fingerprint) {
        ref.current = { key: newKey(prefix), fingerprint };
      }
      return ref.current.key;
    },
    reset() {
      ref.current = null;
    },
  };
}
