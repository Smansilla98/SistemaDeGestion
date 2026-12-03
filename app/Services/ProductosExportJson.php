<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductModifier;

/**
 * Listado de productos e insumos del restaurante en JSON: stock actual, categoría y sabores.
 * El costo solo va para quien puede ver precios de costo.
 */
final class ProductosExportJson
{
    /** @return array{restaurante_id: int, generado_at: string, total: int, productos: list<array<string, mixed>>} */
    public function construir(int $restaurantId, bool $incluirCostos): array
    {
        $productos = Product::query()
            ->withoutGlobalScopes()
            ->where('restaurant_id', $restaurantId)
            ->with([
                'category:id,name',
                'stock' => fn ($q) => $q->where('restaurant_id', $restaurantId),
                'modifiers' => fn ($q) => $q->where('kind', ProductModifier::KIND_VARIANT)->orderBy('sort_order')->orderBy('name'),
            ])
            ->orderBy('type')
            ->orderBy('name')
            ->get();

        $filas = $productos->map(function (Product $p) use ($incluirCostos) {
            $fila = [
                'id' => $p->id,
                'nombre' => $p->name,
                'tipo' => $p->type,
                'categoria' => $p->category?->name,
                'precio_venta' => (float) $p->price,
                'activo' => (bool) $p->is_active,
                'controla_stock' => (bool) $p->has_stock,
                'stock_actual' => $p->stock->first() ? (float) $p->stock->first()->quantity : 0.0,
                'stock_minimo' => $p->stock_minimum,
                'unidad' => $p->unit,
                'sabores' => $p->modifiers->map(fn (ProductModifier $m) => [
                    'id' => $m->id,
                    'nombre' => $m->name,
                    'precio' => $m->price !== null ? (float) $m->price : null,
                    'activo' => (bool) $m->is_active,
                ])->values()->all(),
            ];

            if ($incluirCostos) {
                $fila['costo'] = $p->cost_price !== null ? (float) $p->cost_price : null;
                $fila['costo_insumo'] = $p->unit_cost !== null ? (float) $p->unit_cost : null;
            }

            return $fila;
        })->values()->all();

        return [
            'restaurante_id' => $restaurantId,
            'generado_at' => now()->toIso8601String(),
            'total' => count($filas),
            'productos' => $filas,
        ];
    }
}
