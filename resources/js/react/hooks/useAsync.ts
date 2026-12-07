import { useCallback, useEffect, useRef, useState } from 'react';
import { HttpError } from '../services/http';

export interface AsyncState<T> {
    data: T | null;
    error: HttpError | null;
    loading: boolean;
    reload: () => void;
}

/**
 * Carga asíncrona con cancelación al desmontar o al cambiar dependencias.
 * Un error que no es HttpError se envuelve para que la UI siempre reciba el mismo tipo.
 */
export function useAsync<T>(task: (signal: AbortSignal) => Promise<T>, deps: readonly unknown[]): AsyncState<T> {
    const [data, setData] = useState<T | null>(null);
    const [error, setError] = useState<HttpError | null>(null);
    const [loading, setLoading] = useState(true);
    const [tick, setTick] = useState(0);
    const taskRef = useRef(task);
    taskRef.current = task;

    useEffect(() => {
        const controller = new AbortController();
        setLoading(true);
        setError(null);
        taskRef
            .current(controller.signal)
            .then((result) => {
                if (!controller.signal.aborted) setData(result);
            })
            .catch((err: unknown) => {
                if (controller.signal.aborted) return;
                setError(err instanceof HttpError ? err : new HttpError(0, 'server', 'Error inesperado.'));
            })
            .finally(() => {
                if (!controller.signal.aborted) setLoading(false);
            });
        return () => controller.abort();
        // eslint-disable-next-line react-hooks/exhaustive-deps -- deps las define quien llama
    }, [...deps, tick]);

    const reload = useCallback(() => setTick((t) => t + 1), []);

    return { data, error, loading, reload };
}
