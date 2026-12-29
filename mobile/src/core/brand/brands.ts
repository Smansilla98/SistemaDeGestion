/**
 * Registro de marcas (white-label). Es TypeScript puro, sin imports de React Native:
 * lo usa `app.config.ts` en build y la app en runtime (tema, módulos, capacidades).
 *
 * Una variante = datos (nombre, ids de tienda, colores, assets, URLs por entorno)
 * + lista de módulos de cliente que se registran + capacidades conocidas de su backend.
 * Ver mobile/docs/ARCHITECTURE.md §10 y CLIENTS.md.
 */

export const VARIANTS = ['base', 'conurbania', 'patuka'] as const;
export type Variant = (typeof VARIANTS)[number];

export const APP_ENVS = ['development', 'staging', 'production'] as const;
export type AppEnv = (typeof APP_ENVS)[number];

/** Módulos propios de un cliente (código en src/modules/<id>). */
export type ClientModuleId = 'radio' | 'contacts' | 'market';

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
  /** Variante profunda del primario (tarjeta de resumen, pestaña activa). Si falta, se deriva. */
  primaryStrong?: string;
  /** Fondo suave del primario (pastilla de pestaña activa). Si falta, se deriva. */
  primarySoft?: string;
  /** Primario para texto sobre blanco. Si falta, se usa `primary`. */
  link?: string;
  /** Degradé de fondo de todas las pantallas (155°). Si falta, el fondo es liso. */
  backdrop?: { colors: readonly [string, string, ...string[]]; locations: readonly [number, number, ...number[]] };
  /** Franja de la barra de estado y menú lateral, cuando hay `backdrop`. */
  chrome?: { statusBar: string; drawer: string };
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
  /** Variable de entorno que pisa el projectId. */
  easProjectIdEnv: string;
  /** URL de la API por entorno. `undefined` = obligatorio pasarla por EXPO_PUBLIC_API_URL. */
  apiUrl: Partial<Record<AppEnv, string>>;
  colors: BrandColors;
  /** `light`: la app se ve siempre clara aunque el celular esté en modo oscuro. */
  appearance: 'automatic' | 'light';
  splashBackground: string;
  adaptiveIconBackground: string;
  assets: {
    icon: string;
    adaptiveIcon: string;
    splash: string;
    /** Ícono de un color (Android 13+) y silueta blanca para la barra de avisos. */
    monochromeIcon?: string;
    notificationIcon?: string;
    /** Ancho del logo de arranque en dp. */
    splashWidth?: number;
  };
  modules: ClientModuleId[];
  backendFeatures: BackendFeature[];
};

export const BRANDS: Record<Variant, Brand> = {
  base: {
    id: 'base',
    name: 'Al Toque',
    // A verificar con el usuario (CLIENTS.md §1): identidad del producto base.
    slug: 'altoque',
    scheme: 'altoque',
    bundleId: 'com.enst.altoque',
    owner: 'smansilla',
    easProjectId: null,
    easProjectIdEnv: 'EAS_PROJECT_ID_BASE',
    apiUrl: {},
    colors: { primary: '#1e293b', onPrimary: '#ffffff', secondary: '#334155', accent: '#0ea5e9' },
    appearance: 'automatic',
    splashBackground: '#1e293b',
    adaptiveIconBackground: '#1e293b',
    assets: {
      icon: './assets/brands/base/icon.png',
      adaptiveIcon: './assets/brands/base/android-icon-foreground.png',
      splash: './assets/brands/base/splash-icon.png',
    },
    modules: [],
    backendFeatures: [],
  },
  conurbania: {
    id: 'conurbania',
    name: 'Conurbania',
    slug: 'conurbania',
    scheme: 'conurbania',
    // Publicada en tiendas: no cambiar.
    bundleId: 'com.conurbania.app',
    owner: 'smansilla',
    easProjectId: '8079310e-3205-4c1e-88d3-22964fb97c60',
    easProjectIdEnv: 'EAS_PROJECT_ID',
    apiUrl: {
      staging: 'https://conurbaniabar.up.railway.app/api',
      production: 'https://conurbaniabar.up.railway.app/api',
    },
    // Valores del prototipo aprobado por el cliente (dic/2026).
    colors: {
      primary: '#0d9488',
      onPrimary: '#ffffff',
      secondary: '#22565e',
      accent: '#c94a2d',
      primaryStrong: '#115e59',
      primarySoft: '#ccfbf1',
      link: '#0f766e',
      backdrop: { colors: ['#115e59', '#1d4e4a', '#2f5755', '#3d5a58'], locations: [0, 0.35, 0.7, 1] },
      chrome: { statusBar: '#0f4a46', drawer: '#1e4341' },
    },
    appearance: 'light',
    splashBackground: '#115e59',
    // Negro del ícono de la web (public/icons/icon-512.png).
    adaptiveIconBackground: '#0d0d0d',
    assets: {
      icon: './assets/brands/conurbania/icon.png',
      adaptiveIcon: './assets/brands/conurbania/android-icon-foreground.png',
      splash: './assets/brands/conurbania/splash-icon.png',
      monochromeIcon: './assets/brands/conurbania/android-icon-monochrome.png',
      notificationIcon: './assets/brands/conurbania/notification-icon.png',
      splashWidth: 240,
    },
    modules: ['radio', 'contacts', 'market'],
    backendFeatures: [
      'idempotency.header',
      'orders.payments',
      'orders.quick',
      'print',
      'orders.lockVersion',
      'tables.account',
    ],
  },
  patuka: {
    id: 'patuka',
    name: 'Patuka',
    slug: 'patuka',
    scheme: 'patuka',
    bundleId: 'com.patuka.app',
    owner: 'smansilla',
    easProjectId: null,
    easProjectIdEnv: 'EAS_PROJECT_ID_PATUKA',
    apiUrl: {
      production: 'https://patuka.up.railway.app/api',
    },
    colors: { primary: '#111111', onPrimary: '#ffffff', secondary: '#000000', accent: '#5c5c5c' },
    appearance: 'automatic',
    splashBackground: '#000000',
    adaptiveIconBackground: '#000000',
    assets: {
      icon: './assets/brands/patuka/icon.png',
      adaptiveIcon: './assets/brands/patuka/android-icon-foreground.png',
      splash: './assets/brands/patuka/splash-icon.png',
    },
    modules: [],
    backendFeatures: [],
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
