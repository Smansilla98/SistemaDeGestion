import { randomBytes } from 'node:crypto';

import { isUlid, ulid } from '../ulid';

const rnd = (n: number) => new Uint8Array(randomBytes(n));

describe('ulid', () => {
  it('genera 26 caracteres Crockford (entra en orders.idempotency_key CHAR(26))', () => {
    const id = ulid(Date.now(), rnd);
    expect(id).toHaveLength(26);
    expect(isUlid(id)).toBe(true);
  });
  it('es ordenable por tiempo', () => {
    const a = ulid(1_700_000_000_000, rnd);
    const b = ulid(1_700_000_000_001, rnd);
    expect(a.slice(0, 10) < b.slice(0, 10)).toBe(true);
  });
  it('no repite', () => {
    const set = new Set(Array.from({ length: 500 }, () => ulid(Date.now(), rnd)));
    expect(set.size).toBe(500);
  });
});
