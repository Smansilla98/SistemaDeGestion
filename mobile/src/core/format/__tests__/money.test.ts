import { formatCents, pickCents, toCents } from '../money';

describe('toCents', () => {
  it.each([
    ['14000.00', 1400000],
    ['9000', 900000],
    ['0.10', 10],
    ['1.005', 101],
    ['-300.50', -30050],
    [17000, 1700000],
    [16499.99, 1649999],
    [0.1 + 0.2, 30],
  ])('%p → %p', (input, expected) => {
    expect(toCents(input)).toBe(expected);
  });

  it.each([null, undefined, '', 'abc', '1,50', Number.NaN, {}])('devuelve null para %p', (input) => {
    expect(toCents(input)).toBeNull();
  });
});

describe('pickCents', () => {
  it('prefiere el entero *_cents del modelo', () => {
    expect(pickCents('14000.00', 1400000)).toBe(1400000);
  });
  it('cae al decimal si no hay *_cents', () => {
    expect(pickCents('14000.00', undefined)).toBe(1400000);
  });
});

describe('formatCents (es-AR)', () => {
  it('agrupa miles con punto y oculta ,00', () => {
    expect(formatCents(1400000)).toBe('$ 14.000');
  });
  it('muestra decimales con coma', () => {
    expect(formatCents(1400050)).toBe('$ 14.000,50');
  });
  it('muestra ,00 si se pide', () => {
    expect(formatCents(50, { hideZeroDecimals: false })).toBe('$ 0,50');
    expect(formatCents(100, { hideZeroDecimals: false })).toBe('$ 1,00');
  });
  it('negativos (diferencia de caja capturada: -1700)', () => {
    expect(formatCents(-170000)).toBe('-$ 1.700');
  });
  it('millones', () => {
    expect(formatCents(123456789)).toBe('$ 1.234.567,89');
  });
});
