import type { ReactNode } from 'react';

import { ErrorState, Loader } from './States';

/**
 * Estados estándar de una consulta: cargando (sin datos), error (sin datos) o contenido.
 * Si hay datos viejos y falla un refresco, se sigue mostrando el contenido.
 */
export function QueryView<T>({
  query,
  children,
  loadingLabel,
}: {
  query: { data: T | undefined; isPending: boolean; error: unknown; refetch: () => unknown };
  children: (data: T) => ReactNode;
  loadingLabel?: string;
}) {
  if (query.data !== undefined) return <>{children(query.data)}</>;
  if (query.error) {
    const message = query.error instanceof Error ? query.error.message : undefined;
    return <ErrorState message={message} onRetry={() => void query.refetch()} />;
  }
  return <Loader label={loadingLabel} />;
}
