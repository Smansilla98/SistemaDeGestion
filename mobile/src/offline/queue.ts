import AsyncStorage from '@react-native-async-storage/async-storage';
import * as Network from 'expo-network';
import { apiRequest, ApiError } from '../api/client';

const QUEUE_KEY = 'conurbania.offline.queue.v1';

export type QueuedMutation = {
  id: string;
  path: string;
  method: string;
  body?: string;
  createdAt: string;
  label: string;
};

async function readQueue(): Promise<QueuedMutation[]> {
  const raw = await AsyncStorage.getItem(QUEUE_KEY);
  if (!raw) return [];
  try {
    return JSON.parse(raw) as QueuedMutation[];
  } catch {
    return [];
  }
}

async function writeQueue(items: QueuedMutation[]): Promise<void> {
  await AsyncStorage.setItem(QUEUE_KEY, JSON.stringify(items));
}

export async function enqueueMutation(
  mutation: Omit<QueuedMutation, 'id' | 'createdAt'>,
): Promise<void> {
  const queue = await readQueue();
  queue.push({
    ...mutation,
    id: `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
    createdAt: new Date().toISOString(),
  });
  await writeQueue(queue);
}

export async function getQueueSize(): Promise<number> {
  return (await readQueue()).length;
}

export async function peekQueue(): Promise<QueuedMutation[]> {
  return readQueue();
}

const FAILED_KEY = 'conurbania.offline.failed.v1';

/** Mutaciones que el servidor rechazó (4xx de negocio). No se reintentan: quedan para revisar. */
export async function peekFailed(): Promise<(QueuedMutation & { error: string })[]> {
  const raw = await AsyncStorage.getItem(FAILED_KEY);
  if (!raw) return [];
  try {
    return JSON.parse(raw) as (QueuedMutation & { error: string })[];
  } catch {
    return [];
  }
}

async function addFailed(item: QueuedMutation, error: string): Promise<void> {
  const failed = await peekFailed();
  failed.push({ ...item, error });
  await AsyncStorage.setItem(FAILED_KEY, JSON.stringify(failed));
}

/** Evita que dos disparos (boot, login, AppState, intervalo) reenvíen la misma mutación. */
let flushing: Promise<{ ok: number; fail: number }> | null = null;

export function flushOfflineQueue(): Promise<{ ok: number; fail: number }> {
  flushing ??= doFlush().finally(() => {
    flushing = null;
  });
  return flushing;
}

async function doFlush(): Promise<{ ok: number; fail: number }> {
  const state = await Network.getNetworkStateAsync();
  if (!state.isConnected || state.isInternetReachable === false) {
    return { ok: 0, fail: 0 };
  }

  const queue = await readQueue();
  if (queue.length === 0) return { ok: 0, fail: 0 };

  const remaining: QueuedMutation[] = [];
  let ok = 0;
  let fail = 0;

  for (const item of queue) {
    try {
      await apiRequest(item.path, {
        method: item.method,
        body: item.body,
        headers: { 'Idempotency-Key': item.id },
      });
      ok += 1;
    } catch (e) {
      if (e instanceof ApiError && e.code === 'NETWORK') {
        remaining.push(item);
        fail += 1;
      } else {
        await addFailed(item, e instanceof Error ? e.message : 'Error desconocido');
      }
    }
  }

  // Se reescribe solo lo que quedó pendiente por red; lo que llegó nuevo durante el envío se conserva.
  const latest = await readQueue();
  const sentIds = new Set(queue.map((q) => q.id));
  await writeQueue([...remaining, ...latest.filter((q) => !sentIds.has(q.id))]);
  return { ok, fail };
}

/**
 * Envía ahora; si no hay red, encola. Solo se encola ante un fallo de red real (code NETWORK),
 * nunca por coincidencia de texto ni ante un rechazo del servidor.
 */
export async function mutateOrQueue(
  path: string,
  method: string,
  body: Record<string, unknown> | undefined,
  label: string,
): Promise<'sent' | 'queued'> {
  const state = await Network.getNetworkStateAsync();
  const offline = !state.isConnected || state.isInternetReachable === false;
  const payload = body ? JSON.stringify(body) : undefined;

  if (offline) {
    await enqueueMutation({ path, method, body: payload, label });
    return 'queued';
  }

  try {
    await apiRequest(path, { method, body: payload });
    return 'sent';
  } catch (e) {
    if (e instanceof ApiError && e.code === 'NETWORK') {
      await enqueueMutation({ path, method, body: payload, label });
      return 'queued';
    }
    throw e;
  }
}
