import { parseApiDate, toBool } from '../dates';

describe('parseApiDate: los tres formatos reales de la API (AUDIT L13)', () => {
  const instant = Date.parse('2026-12-10T12:23:26.000Z');

  it('Eloquent UTC con microsegundos', () => {
    expect(parseApiDate('2026-12-10T12:23:26.000000Z')?.getTime()).toBe(instant);
  });
  it('toIso8601String con offset -03:00', () => {
    expect(parseApiDate('2026-12-10T09:23:26-03:00')?.getTime()).toBe(instant);
  });
  it('fila PDO sin zona = hora de Argentina', () => {
    expect(parseApiDate('2026-12-10 09:23:26')?.getTime()).toBe(instant);
  });
  it('offset sin dos puntos', () => {
    expect(parseApiDate('2026-12-10T09:23:26-0300')?.getTime()).toBe(instant);
  });
  it('fecha sola = medianoche en Argentina', () => {
    expect(parseApiDate('2026-12-10')?.toISOString()).toBe('2026-12-10T03:00:00.000Z');
  });
  it.each([null, undefined, '', 'ayer', '2026-13-45 99:99:99', 123])('inválido %p → null', (v) => {
    expect(parseApiDate(v)).toBeNull();
  });
});

describe('toBool', () => {
  it.each([
    [1, true],
    [0, false],
    ['1', true],
    ['0', false],
    [true, true],
    [false, false],
    ['true', true],
    [null, false],
  ])('%p → %p', (v, expected) => {
    expect(toBool(v)).toBe(expected);
  });
});
