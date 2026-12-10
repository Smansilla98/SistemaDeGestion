import { useQuery } from '@tanstack/react-query';
import { useMemo } from 'react';

import { usePermission } from '@/features/access/useCapabilities';
import { qk } from '@/services/query/keys';

import { catalogApi, sellableOptions } from './api';

/** Opciones vendibles con stock marcado (si el usuario puede ver stock). */
export function useSellable() {
  const canSeeStock = usePermission('stock.read');
  const products = useQuery({ queryKey: qk.sellable, queryFn: catalogApi.sellable, staleTime: 5 * 60_000 });
  const categories = useQuery({ queryKey: qk.categories, queryFn: catalogApi.categories, staleTime: 10 * 60_000 });
  const stock = useQuery({ queryKey: qk.stockLevels, queryFn: catalogApi.stockLevels, enabled: canSeeStock, staleTime: 60_000 });
  const options = useMemo(() => {
    if (!products.data) return undefined;
    const map = stock.data ? new Map(stock.data.map((s) => [s.id, s.current_stock ?? null])) : undefined;
    return sellableOptions(products.data, map);
  }, [products.data, stock.data]);
  return { options, categories: categories.data ?? [], query: products };
}

export function useDiscountTypes(enabled = true) {
  return useQuery({ queryKey: qk.discounts, queryFn: catalogApi.discounts, enabled, staleTime: 10 * 60_000 });
}
