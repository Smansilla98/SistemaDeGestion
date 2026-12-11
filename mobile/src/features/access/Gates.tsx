import type { ReactNode } from 'react';

import type { FeatureId } from '@/core/features/capabilities';

import { useFeature, usePermission } from './useCapabilities';

type GateProps = { children: ReactNode; fallback?: ReactNode };

/** Muestra `children` solo si la feature está habilitada (licencia ∧ permiso ∧ backend ∧ módulo). */
export function FeatureGate({ feature, children, fallback = null }: GateProps & { feature: FeatureId }) {
  return <>{useFeature(feature) ? children : fallback}</>;
}

/** Muestra `children` si el usuario tiene alguno de los permisos (`auth/me.permissions`). */
export function PermissionGate({
  anyOf,
  children,
  fallback = null,
}: GateProps & { anyOf: string | readonly string[] }) {
  return <>{usePermission(anyOf) ? children : fallback}</>;
}
