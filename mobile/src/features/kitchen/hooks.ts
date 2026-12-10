import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useRef, useState } from 'react';
import { Vibration } from 'react-native';

import { parseApiDate } from '@/core/format/dates';
import { offlineQueue } from '@/features/offline/offlineQueue';
import { isOfflineError } from '@/services/api/errors';
import { qk } from '@/services/query/keys';
import { POLL, usePollInterval } from '@/services/query/polling';
import { errorMessage } from '@/services/query/useApiMutation';
import { useToast } from '@/ui';

import { applyItemStatus, type KitchenBoard, kitchenApi, type KitchenItemStatus, newOrderIds } from './api';

export function useKitchenBoard() {
  const refetchInterval = usePollInterval(POLL.kitchen);
  return useQuery({ queryKey: qk.kitchen, queryFn: kitchenApi.board, refetchInterval, placeholderData: (prev) => prev });
}

/** Aviso de comanda nueva: vibración + toast cuando aparece un pedido que no estaba en el tablero anterior. */
export function useNewOrderAlert(board: KitchenBoard | undefined, enabled: boolean) {
  const toast = useToast();
  const previous = useRef<KitchenBoard | undefined>(undefined);
  useEffect(() => {
    if (!board) return;
    const fresh = newOrderIds(previous.current, board);
    previous.current = board;
    if (enabled && fresh.length) {
      Vibration.vibrate([0, 300, 150, 300]);
      const first = board.orders.find((o) => o.id === fresh[0]);
      toast.show(fresh.length === 1 && first ? `Comanda nueva: ${first.place}` : `${fresh.length} comandas nuevas`, 'info');
    }
  }, [board, enabled, toast]);
}

/** Diferencia reloj del servidor − reloj local (los minutos de espera no dependen de la hora del teléfono). */
export function useServerClock(serverTime: string | null | undefined, fetchedAt: number) {
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    const id = setInterval(() => setNow(Date.now()), 30_000);
    return () => clearInterval(id);
  }, []);
  const server = parseApiDate(serverTime);
  const offset = server ? server.getTime() - fetchedAt : 0;
  return now + offset;
}

/** Cambio de estado de ítems con actualización optimista y rollback. */
export function useItemStatus() {
  const queryClient = useQueryClient();
  const toast = useToast();
  return useMutation({
    mutationFn: async (changes: { itemId: number; status: KitchenItemStatus }[]) => {
      for (let i = 0; i < changes.length; i++) {
        const c = changes[i]!;
        try {
          await kitchenApi.setItemStatus(c.itemId, c.status);
        } catch (e) {
          if (!isOfflineError(e)) throw e;
          // Sin red: el cambio queda en la cola (y en pantalla); se envía solo al volver.
          for (const rest of changes.slice(i)) {
            await offlineQueue.enqueue('kitchen.itemStatus', `Cocina: ítem ${rest.itemId} → ${rest.status}`, rest, `kitchen:${rest.itemId}:${rest.status}`);
          }
          return { queued: changes.length - i };
        }
      }
      return { queued: 0 };
    },
    onSuccess: (r) => {
      if (r.queued) toast.show('Sin conexión: el cambio se envía solo al volver la red', 'warning');
    },
    onMutate: async (changes) => {
      await queryClient.cancelQueries({ queryKey: qk.kitchen });
      const previous = queryClient.getQueryData<KitchenBoard>(qk.kitchen);
      if (previous) queryClient.setQueryData<KitchenBoard>(qk.kitchen, changes.reduce((b, c) => applyItemStatus(b, c.itemId, c.status), previous));
      return { previous };
    },
    onError: (error, _changes, ctx) => {
      if (ctx?.previous) queryClient.setQueryData(qk.kitchen, ctx.previous);
      toast.show(errorMessage(error), 'danger');
    },
    onSettled: () => Promise.all([qk.kitchen, qk.orders, qk.tables].map((queryKey) => queryClient.invalidateQueries({ queryKey }))),
  });
}
