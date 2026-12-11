import { useQuery } from '@tanstack/react-query';
import { z } from 'zod';

import { getEnv } from '@/core/config/env';
import { http } from '@/services/api/http';

/** B12: `GET /health` informa `min_app_version`; si la app instalada es menor, se pide actualizar. */

const healthSchema = z.looseObject({ status: z.string().optional(), min_app_version: z.string().nullable().optional() });

/** Compara semver simple ("2.10.1" > "2.9"). Devuelve <0, 0 o >0. */
export function compareVersions(a: string, b: string): number {
  const pa = a.split(/[.+-]/).map((x) => parseInt(x, 10) || 0);
  const pb = b.split(/[.+-]/).map((x) => parseInt(x, 10) || 0);
  for (let i = 0; i < Math.max(pa.length, pb.length, 3); i++) {
    const d = (pa[i] ?? 0) - (pb[i] ?? 0);
    if (d !== 0) return d;
  }
  return 0;
}

export function isUpdateRequired(installed: string, min: string | null | undefined): boolean {
  return !!min && min.trim() !== '' && compareVersions(installed, min.trim()) < 0;
}

export function useUpdateRequired(): { required: boolean; min: string | null } {
  const q = useQuery({
    queryKey: ['health'],
    queryFn: () => http.get('/health', healthSchema),
    staleTime: 60 * 60 * 1000,
    retry: false,
    // Sin red o servidor viejo: no se bloquea la app.
    throwOnError: false,
  });
  const min = q.data?.min_app_version ?? null;
  return { required: isUpdateRequired(getEnv().appVersion, min), min };
}
