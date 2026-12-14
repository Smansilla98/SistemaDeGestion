/**
 * Registro de marcas (white-label). Es TypeScript puro, sin imports de React Native:
 * lo usa `app.config.ts` en build y la app en runtime (tema, módulos, capacidades).
 *
 * Una variante = datos (nombre, ids de tienda, colores, assets, URLs por entorno)
 * + lista de módulos de cliente que se registran + capacidades conocidas de su backend.
 * Ver mobile/docs/ARCHITECTURE.md §10 y CLIENTS.md.
 */

export const VARIANTS = ['patuka'] as const;
export type Variant = (typeof VARIANTS)[number];

export const APP_ENVS = ['development', 'staging', 'production'] as const;
export type AppEnv = (typeof APP_ENVS)[number];

/** Módulos propios de un cliente (código en src/modules/<id>). */
export type ClientModuleId = 'contacts';

/**
 * Contratos de backend que no existen en todas las ramas. Hasta que el backend los informe
 * (propuesta B2), se toman de la marca.
 */
export type BackendFeature =
  | 'idempotency.header'
  | 'orders.payments'
  | 'orders.quick'
  | 'print'
  | 'orders.lockVersion'
  | 'tables.account';

export type BrandColors = {
  primary: string;
  onPrimary: string;
  secondary: string;
  accent: string;
};

export type Brand = {
  id: Variant;
  name: string;
  slug: string;
  scheme: string;
  bundleId: string;
  /** Cuenta de Expo dueña del proyecto EAS. */
  owner: string;
  /** Project ID de EAS conocido (identidad publicada) o null si viene solo por env. */
  easProjectId: string | null;
  /** Variables de entorno que pisan el projectId, en orden de prioridad. */
  easProjectIdEnv: readonly string[];
  /** URL de la API por entorno. `undefined` = obligatorio pasarla por EXPO_PUBLIC_API_URL. */
  apiUrl: Partial<Record<AppEnv, string>>;
  colors: BrandColors;
  /** Familia tipográfica (cargada con @expo-google-fonts). */
  font: 'Lato';
  /**
   * Apariencia: 'light' fija el tema claro aunque el teléfono esté en modo oscuro
   * (Patuka usa "papel y tinta"); 'automatic' sigue al sistema.
   */
  appearance: 'light' | 'automatic';
  splashBackground: string;
  adaptiveIconBackground: string;
  assets: { icon: string; adaptiveIcon: string; splash: string };
  modules: ClientModuleId[];
  backendFeatures: BackendFeature[];
};

/**
 * Esta rama compila solo la app de Patuka. Las demás marcas viven en sus propias ramas
 * (main, Conurbania) y no se mezclan acá.
 */
export const BRANDS: Record<Variant, Brand> = {
  patuka: {
    id: 'patuka',
    name: 'Patuka',
    slug: 'patuka',
    scheme: 'patuka',
    bundleId: 'com.patuka.app',
    owner: 'smansilla',
    // Se crea con `eas init` y se pasa por EAS_PROJECT_ID (ver README › EAS).
    easProjectId: null,
    // EAS_PROJECT_ID_PATUKA se acepta por compatibilidad con la app v1.
    easProjectIdEnv: ['EAS_PROJECT_ID', 'EAS_PROJECT_ID_PATUKA'],
    apiUrl: {
      production: 'https://patuka.up.railway.app/api',
    },
    // Monocromo, igual que la web (Branding::palette de Patuka).
    colors: { primary: '#111111', onPrimary: '#ffffff', secondary: '#000000', accent: '#5c5c5c' },
    font: 'Lato',
    appearance: 'light',
    // Splash en papel con el logo negro (el ícono sigue negro con el logo blanco).
    splashBackground: '#f5f3ef',
    adaptiveIconBackground: '#000000',
    assets: {
      icon: './assets/patuka/icon.png',
      adaptiveIcon: './assets/patuka/android-icon-foreground.png',
      splash: './assets/patuka/splash-icon.png',
    },
    modules: ['contacts'],
    // Sin 'print': el backend de Patuka no tiene impresión por API (PrintBridge).
    backendFeatures: ['idempotency.header', 'orders.payments', 'orders.quick', 'orders.lockVersion', 'tables.account'],
  },
};

export function isVariant(value: unknown): value is Variant {
  return typeof value === 'string' && (VARIANTS as readonly string[]).includes(value);
}

export function isAppEnv(value: unknown): value is AppEnv {
  return typeof value === 'string' && (APP_ENVS as readonly string[]).includes(value);
}

export function getBrand(variant: Variant): Brand {
  return BRANDS[variant];
}
