import { http } from './http';

/** Usuario autenticado por sesión: mismo payload que /api/auth/me (JwtAuthService::me). */
export interface SessionUser {
    id: number;
    name: string;
    username: string | null;
    email: string | null;
    role: string;
    restaurant_id: number | null;
    restaurant_name: string | null;
    home_restaurant_id: number | null;
    branches: Array<{ id: number; name: string }>;
    requires_branch_selection: boolean;
    is_active: boolean;
    permissions: string[];
    modules: Record<string, unknown>;
}

export const SESSION_ENDPOINT = '/json/sesion';

let cached: Promise<SessionUser> | null = null;

/** Carga la sesión una vez por página; todas las islas comparten la misma promesa. */
export function loadSession(): Promise<SessionUser> {
    cached ??= http.get<SessionUser>(SESSION_ENDPOINT).catch((error: unknown) => {
        cached = null; // permite reintentar tras un error
        throw error;
    });
    return cached;
}

/** Solo para tests y para forzar una recarga después de cambiar de sucursal. */
export function resetSessionCache(): void {
    cached = null;
}

/** Atajo de UI: oculta acciones que el usuario no puede usar. El servidor sigue siendo quien autoriza. */
export function canUse(user: SessionUser | null | undefined, permission: string): boolean {
    return user?.permissions.includes(permission) ?? false;
}
