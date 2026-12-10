import { onlineManager } from '@tanstack/react-query';
import * as Network from 'expo-network';
import { useSyncExternalStore } from 'react';

/** Conecta el estado de red del sistema con TanStack Query (pausa queries/mutaciones sin red). */
export function startNetworkListener(): () => void {
  // Solo `isConnected`: en un local con servidor en la LAN y sin internet, `isInternetReachable` es false
  // pero la API responde igual.
  const apply = (s: { isConnected?: boolean }) => onlineManager.setOnline(s.isConnected !== false);
  void Network.getNetworkStateAsync()
    .then(apply)
    .catch(() => onlineManager.setOnline(true));
  const sub = Network.addNetworkStateListener(apply);
  return () => sub.remove();
}

export function useIsOnline(): boolean {
  return useSyncExternalStore(
    (cb) => onlineManager.subscribe(cb),
    () => onlineManager.isOnline(),
    () => true,
  );
}
