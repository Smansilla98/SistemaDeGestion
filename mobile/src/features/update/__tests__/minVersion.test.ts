import { compareVersions, isUpdateRequired } from '../minVersion';

describe('versión mínima (B12)', () => {
  it('compara semver', () => {
    expect(compareVersions('2.10.1', '2.9.9')).toBeGreaterThan(0);
    expect(compareVersions('1.0', '1.0.0')).toBe(0);
    expect(compareVersions('1.0.0', '1.0.1')).toBeLessThan(0);
  });
  it('sólo exige actualizar si hay mínimo y la instalada es menor', () => {
    expect(isUpdateRequired('1.0.0', null)).toBe(false);
    expect(isUpdateRequired('1.0.0', '')).toBe(false);
    expect(isUpdateRequired('1.0.0', '1.0.0')).toBe(false);
    expect(isUpdateRequired('1.0.0', '1.1.0')).toBe(true);
  });
});
