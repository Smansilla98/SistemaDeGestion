import { create } from 'zustand';

import type { SessionEndReason } from '@/services/api/client';

import type { SessionUser } from '../schemas/auth';

/**
 * Estado de sesión en memoria (Zustand). Los tokens NO viven acá: solo en SecureStore.
 *
 * booting      → leyendo tokens / validando con /auth/me
 * signedOut    → mostrar login
 * needsBranch  → logueado, con varias sucursales y sin elegir (requires_branch_selection)
 * signedIn     → operando en `user.restaurant_id`
 * unreachable  → hay sesión guardada pero no se pudo validar (sin red / servidor caído)
 */
export type SessionStatus = 'booting' | 'signedOut' | 'needsBranch' | 'signedIn' | 'unreachable';

type SessionState = {
  status: SessionStatus;
  user: SessionUser | null;
  /** Último usuario (se conserva tras signOut para que las pantallas se desmonten sin romper). */
  lastUser: SessionUser | null;
  /** Por qué terminó la última sesión (para el mensaje en login). */
  endReason: SessionEndReason | null;
  setUser: (user: SessionUser) => void;
  signOut: (reason?: SessionEndReason | null) => void;
  clearEndReason: () => void;
  setStatus: (status: 'booting' | 'unreachable') => void;
};

export function statusForUser(user: SessionUser): SessionStatus {
  return user.requires_branch_selection ? 'needsBranch' : 'signedIn';
}

export const useSessionStore = create<SessionState>((set) => ({
  status: 'booting',
  user: null,
  lastUser: null,
  endReason: null,
  setUser: (user) => set({ user, lastUser: user, status: statusForUser(user), endReason: null }),
  signOut: (reason = null) => set({ user: null, status: 'signedOut', endReason: reason }),
  clearEndReason: () => set({ endReason: null }),
  setStatus: (status) => set({ status }),
}));

/**
 * Usuario actual (usar dentro del grupo protegido). Durante el cierre de sesión la pantalla puede
 * renderizar una vez más antes de desmontarse: se devuelve el último usuario conocido.
 */
export function useCurrentUser(): SessionUser {
  const user = useSessionStore((s) => s.user ?? s.lastUser);
  if (!user) throw new Error('useCurrentUser fuera de una sesión iniciada');
  return user;
}
