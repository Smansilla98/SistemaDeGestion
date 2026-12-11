import { createIdempotencyKeeper, stableFingerprint } from '../idempotency';

describe('stableFingerprint', () => {
  it('no depende del orden de las claves ni de undefined', () => {
    expect(stableFingerprint({ b: 1, a: [{ y: 2, x: 1 }], c: undefined })).toBe(stableFingerprint({ a: [{ x: 1, y: 2 }], b: 1 }));
  });
});

describe('createIdempotencyKeeper', () => {
  let n = 0;
  const gen = () => `KEY${++n}`;

  it('reusa la clave para el mismo contenido (reintento tras timeout no duplica)', () => {
    const k = createIdempotencyKeeper(gen);
    const first = k.keyFor({ table_id: 1, items: [{ product_id: 2, quantity: 1 }] });
    expect(k.keyFor({ items: [{ quantity: 1, product_id: 2 }], table_id: 1 })).toBe(first);
  });

  it('clave nueva si cambia el contenido o tras reset()', () => {
    const k = createIdempotencyKeeper(gen);
    const a = k.keyFor({ amount: 100 });
    const b = k.keyFor({ amount: 200 });
    expect(b).not.toBe(a);
    k.reset();
    expect(k.keyFor({ amount: 200 })).not.toBe(b);
  });
});
