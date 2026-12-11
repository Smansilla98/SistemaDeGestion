import { z } from 'zod';

import { centsToApi, type Cents } from '@/core/format/money';
import { zList, zMoney, zMoneyOrNull, zNum, zStr } from '@/core/schemas/common';
import { productSchema } from '@/features/catalog/api';
import { http } from '@/services/api/http';

/** Administración de productos, variantes/extras y precios masivos (`ProductController`, `ProductExtrasOpsController`). */

export type ProductInput = {
  type: 'PRODUCT' | 'INSUMO';
  name: string;
  categoryId: number | null;
  description?: string;
  price: Cents | null;
  costPrice: Cents | null;
  hasStock: boolean;
  stockMinimum: number;
  isActive: boolean;
  unit?: string;
};

const blank = (v?: string | null) => (v && v.trim() ? v.trim() : null);

function body(p: ProductInput) {
  return {
    type: p.type,
    name: p.name.trim(),
    category_id: p.categoryId,
    description: blank(p.description),
    price: p.price != null ? centsToApi(p.price) : null,
    cost_price: p.costPrice ? centsToApi(p.costPrice) : null,
    has_stock: p.hasStock,
    stock_minimum: p.stockMinimum,
    is_active: p.isActive,
    unit: blank(p.unit),
  };
}

export const pricingRowSchema = z.looseObject({ id: z.number(), name: z.string(), category: zStr, cost_price: zMoneyOrNull, price: zMoney, profit_margin: zNum.nullable().catch(null) });
export type PricingRow = z.infer<typeof pricingRowSchema>;
export type PricingEdit = { id: number; costPrice: Cents | null; price: Cents; margin: number | null; source: 'sale' | 'margin' };

export const PRODUCT_TYPES: Record<string, string> = { PRODUCT: 'A la venta', INSUMO: 'Insumo' };

export const productsApi = {
  list: (params: { search?: string; type?: string | null; categoryId?: number | null; page?: number }) =>
    http.request('/products', {
      schema: zList(productSchema),
      query: { search: params.search || undefined, type: params.type ?? undefined, category_id: params.categoryId ?? undefined, page: params.page ?? 1, per_page: 30 },
    }),
  show: (id: number) => http.get(`/products/${id}`, productSchema),
  create: (p: ProductInput) => http.send('POST', '/products', body(p), productSchema),
  update: (id: number, p: ProductInput) => http.send('PUT', `/products/${id}`, body(p), productSchema),
  setActive: (id: number, isActive: boolean) => http.send('PUT', `/products/${id}`, { is_active: isActive }, productSchema),
  remove: (id: number) => http.send('DELETE', `/products/${id}`, undefined, z.unknown()),
  duplicate: (id: number) => http.send('POST', `/products/${id}/duplicate`, {}, z.looseObject({ id: z.number(), name: z.string() })),
  addVariant: (id: number, v: { name: string; kind: 'VARIANT' | 'EXTRA'; price: Cents }) => http.send('POST', `/products/${id}/variants`, { name: v.name.trim(), kind: v.kind, price: centsToApi(v.price) }, z.unknown()),
  removeVariant: (id: number, variantId: number) => http.send('DELETE', `/products/${id}/variants/${variantId}`, undefined, z.unknown()),
  bulkPricing: () => http.get('/products/bulk-pricing', z.looseObject({ rows: z.array(pricingRowSchema) })),
  saveBulkPricing: (items: PricingEdit[]) =>
    http.send(
      'PUT',
      '/products/bulk-pricing',
      {
        items: items.map((i) => ({
          id: i.id,
          cost_price: i.costPrice ? centsToApi(i.costPrice) : null,
          price: centsToApi(i.price),
          profit_margin: i.margin,
          pricing_source: i.source,
        })),
      },
      z.looseObject({ updated: zNum }),
    ),
};

/** Margen sobre el costo en % con 2 decimales (espejo de `ProductPricingService::profitMargin`). */
export function marginOf(cost: Cents | null, price: Cents): number | null {
  if (!cost || cost <= 0) return null;
  return Math.round(((price - cost) / cost) * 10000) / 100;
}

/** Precio desde costo y margen, al centavo (espejo de `ProductPricingService::salePrice`). */
export function priceFromMargin(cost: Cents, margin: number): Cents {
  return Math.round(cost * (1 + margin / 100)) as Cents;
}
