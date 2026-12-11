import { z } from 'zod';

import type { Cents } from '@/core/format/money';
import { zBool, zList, zMoney, zMoneyOrNull, zNum, zStr } from '@/core/schemas/common';
import { http } from '@/services/api/http';

/** Catálogo de venta: productos, variantes, categorías y descuentos. */

export const variantSchema = z
  .looseObject({ id: z.number(), name: z.string(), price: zMoneyOrNull, kind: zStr, is_active: zBool.optional() })
  .transform((v) => ({ id: v.id, name: v.name, price: v.price, kind: v.kind ?? 'VARIANT' }));
export type ProductVariant = z.infer<typeof variantSchema>;

export const productSchema = z
  .looseObject({
    id: z.number(),
    name: z.string(),
    type: z.string().optional(),
    category_id: z.number().nullable().optional(),
    description: zStr,
    price: zMoney,
    cost_price: zMoneyOrNull.optional(),
    unit: zStr,
    image: zStr,
    has_stock: zBool.optional(),
    stock_minimum: zNum.nullable().optional(),
    is_active: zBool.optional(),
    variants: z.array(variantSchema).optional(),
    /** Sólo en el detalle (aditivo en la API): extras activos, se suman al precio. */
    extras: z.array(variantSchema).optional(),
    current_stock: zNum.nullable().optional(),
  })
  .transform((p) => ({
    id: p.id,
    name: p.name,
    type: p.type ?? 'PRODUCT',
    categoryId: p.category_id ?? null,
    description: p.description,
    price: p.price,
    costPrice: p.cost_price ?? null,
    unit: p.unit,
    image: p.image,
    hasStock: p.has_stock ?? false,
    stockMinimum: p.stock_minimum ?? 0,
    isActive: p.is_active ?? true,
    variants: [...(p.variants ?? []), ...(p.extras ?? []).map((e) => ({ ...e, kind: 'EXTRA' }))],
    currentStock: p.current_stock ?? null,
  }));
export type Product = z.infer<typeof productSchema>;

export const categorySchema = z.looseObject({ id: z.number(), name: z.string() });
export type Category = z.infer<typeof categorySchema>;

export const discountTypeSchema = z
  .looseObject({ id: z.number(), name: z.string(), percentage: zNum, description: zStr, is_active: zBool.optional() })
  .transform((d) => ({ id: d.id, name: d.name, percentage: d.percentage, description: d.description, isActive: d.is_active ?? true }));
export type DiscountType = z.infer<typeof discountTypeSchema>;

const stockRowSchema = z.looseObject({ id: z.number(), current_stock: zNum.nullable().optional() });

export const catalogApi = {
  /** Productos activos para vender (una sola página grande: el catálogo de un local es chico). */
  sellable: () => http.get('/products', zList(productSchema), { query: { active_only: true, per_page: 500 } }),
  categories: () => http.get('/categories', zList(categorySchema)),
  discounts: () => http.get('/catalog/discounts', zList(discountTypeSchema)),
  /** Existencias para marcar "sin stock" (si el usuario tiene `stock.read`). */
  stockLevels: () => http.get('/stock', zList(stockRowSchema), { query: { per_page: 1000 } }),
};

/** Una opción vendible: un producto sin variantes, o una variante concreta (precio propio). */
export type SellableOption = {
  key: string;
  product: Product;
  variantId: number | null;
  name: string;
  price: Cents;
  outOfStock: boolean;
};

export function sellableOptions(products: Product[], stock?: Map<number, number | null>): SellableOption[] {
  return products
    .filter((p) => p.isActive && p.type !== 'INSUMO')
    .flatMap((product): SellableOption[] => {
      const qty = stock?.get(product.id) ?? product.currentStock;
      const outOfStock = product.hasStock && typeof qty === 'number' && qty <= 0;
      const variants = product.variants.filter((v) => v.kind === 'VARIANT');
      if (variants.length === 0) {
        return [{ key: String(product.id), product, variantId: null, name: product.name, price: product.price, outOfStock }];
      }
      return variants.map((v) => ({
        key: `${product.id}:${v.id}`,
        product,
        variantId: v.id,
        name: `${product.name} · ${v.name}`,
        price: v.price ?? product.price,
        outOfStock,
      }));
    });
}

/** Búsqueda sin acentos ni mayúsculas. */
export function normalizeSearch(text: string): string {
  return text
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .trim();
}
