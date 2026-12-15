import type { ReactNode } from 'react';

import type { FeatureId } from '@/core/features/capabilities';
import { EmptyState, Screen } from '@/ui';

import { useFeature } from './useCapabilities';

/** Estado "sin acceso" (no es un error): el rol o la licencia no habilitan esta pantalla. */
export function NoAccess({ message }: { message?: string }) {
  return (
    <Screen>
      <EmptyState
        icon="lock-closed-outline"
        title="Sin acceso"
        message={message ?? 'Tu usuario no tiene permiso para esta sección. Si lo necesitás, pedíselo a la administración.'}
      />
    </Screen>
  );
}

/** Pantalla completa sólo si la feature está habilitada (deep links incluidos); si no, "Sin acceso". */
export function FeatureScreen({ feature, children }: { feature: FeatureId; children: ReactNode }) {
  return useFeature(feature) ? <>{children}</> : <NoAccess />;
}
