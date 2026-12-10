import { ApiError } from '@/services/api/errors';

import { backoffMs, createOfflineQueue, MAX_ATTEMPTS, type QueueState } from '../queue';

function memoryStorage(initial: QueueState | null = null) {
  let saved = initial;
  return { load: async () => saved, save: async (s: QueueState) => void (saved = s), get: () => saved };
}
const netError = () => new ApiError({ kind: 'network', status: 0, message: 'Sin conexión' });
const bizError = () => new ApiError({ kind: 'validation', status: 422, code: 'TABLE_BUSY', message: 'La mesa está ocupada' });

function setup(exec: jest.Mock, owner: string | null = 'u1@r1') {
  let t = 1_000;
  let n = 0;
  const storage = memoryStorage();
  const q = createOfflineQueue({ storage, executors: { 'orders.create': exec }, owner: () => owner, now: () => t, newId: () => `id${++n}` });
  return { q, storage, advance: (ms: number) => (t += ms) };
}

describe('cola offline', () => {
  it('encola, persiste y envía una sola vez con la misma clave', async () => {
    const exec = jest.fn().mockResolvedValue({});
    const { q, storage } = setup(exec);
    await q.enqueue('orders.create', 'Mesa 3', { tableId: 3 }, 'KEY1');
    await q.enqueue('orders.create', 'Mesa 3', { tableId: 3 }, 'KEY1');
    expect(storage.get()?.pending).toHaveLength(1);
    const [a, b] = await Promise.all([q.flush(), q.flush()]);
    expect(a).toEqual({ sent: 1, failed: 0 });
    expect(b).toBe(a);
    expect(exec).toHaveBeenCalledTimes(1);
    expect(exec).toHaveBeenCalledWith({ tableId: 3 }, 'KEY1');
    expect(q.getState().pending).toHaveLength(0);
  });

  it('sin red: reintenta con backoff y corta el resto para mantener el orden', async () => {
    const exec = jest.fn().mockRejectedValue(netError());
    const { q, advance } = setup(exec);
    await q.enqueue('orders.create', 'A', {}, 'K1');
    await q.enqueue('orders.create', 'B', {}, 'K2');
    await q.flush();
    expect(exec).toHaveBeenCalledTimes(1);
    expect(q.getState().pending[0]).toMatchObject({ attempts: 1, lastError: 'Sin conexión' });
    await q.flush();
    expect(exec).toHaveBeenCalledTimes(1); // todavía en backoff
    advance(backoffMs(1));
    await q.flush();
    expect(exec).toHaveBeenCalledTimes(2);
  });

  it(`después de ${MAX_ATTEMPTS} intentos pasa a fallidos; se puede reintentar o descartar`, async () => {
    const exec = jest.fn().mockRejectedValue(netError());
    const { q } = setup(exec);
    await q.enqueue('orders.create', 'A', {}, 'K1');
    for (let i = 0; i < MAX_ATTEMPTS; i++) await q.flush(true);
    expect(q.getState().pending).toHaveLength(0);
    expect(q.getState().failed[0]).toMatchObject({ attempts: MAX_ATTEMPTS });
    exec.mockResolvedValue({});
    await q.retryFailed(q.getState().failed[0]!.id);
    await q.flush();
    expect(q.getState()).toEqual({ pending: [], failed: [] });
  });

  it('un 4xx de negocio va directo a fallidos con el mensaje del servidor', async () => {
    const exec = jest.fn().mockRejectedValue(bizError());
    const { q } = setup(exec);
    await q.enqueue('orders.create', 'A', {}, 'K1');
    expect(await q.flush()).toEqual({ sent: 0, failed: 1 });
    expect(q.getState().failed[0]!.lastError).toBe('La mesa está ocupada');
    await q.discard(q.getState().failed[0]!.id);
    expect(q.getState().failed).toHaveLength(0);
  });

  it('no envía lo encolado por otra sesión', async () => {
    const exec = jest.fn().mockResolvedValue({});
    let owner = 'u1@r1';
    const q = createOfflineQueue({ storage: memoryStorage(), executors: { 'orders.create': exec }, owner: () => owner });
    await q.enqueue('orders.create', 'A', {}, 'K1');
    owner = 'u2@r1';
    await q.flush();
    expect(exec).not.toHaveBeenCalled();
    owner = 'u1@r1';
    await q.flush();
    expect(exec).toHaveBeenCalledTimes(1);
  });

  it('recupera lo persistido al arrancar', async () => {
    const storage = memoryStorage({ pending: [{ id: 'x', kind: 'orders.create', label: 'A', args: {}, idempotencyKey: 'K', owner: 'u1@r1', attempts: 0, lastError: null, createdAt: 0, nextAttemptAt: 0 }], failed: [] });
    const exec = jest.fn().mockResolvedValue({});
    const q = createOfflineQueue({ storage, executors: { 'orders.create': exec }, owner: () => 'u1@r1' });
    await q.load();
    expect(q.getState().pending).toHaveLength(1);
    await q.flush();
    expect(exec).toHaveBeenCalledWith({}, 'K');
  });
});
