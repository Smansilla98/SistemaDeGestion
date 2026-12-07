import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { canUse, loadSession, resetSessionCache, type SessionUser } from '../services/session';
import { HttpError } from '../services/http';

type SessionState =
    | { status: 'loading'; user: null; error: null }
    | { status: 'ready'; user: SessionUser; error: null }
    | { status: 'error'; user: null; error: HttpError };

type SessionContextValue = SessionState & {
    can: (permission: string) => boolean;
    reload: () => void;
};

const SessionContext = createContext<SessionContextValue | null>(null);

export function SessionProvider({ children }: { children: ReactNode }) {
    const [state, setState] = useState<SessionState>({ status: 'loading', user: null, error: null });
    const [version, setVersion] = useState(0);

    useEffect(() => {
        let alive = true;
        setState({ status: 'loading', user: null, error: null });
        loadSession()
            .then((user) => alive && setState({ status: 'ready', user, error: null }))
            .catch((error: unknown) => {
                if (!alive) return;
                const err = error instanceof HttpError ? error : new HttpError(0, 'server', 'No se pudo cargar la sesión.');
                setState({ status: 'error', user: null, error: err });
            });
        return () => {
            alive = false;
        };
    }, [version]);

    const reload = useCallback(() => {
        resetSessionCache();
        setVersion((v) => v + 1);
    }, []);

    const value = useMemo<SessionContextValue>(
        () => ({
            ...state,
            can: (permission: string) => canUse(state.user, permission),
            reload,
        }),
        [state, reload],
    );

    return <SessionContext.Provider value={value}>{children}</SessionContext.Provider>;
}

export function useSession(): SessionContextValue {
    const ctx = useContext(SessionContext);
    if (!ctx) throw new Error('useSession debe usarse dentro de <SessionProvider>.');
    return ctx;
}
