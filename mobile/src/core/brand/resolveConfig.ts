import { APP_ENVS, type AppEnv, type Brand, getBrand, isAppEnv, isVariant, VARIANTS, type Variant } from './brands';

/** URL por defecto solo para desarrollo local (simulador/emulador en la misma máquina). */
export const DEV_FALLBACK_API_URL = 'http://127.0.0.1:8000/api';

export type ResolvedAppConfig = {
  variant: Variant;
  appEnv: AppEnv;
  apiUrl: string;
  easProjectId: string | null;
  brand: Brand;
};

export class AppConfigError extends Error {
  constructor(message: string) {
    super(message);
    this.name = 'AppConfigError';
  }
}

type Env = Record<string, string | undefined>;

function clean(value: string | undefined): string | undefined {
  const v = value?.trim();
  return v ? v : undefined;
}

/**
 * Resuelve la variante y el entorno desde variables de entorno.
 * Falla si falta APP_VARIANT: un build sin variante no puede caer en la identidad de otro cliente.
 */
export function resolveAppConfig(env: Env): ResolvedAppConfig {
  const rawVariant = clean(env.APP_VARIANT);
  if (!rawVariant) {
    throw new AppConfigError(
      `Falta APP_VARIANT. Usá una de: ${VARIANTS.join(', ')} (p. ej. APP_VARIANT=patuka npx expo start).`,
    );
  }
  if (!isVariant(rawVariant)) {
    throw new AppConfigError(`APP_VARIANT inválida: "${rawVariant}". Valores posibles: ${VARIANTS.join(', ')}.`);
  }

  const rawEnv = clean(env.APP_ENV) ?? 'development';
  if (!isAppEnv(rawEnv)) {
    throw new AppConfigError(`APP_ENV inválido: "${rawEnv}". Valores posibles: ${APP_ENVS.join(', ')}.`);
  }

  const brand = getBrand(rawVariant);
  const apiUrl =
    clean(env.EXPO_PUBLIC_API_URL) ??
    brand.apiUrl[rawEnv] ??
    (rawEnv === 'development' ? DEV_FALLBACK_API_URL : undefined);

  if (!apiUrl) {
    throw new AppConfigError(
      `La variante "${rawVariant}" no tiene URL de API para "${rawEnv}". Definí EXPO_PUBLIC_API_URL en el perfil de EAS o en .env.`,
    );
  }
  if (!/^https?:\/\/.+\/api\/?$/.test(apiUrl)) {
    throw new AppConfigError(`EXPO_PUBLIC_API_URL debe terminar en /api (recibido: "${apiUrl}").`);
  }
  if (rawEnv !== 'development' && !apiUrl.startsWith('https://')) {
    throw new AppConfigError(`En ${rawEnv} la API tiene que ser https (recibido: "${apiUrl}").`);
  }

  return {
    variant: rawVariant,
    appEnv: rawEnv,
    apiUrl: apiUrl.replace(/\/$/, ''),
    easProjectId: brand.easProjectIdEnv.map((k) => clean(env[k])).find(Boolean) ?? brand.easProjectId,
    brand,
  };
}
