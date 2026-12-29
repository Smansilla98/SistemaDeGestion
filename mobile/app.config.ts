// Permite importar el registro de marcas (TypeScript) desde la config. Debe ir primero.
import 'tsx/cjs';

import { existsSync } from 'node:fs';

import type { ConfigContext, ExpoConfig } from 'expo/config';

import { resolveAppConfig } from './src/core/brand/resolveConfig';

/**
 * Configuración por variante (APP_VARIANT) y entorno (APP_ENV).
 * Sin APP_VARIANT el build falla a propósito. Ver docs/ARCHITECTURE.md §10.2 y docs/CLIENTS.md.
 */
export default ({ config }: ConfigContext): ExpoConfig => {
  const resolved = resolveAppConfig(process.env);
  const { brand } = resolved;
  /**
   * Firebase (FCM V1) es obligatorio para que el push llegue a Android. En EAS se sube como variable de
   * tipo archivo `GOOGLE_SERVICES_JSON`; en local, `mobile/google-services.json` (ignorado por git).
   * Sin él la app funciona igual, pero Android no recibe push. Ver README › Push con Firebase.
   */
  const googleServices = process.env.GOOGLE_SERVICES_JSON ?? (existsSync('./google-services.json') ? './google-services.json' : undefined);

  return {
    ...config,
    name: brand.name,
    slug: brand.slug,
    owner: brand.owner,
    scheme: brand.scheme,
    version: '2.1.0',
    runtimeVersion: { policy: 'appVersion' },
    orientation: 'default',
    userInterfaceStyle: brand.appearance,
    icon: brand.assets.icon,
    ios: {
      supportsTablet: true,
      bundleIdentifier: brand.bundleId,
      infoPlist: {
        UIBackgroundModes: ['remote-notification'],
        ITSAppUsesNonExemptEncryption: false,
      },
    },
    android: {
      package: brand.bundleId,
      ...(googleServices ? { googleServicesFile: googleServices } : {}),
      softwareKeyboardLayoutMode: 'resize',
      adaptiveIcon: {
        foregroundImage: brand.assets.adaptiveIcon,
        backgroundColor: brand.adaptiveIconBackground,
        ...(brand.assets.monochromeIcon ? { monochromeImage: brand.assets.monochromeIcon } : {}),
      },
    },
    plugins: [
      'expo-router',
      'expo-secure-store',
      'expo-font',
      ['expo-splash-screen', { backgroundColor: brand.splashBackground, image: brand.assets.splash, ...(brand.assets.splashWidth ? { imageWidth: brand.assets.splashWidth } : {}) }],
      ['expo-notifications', { ...(brand.assets.notificationIcon ? { icon: brand.assets.notificationIcon } : {}), color: brand.colors.primary, defaultChannel: 'default' }],
    ],
    extra: {
      variant: resolved.variant,
      appEnv: resolved.appEnv,
      apiUrl: resolved.apiUrl,
      ...(resolved.easProjectId ? { eas: { projectId: resolved.easProjectId } } : {}),
    },
    experiments: {
      typedRoutes: true,
    },
  };
};
