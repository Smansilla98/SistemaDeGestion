// Permite importar el registro de marcas (TypeScript) desde la config. Debe ir primero.
import 'tsx/cjs';

import type { ConfigContext, ExpoConfig } from 'expo/config';

import { resolveAppConfig } from './src/core/brand/resolveConfig';

/**
 * Configuración por variante (APP_VARIANT) y entorno (APP_ENV).
 * Sin APP_VARIANT el build falla a propósito. Ver docs/ARCHITECTURE.md §10.2 y docs/CLIENTS.md.
 */
export default ({ config }: ConfigContext): ExpoConfig => {
  const resolved = resolveAppConfig(process.env);
  const { brand } = resolved;

  return {
    ...config,
    name: brand.name,
    slug: brand.slug,
    owner: brand.owner,
    scheme: brand.scheme,
    version: '1.0.0',
    runtimeVersion: { policy: 'appVersion' },
    orientation: 'default',
    userInterfaceStyle: 'automatic',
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
      softwareKeyboardLayoutMode: 'resize',
      adaptiveIcon: {
        foregroundImage: brand.assets.adaptiveIcon,
        backgroundColor: brand.adaptiveIconBackground,
      },
    },
    plugins: [
      'expo-router',
      'expo-secure-store',
      'expo-font',
      ['expo-splash-screen', { backgroundColor: brand.splashBackground, image: brand.assets.splash }],
      ['expo-notifications', { color: brand.colors.primary }],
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
