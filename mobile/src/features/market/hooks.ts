import { useInfiniteQuery, useQuery } from '@tanstack/react-query';

import { marketApi } from './api';

/** Claves de query del mercado: todas bajo `market` para invalidar en bloque tras una escritura. */
export const mk = {
  all: ['market'] as const,
  entrepreneurs: (groupId: number | null) => ['market', 'entrepreneurs', groupId] as const,
  entrepreneur: (id: number) => ['market', 'entrepreneur', id] as const,
  products: (q: string, low: boolean, entrepreneurId: number | null) => ['market', 'products', q, low, entrepreneurId] as const,
  product: (id: number) => ['market', 'product', id] as const,
  consignments: (status: string) => ['market', 'consignments', status] as const,
  consignment: (id: number) => ['market', 'consignment', id] as const,
  cycles: ['market', 'cycles'] as const,
  cycle: (id: number) => ['market', 'cycle', id] as const,
};

export const useEntrepreneurs = (groupId: number | null = null) =>
  useQuery({ queryKey: mk.entrepreneurs(groupId), queryFn: () => marketApi.entrepreneurs(groupId) });

export const useEntrepreneur = (id: number, enabled = true) =>
  useQuery({ queryKey: mk.entrepreneur(id), queryFn: () => marketApi.entrepreneur(id), enabled: enabled && Number.isFinite(id) && id > 0 });

export function useMarketProducts(q: string, low: boolean, entrepreneurId: number | null) {
  return useInfiniteQuery({
    queryKey: mk.products(q, low, entrepreneurId),
    queryFn: ({ pageParam }) => marketApi.products({ q, low, entrepreneurId, page: pageParam }),
    initialPageParam: 1,
    getNextPageParam: (last) => (last.meta && last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined),
  });
}

export const useMarketProduct = (id: number, enabled = true) =>
  useQuery({ queryKey: mk.product(id), queryFn: () => marketApi.product(id), enabled: enabled && Number.isFinite(id) && id > 0 });

export const useConsignments = (status: 'ABIERTA' | 'CERRADA') =>
  useQuery({ queryKey: mk.consignments(status), queryFn: () => marketApi.consignments(status) });

export const useConsignment = (id: number) =>
  useQuery({ queryKey: mk.consignment(id), queryFn: () => marketApi.consignment(id), enabled: Number.isFinite(id) && id > 0 });

export function useCycles() {
  return useInfiniteQuery({
    queryKey: mk.cycles,
    queryFn: ({ pageParam }) => marketApi.cycles(pageParam),
    initialPageParam: 1,
    getNextPageParam: (last) => (last.meta && last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined),
  });
}

export const useCycle = (id: number) => useQuery({ queryKey: mk.cycle(id), queryFn: () => marketApi.cycle(id), enabled: Number.isFinite(id) && id > 0 });
