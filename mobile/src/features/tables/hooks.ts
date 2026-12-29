import { useQuery } from '@tanstack/react-query';
import { z } from 'zod';

import { http } from '@/services/api/http';
import { qk } from '@/services/query/keys';
import { POLL, usePollInterval } from '@/services/query/polling';
import { useApiMutation } from '@/services/query/useApiMutation';

import { orderSchema } from '../orders/api';
import { type TableSort, tableSchema, tablesApi } from './api';

const tableDetailSchema = z.looseObject({ table: tableSchema, orders: z.array(orderSchema).catch([]) });
export type TableDetail = z.infer<typeof tableDetailSchema>;

export function useTables(sectorId: number | null, sort: TableSort, enabled = true) {
  const refetchInterval = usePollInterval(POLL.tables);
  return useQuery({ queryKey: qk.tablesList(sectorId, sort), queryFn: () => tablesApi.list({ sectorId, sort }), refetchInterval, enabled });
}

export function useTablesLayout(sectorId: number | null) {
  const refetchInterval = usePollInterval(POLL.tables);
  return useQuery({ queryKey: qk.tablesLayout(sectorId), queryFn: () => tablesApi.layout(sectorId), refetchInterval });
}

export function useTableDetail(id: number) {
  const refetchInterval = usePollInterval(POLL.tables);
  return useQuery({
    queryKey: qk.table(id),
    queryFn: () => http.get(`/tables/${id}`, tableDetailSchema, { conditional: true }),
    refetchInterval,
    enabled: Number.isFinite(id),
  });
}

export function useCuenta(id: number, enabled = true) {
  return useQuery({ queryKey: qk.tableCuenta(id), queryFn: () => tablesApi.cuenta(id), enabled: enabled && Number.isFinite(id) });
}

const affected = [qk.tables, qk.orders];

export function useTableActions() {
  return {
    occupy: useApiMutation((id: number) => tablesApi.occupy(id), { invalidate: affected, success: 'Mesa ocupada' }),
    free: useApiMutation((id: number) => tablesApi.free(id), { invalidate: affected, success: 'Mesa liberada' }),
    transfer: useApiMutation((v: { id: number; target: number }) => tablesApi.transfer(v.id, v.target), { invalidate: affected, success: 'Mesa transferida' }),
    printCuenta: useApiMutation((id: number) => tablesApi.printCuenta(id), { success: 'Cuenta enviada a imprimir' }),
  };
}
