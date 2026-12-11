import { useMutation } from '@tanstack/react-query';

import { api, getApiClient, getTokenStore } from '@/services/api/instance';
import { queryClient } from '@/services/query/queryClient';

import { unregisterPushDevice } from '../../notifications/push';
import * as authService from '../services/authService';

/** Dependencias reales de los casos de uso de sesión. */
export function createAuthDeps(): authService.AuthDeps {
  return {
    auth: api.auth,
    tokenStore: getTokenStore(),
    queryClient,
    unregisterPush: unregisterPushDevice,
    clearHttpCache: () => getApiClient().clearConditionalCache(),
  };
}

export function useAuthDeps(): authService.AuthDeps {
  return createAuthDeps();
}

export function useLogin() {
  const deps = useAuthDeps();
  return useMutation({
    mutationFn: ({ username, password }: { username: string; password: string }) =>
      authService.login(deps, username, password),
  });
}

export function useSelectBranch() {
  const deps = useAuthDeps();
  return useMutation({
    mutationFn: (restaurantId: number) => authService.selectBranch(deps, restaurantId),
  });
}

export function useLogout() {
  const deps = useAuthDeps();
  return useMutation({ mutationFn: () => authService.logout(deps) });
}
