import { useQuery } from '@tanstack/react-query';

import { usePermission } from '@/features/access/useCapabilities';
import { qk } from '@/services/query/keys';
import { POLL, usePollInterval } from '@/services/query/polling';

import { cashApi } from './api';

export function useCashSummary(sessionId: number | null, enabled = true) {
  const refetchInterval = usePollInterval(POLL.cash);
  return useQuery({ queryKey: qk.cashSummary(sessionId), queryFn: () => cashApi.summary(sessionId), refetchInterval, enabled });
}

export function useRegisters() {
  return useQuery({ queryKey: qk.cashRegisters, queryFn: cashApi.registers, staleTime: 5 * 60_000 });
}

export function usePaymentMethods() {
  const can = usePermission('payment-methods.read');
  return useQuery({
    queryKey: qk.paymentMethods,
    queryFn: async () => (await cashApi.paymentMethods()).sort((a, b) => a.sortOrder - b.sortOrder),
    staleTime: 10 * 60_000,
    enabled: can,
  });
}

export function useCashSessions() {
  return useQuery({ queryKey: qk.cashSessions, queryFn: cashApi.sessions });
}

export function useCashSessionDetail(id: number) {
  return useQuery({ queryKey: qk.cashSessionDetail(id), queryFn: () => cashApi.sessionDetail(id), enabled: Number.isFinite(id) });
}

export function useQuickOrders() {
  const refetchInterval = usePollInterval(POLL.cash);
  return useQuery({ queryKey: qk.quickOrders, queryFn: cashApi.quickOrders, refetchInterval });
}
