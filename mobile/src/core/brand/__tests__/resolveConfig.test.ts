import { BRANDS, VARIANTS } from '../brands';
import { AppConfigError, DEV_FALLBACK_API_URL, resolveAppConfig } from '../resolveConfig';

describe('resolveAppConfig (Patuka)', () => {
  it('falla sin APP_VARIANT (no hay variante por defecto)', () => {
    expect(() => resolveAppConfig({})).toThrow(AppConfigError);
    expect(() => resolveAppConfig({ APP_VARIANT: '  ' })).toThrow(/Falta APP_VARIANT/);
  });

  it('solo existe la variante patuka: otras marcas fallan', () => {
    expect(VARIANTS).toEqual(['patuka']);
    expect(() => resolveAppConfig({ APP_VARIANT: 'conurbania' })).toThrow(/inválida/);
    expect(() => resolveAppConfig({ APP_VARIANT: 'base' })).toThrow(/inválida/);
    expect(() => resolveAppConfig({ APP_VARIANT: 'patuka', APP_ENV: 'qa' })).toThrow(/APP_ENV/);
  });

  it('production usa la identidad y la API de Patuka', () => {
    const c = resolveAppConfig({ APP_VARIANT: 'patuka', APP_ENV: 'production' });
    expect(c.brand.name).toBe('Patuka');
    expect(c.brand.bundleId).toBe('com.patuka.app');
    expect(c.brand.slug).toBe('patuka');
    expect(c.brand.scheme).toBe('patuka');
    expect(c.brand.owner).toBe('smansilla');
    // Papel y tinta: tema claro fijo aunque el teléfono esté en modo oscuro.
    expect(c.brand.appearance).toBe('light');
    expect(c.apiUrl).toBe('https://patuka.up.railway.app/api');
    expect(c.easProjectId).toBeNull();
  });

  it('el registro no tiene URLs ni identidades de otras marcas', () => {
    expect(JSON.stringify(BRANDS).toLowerCase()).not.toContain('conurbania');
  });

  it('EXPO_PUBLIC_API_URL pisa la URL del registro y se le saca la barra final', () => {
    const c = resolveAppConfig({ APP_VARIANT: 'patuka', EXPO_PUBLIC_API_URL: 'http://192.168.0.10:8000/api/' });
    expect(c.apiUrl).toBe('http://192.168.0.10:8000/api');
    expect(c.appEnv).toBe('development');
  });

  it('development sin URL usa el fallback local; staging exige URL', () => {
    expect(resolveAppConfig({ APP_VARIANT: 'patuka' }).apiUrl).toBe(DEV_FALLBACK_API_URL);
    expect(() => resolveAppConfig({ APP_VARIANT: 'patuka', APP_ENV: 'staging' })).toThrow(/no tiene URL/);
  });

  it('fuera de development exige https y /api', () => {
    expect(() => resolveAppConfig({ APP_VARIANT: 'patuka', APP_ENV: 'production', EXPO_PUBLIC_API_URL: 'http://x.test/api' })).toThrow(/https/);
    expect(() => resolveAppConfig({ APP_VARIANT: 'patuka', EXPO_PUBLIC_API_URL: 'http://x.test' })).toThrow(/\/api/);
  });

  it('el projectId sale de EAS_PROJECT_ID (y EAS_PROJECT_ID_PATUKA por compatibilidad)', () => {
    expect(resolveAppConfig({ APP_VARIANT: 'patuka', APP_ENV: 'production', EAS_PROJECT_ID: 'abc' }).easProjectId).toBe('abc');
    expect(resolveAppConfig({ APP_VARIANT: 'patuka', APP_ENV: 'production', EAS_PROJECT_ID_PATUKA: 'v1' }).easProjectId).toBe('v1');
    expect(resolveAppConfig({ APP_VARIANT: 'patuka', EAS_PROJECT_ID: 'abc', EAS_PROJECT_ID_PATUKA: 'v1' }).easProjectId).toBe('abc');
  });
});
