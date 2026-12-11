import { z } from 'zod';

import { zBool, zNum, zStr } from '@/core/schemas/common';
import { http } from '@/services/api/http';

/** ABM de categorías, sectores y tipos de descuento (`CatalogOpsController`). */

export type CatalogKind = 'categories' | 'sectors' | 'discounts';

export const catalogItemSchema = z.looseObject({
  id: z.number(),
  name: z.string(),
  description: zStr,
  is_active: zBool.catch(true),
  display_order: zNum.nullable().optional(),
  percentage: zNum.nullable().optional(),
});
export type CatalogItem = z.infer<typeof catalogItemSchema>;

export type CatalogItemInput = { name: string; description?: string; isActive: boolean; displayOrder?: number | null; percentage?: number | null };

export const CATALOG_KINDS: Record<CatalogKind, { title: string; singular: string; icon: string }> = {
  categories: { title: 'Categorías', singular: 'categoría', icon: 'albums-outline' },
  sectors: { title: 'Sectores', singular: 'sector', icon: 'map-outline' },
  discounts: { title: 'Descuentos', singular: 'descuento', icon: 'pricetag-outline' },
};

function body(kind: CatalogKind, v: CatalogItemInput) {
  const base: Record<string, unknown> = { name: v.name.trim(), description: v.description?.trim() || null, is_active: v.isActive };
  if (kind === 'categories') base.display_order = v.displayOrder ?? null;
  if (kind === 'discounts') base.percentage = v.percentage ?? 0;
  return base;
}

export const catalogAdminApi = {
  list: (kind: CatalogKind) => http.get(`/catalog/${kind}`, z.array(catalogItemSchema)),
  save: (kind: CatalogKind, id: number | null, v: CatalogItemInput) =>
    id ? http.send('PUT', `/catalog/${kind}/${id}`, body(kind, v), z.unknown()) : http.send('POST', `/catalog/${kind}`, body(kind, v), z.unknown()),
  remove: (kind: CatalogKind, id: number) => http.send('DELETE', `/catalog/${kind}/${id}`, undefined, z.unknown()),
};
