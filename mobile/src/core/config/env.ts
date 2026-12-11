import Constants from 'expo-constants';
import { z } from 'zod';

import { APP_ENVS, type Brand, getBrand, VARIANTS, type AppEnv, type Variant } from '@/core/brand/brands';

const extraSchema = z.object({
  variant: z.enum(VARIANTS),
  appEnv: z.enum(APP_ENVS),
  apiUrl: z.string().url(),
  eas: z.object({ projectId: z.string().optional() }).optional(),
});

export type RuntimeEnv = {
  variant: Variant;
  appEnv: AppEnv;
  apiUrl: string;
  easProjectId: string | null;
  appVersion: string;
  brand: Brand;
};

let cached: RuntimeEnv | null = null;

/**
 * Único lector de la configuración en runtime (lo que resolvió app.config.ts en `extra`).
 * Si falta, la app no puede funcionar: se lanza un error claro en vez de usar defaults de otro cliente.
 */
export function getEnv(): RuntimeEnv {
  if (cached) return cached;
  const parsed = extraSchema.safeParse(Constants.expoConfig?.extra);
  if (!parsed.success) {
    throw new Error('Configuración de la app incompleta: falta APP_VARIANT o la URL de la API en app.config.ts.');
  }
  const { variant, appEnv, apiUrl, eas } = parsed.data;
  cached = {
    variant,
    appEnv,
    apiUrl,
    easProjectId: eas?.projectId ?? null,
    appVersion: Constants.expoConfig?.version ?? '0.0.0',
    brand: getBrand(variant),
  };
  return cached;
}

/** Solo para tests. */
export function __setEnvForTests(env: RuntimeEnv | null): void {
  cached = env;
}
