import { type QueryKey, useMutation, useQueryClient } from '@tanstack/react-query';

import { isApiError } from '@/services/api/errors';
import { useToast } from '@/ui';

type Options<TVars, TData> = {
  /** Claves a invalidar al terminar (éxito o error de conflicto). */
  invalidate?: QueryKey[];
  /** Mensaje de éxito; si es función recibe el resultado. */
  success?: string | ((data: TData, vars: TVars) => string | null);
  onSuccess?: (data: TData, vars: TVars) => void;
  /** false: el llamador muestra el error (p. ej. errores de campo en un formulario). */
  toastErrors?: boolean;
};

/** Mensaje para el usuario: el del backend (ya en español) o uno genérico. */
export function errorMessage(error: unknown): string {
  if (isApiError(error)) return error.message;
  return 'Algo salió mal. Reintentá.';
}

/**
 * Mutación estándar: toast de éxito/error con el mensaje del backend, invalidación de claves
 * y refresco forzado ante 409 (otro dispositivo cambió el dato).
 */
export function useApiMutation<TVars, TData>(fn: (vars: TVars) => Promise<TData>, options: Options<TVars, TData> = {}) {
  const queryClient = useQueryClient();
  const toast = useToast();
  const invalidate = () => Promise.all((options.invalidate ?? []).map((queryKey) => queryClient.invalidateQueries({ queryKey })));
  return useMutation({
    mutationFn: fn,
    onSuccess: async (data, vars) => {
      await invalidate();
      const msg = typeof options.success === 'function' ? options.success(data, vars) : options.success;
      if (msg) toast.show(msg, 'success');
      options.onSuccess?.(data, vars);
    },
    onError: async (error) => {
      if (isApiError(error) && (error.kind === 'conflict' || error.kind === 'not_found')) await invalidate();
      if (options.toastErrors !== false) toast.show(errorMessage(error), 'danger');
    },
  });
}
