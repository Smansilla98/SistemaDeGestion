import { useRouter } from 'expo-router';
import { useState } from 'react';

import { isApiError } from '@/services/api/errors';
import { Button, EmptyState, Screen, Text, useToast } from '@/ui';

import { BranchList } from '../components/BranchList';
import { useLogout, useSelectBranch } from '../hooks/useAuth';
import { useSessionStore } from '../store/sessionStore';

/**
 * Elegir sucursal (primera vez, `requires_branch_selection`) o cambiarla desde el perfil.
 * `POST /auth/select-branch` devuelve tokens nuevos atados a la sucursal.
 */
export function BranchSelectScreen({ mode }: { mode: 'initial' | 'switch' }) {
  const router = useRouter();
  const toast = useToast();
  const user = useSessionStore((s) => s.user);
  const select = useSelectBranch();
  const logout = useLogout();
  const [pendingId, setPendingId] = useState<number | null>(null);

  if (!user) return null;

  const onSelect = async (branchId: number) => {
    if (mode === 'switch' && branchId === user.restaurant_id) {
      router.back();
      return;
    }
    setPendingId(branchId);
    try {
      const updated = await select.mutateAsync(branchId);
      toast.show(`Ahora operás en ${updated.restaurant_name ?? 'la sucursal elegida'}.`, 'success');
      if (mode === 'switch') router.back();
    } catch (error) {
      const message =
        isApiError(error) && error.code === 'BRANCH_FORBIDDEN'
          ? 'Ya no tenés acceso a esa sucursal.'
          : isApiError(error)
            ? error.message
            : 'No se pudo cambiar de sucursal.';
      toast.show(message, 'danger');
    } finally {
      setPendingId(null);
    }
  };

  return (
    <Screen edges={mode === 'initial' ? ['top', 'bottom'] : ['bottom']} maxWidth={600}>
      <Text variant="title">{mode === 'initial' ? '¿Dónde vas a operar hoy?' : 'Cambiar de sucursal'}</Text>
      <Text tone="muted">
        {mode === 'initial'
          ? `Hola, ${user.name}. Tenés acceso a varias sucursales: elegí una para empezar.`
          : 'Todo lo que veas y hagas va a ser de la sucursal que elijas.'}
      </Text>
      {user.branches.length === 0 ? (
        <EmptyState title="No tenés sucursales asignadas" message="Pedile a la administración que te asigne una." icon="business-outline" />
      ) : (
        <BranchList
          branches={user.branches}
          currentId={mode === 'switch' ? user.restaurant_id : null}
          pendingId={pendingId}
          disabled={select.isPending}
          onSelect={(b) => onSelect(b.id)}
        />
      )}
      {mode === 'initial' ? (
        <Button label="Cerrar sesión" variant="ghost" icon="log-out-outline" onPress={() => logout.mutate()} loading={logout.isPending} />
      ) : null}
    </Screen>
  );
}
