import { isApiError } from '@/services/api/errors';

/**
 * Cola offline de escrituras idempotentes (ARCHITECTURE §7).
 * - Solo acciones con clave de idempotencia del servidor (crear pedido, agregar ítem, estado de ítem en cocina).
 * - Persistida; flush single-flight; máximo 5 intentos con backoff; después pasa a "fallidos" visibles.
 * - Sin red o con la sesión vencida no se gastan intentos: queda pendiente hasta que se pueda enviar.
 * - Un 4xx de negocio no se reintenta: va directo a fallidos con el mensaje del servidor.
 * - Cada ítem es de la sesión (usuario + sucursal) que lo creó: otra sesión no lo envía.
 * Nunca encolar cobros, caja, transferencias, descuentos ni puesta a punto.
 */

export type QueueKind = 'orders.create' | 'orders.addItem' | 'kitchen.itemStatus';

export type QueueItem = {
  id: string;
  kind: QueueKind;
  label: string;
  args: unknown;
  idempotencyKey: string;
  owner: string;
  attempts: number;
  lastError: string | null;
  createdAt: number;
  nextAttemptAt: number;
};

export type QueueState = { pending: QueueItem[]; failed: QueueItem[] };

export type QueueStorage = { load(): Promise<QueueState | null>; save(state: QueueState): Promise<void> };
export type Executor = (args: unknown, idempotencyKey: string) => Promise<unknown>;

export const MAX_ATTEMPTS = 5;

/** Espera entre intentos sin red (al volver la conexión se envía igual, sin esperar el próximo ciclo). */
export const OFFLINE_RETRY_MS = 10_000;

export function backoffMs(attempts: number): number {
  return Math.min(5 * 60_000, 2_000 * 2 ** Math.max(0, attempts - 1));
}

const isOffline = (e: unknown) => isApiError(e) && (e.kind === 'network' || e.kind === 'timeout');
const isSessionExpired = (e: unknown) => isApiError(e) && e.kind === 'unauthorized';

export function createOfflineQueue(deps: {
  storage: QueueStorage;
  executors: Partial<Record<QueueKind, Executor>>;
  owner: () => string | null;
  now?: () => number;
  newId?: () => string;
}) {
  const now = deps.now ?? Date.now;
  const newId = deps.newId ?? (() => `${now().toString(36)}-${Math.random().toString(36).slice(2, 8)}`);
  let state: QueueState = { pending: [], failed: [] };
  let loaded: Promise<void> | null = null;
  let flushing: Promise<{ sent: number; failed: number }> | null = null;
  const listeners = new Set<() => void>();

  const emit = () => listeners.forEach((l) => l());
  const persist = async () => {
    emit();
    await deps.storage.save(state).catch(() => undefined);
  };
  const ensureLoaded = () =>
    (loaded ??= deps.storage
      .load()
      .then((s) => {
        if (s) state = { pending: [...s.pending, ...state.pending], failed: [...s.failed, ...state.failed] };
        emit();
      })
      .catch(() => undefined));

  async function enqueue(kind: QueueKind, label: string, args: unknown, idempotencyKey: string): Promise<QueueItem> {
    await ensureLoaded();
    const existing = state.pending.find((i) => i.idempotencyKey === idempotencyKey);
    if (existing) return existing;
    const item: QueueItem = { id: newId(), kind, label, args, idempotencyKey, owner: deps.owner() ?? '?', attempts: 0, lastError: null, createdAt: now(), nextAttemptAt: 0 };
    state = { ...state, pending: [...state.pending, item] };
    await persist();
    return item;
  }

  async function doFlush(force: boolean): Promise<{ sent: number; failed: number }> {
    await ensureLoaded();
    const owner = deps.owner();
    let sent = 0;
    let failed = 0;
    for (const item of [...state.pending]) {
      if (!owner || item.owner !== owner) continue;
      // En espera (backoff): los siguientes también esperan, para no desordenar los pedidos.
      if (!force && item.nextAttemptAt > now()) break;
      const exec = deps.executors[item.kind];
      if (!exec) continue;
      try {
        await exec(item.args, item.idempotencyKey);
        state = { ...state, pending: state.pending.filter((i) => i.id !== item.id) };
        sent += 1;
        await persist();
      } catch (e) {
        const reason = e instanceof Error ? e.message : String(e);
        // Sin red o sesión vencida: el pedido no tiene nada malo. Queda pendiente, sin gastar intentos,
        // y se corta acá para conservar el orden.
        if (isOffline(e) || isSessionExpired(e)) {
          state = { ...state, pending: state.pending.map((i) => (i.id === item.id ? { ...i, lastError: reason, nextAttemptAt: now() + (isOffline(e) ? OFFLINE_RETRY_MS : 0) } : i)) };
          await persist();
          break;
        }
        const attempts = item.attempts + 1;
        const transient = isApiError(e) ? e.isTransient : true;
        if (!transient || attempts >= MAX_ATTEMPTS) {
          state = { pending: state.pending.filter((i) => i.id !== item.id), failed: [...state.failed, { ...item, attempts, lastError: reason }] };
          failed += 1;
        } else {
          state = { ...state, pending: state.pending.map((i) => (i.id === item.id ? { ...i, attempts, lastError: reason, nextAttemptAt: now() + backoffMs(attempts) } : i)) };
        }
        await persist();
      }
    }
    return { sent, failed };
  }

  return {
    load: ensureLoaded,
    enqueue,
    /** Single-flight: llamadas simultáneas (red, foco, intervalo) comparten el mismo envío. */
    flush(force = false) {
      flushing ??= doFlush(force).finally(() => {
        flushing = null;
      });
      return flushing;
    },
    getState: (): QueueState => state,
    subscribe(listener: () => void) {
      listeners.add(listener);
      return () => listeners.delete(listener);
    },
    async retryFailed(id: string) {
      const item = state.failed.find((i) => i.id === id);
      if (!item) return;
      state = { pending: [...state.pending, { ...item, attempts: 0, nextAttemptAt: 0 }], failed: state.failed.filter((i) => i.id !== id) };
      await persist();
    },
    async discard(id: string) {
      state = { pending: state.pending.filter((i) => i.id !== id), failed: state.failed.filter((i) => i.id !== id) };
      await persist();
    },
  };
}

export type OfflineQueue = ReturnType<typeof createOfflineQueue>;
