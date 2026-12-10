import { useMemo } from 'react';

import { getEnv } from '@/core/config/env';
import {
  enabledFeatures,
  FEATURES,
  type FeatureContext,
  type FeatureDefinition,
  type FeatureId,
  hasAnyPermission,
  hasModule,
  isFeatureEnabled,
} from '@/core/features/capabilities';
import { registeredModuleIds } from '@/modules/registry';

import { useSessionStore } from '../auth/store/sessionStore';

export function useFeatureContext(): FeatureContext | null {
  const user = useSessionStore((s) => s.user);
  return useMemo(() => {
    if (!user) return null;
    const { variant, brand } = getEnv();
    return { user, brand, registeredModules: registeredModuleIds(variant, brand.modules) };
  }, [user]);
}

export function useFeature(id: FeatureId): boolean {
  const ctx = useFeatureContext();
  return ctx ? isFeatureEnabled(FEATURES[id], ctx) : false;
}

export function useEnabledFeatures(): FeatureDefinition[] {
  const ctx = useFeatureContext();
  return useMemo(() => (ctx ? enabledFeatures(ctx) : []), [ctx]);
}

export function usePermission(permissions: string | readonly string[]): boolean {
  const user = useSessionStore((s) => s.user);
  if (!user) return false;
  return hasAnyPermission(user, typeof permissions === 'string' ? [permissions] : permissions);
}

export function useModule(module: string): boolean {
  const user = useSessionStore((s) => s.user);
  return user ? hasModule(user, module) : false;
}
