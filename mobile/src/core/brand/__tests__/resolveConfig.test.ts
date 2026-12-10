import { AppConfigError, DEV_FALLBACK_API_URL, resolveAppConfig } from '../resolveConfig';

describe('resolveAppConfig', () => {
  it('falla sin APP_VARIANT (no cae en la identidad de otro cliente)', () => {
    expect(() => resolveAppConfig({})).toThrow(AppConfigError);
    expect(() => resolveAppConfig({ APP_VARIANT: '  ' })).toThrow(/Falta APP_VARIANT/);
  });

  it('falla con variante o entorno inválidos', () => {
    expect(() => resolveAppConfig({ APP_VARIANT: 'otra' })).toThrow(/inválida/);
    expect(() => resolveAppConfig({ APP_VARIANT: 'conurbania', APP_ENV: 'qa' })).toThrow(/APP_ENV/);
  });

  it('Conurbania production conserva la identidad publicada', () => {
    const c = resolveAppConfig({ APP_VARIANT: 'conurbania', APP_ENV: 'production' });
    expect(c.brand.bundleId).toBe('com.conurbania.app');
    expect(c.easProjectId).toBe('8079310e-3205-4c1e-88d3-22964fb97c60');
    expect(c.apiUrl).toBe('https://conurbaniabar.up.railway.app/api');
  });

  it('EXPO_PUBLIC_API_URL pisa la URL del registro y se le saca la barra final', () => {
    const c = resolveAppConfig({ APP_VARIANT: 'conurbania', EXPO_PUBLIC_API_URL: 'http://192.168.0.10:8000/api/' });
    expect(c.apiUrl).toBe('http://192.168.0.10:8000/api');
    expect(c.appEnv).toBe('development');
  });

  it('development sin URL usa el fallback local', () => {
    expect(resolveAppConfig({ APP_VARIANT: 'base' }).apiUrl).toBe(DEV_FALLBACK_API_URL);
  });

  it('base en production exige URL por env', () => {
    expect(() => resolveAppConfig({ APP_VARIANT: 'base', APP_ENV: 'production' })).toThrow(/no tiene URL/);
    expect(resolveAppConfig({ APP_VARIANT: 'base', APP_ENV: 'production', EXPO_PUBLIC_API_URL: 'https://x.test/api' }).apiUrl).toBe(
      'https://x.test/api',
    );
  });

  it('fuera de development exige https y /api', () => {
    expect(() => resolveAppConfig({ APP_VARIANT: 'patuka', APP_ENV: 'production', EXPO_PUBLIC_API_URL: 'http://x.test/api' })).toThrow(/https/);
    expect(() => resolveAppConfig({ APP_VARIANT: 'patuka', EXPO_PUBLIC_API_URL: 'http://x.test' })).toThrow(/\/api/);
  });

  it('Patuka toma el projectId de EAS_PROJECT_ID_PATUKA', () => {
    const c = resolveAppConfig({ APP_VARIANT: 'patuka', APP_ENV: 'production', EAS_PROJECT_ID_PATUKA: 'abc' });
    expect(c.brand.bundleId).toBe('com.patuka.app');
    expect(c.easProjectId).toBe('abc');
    expect(resolveAppConfig({ APP_VARIANT: 'patuka', APP_ENV: 'production' }).easProjectId).toBeNull();
  });
});
