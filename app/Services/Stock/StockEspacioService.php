<?php

namespace App\Services\Stock;

use App\Models\MarketProduct;
use App\Models\Product;
use App\Models\Stock;
use Illuminate\Support\Collection;

/**
 * Lista única del stock: lo del espacio (Feria), lo del bar (recetas e insumos) y lo de los emprendedores.
 *
 * Cada fuente guarda sus datos donde siempre (MarketProduct para Feria, Product/Stock para el bar),
 * así las ventas del bar siguen descontando solas. Acá sólo se unifica la lectura y las acciones.
 */
class StockEspacioService
{
    public const ORIGEN_ESPACIO = 'espacio';

    public const ORIGEN_BAR = 'bar';

    public const ORIGEN_EMPRENDEDOR = 'emprendedor';

    /**
     * @param  array{origen?: ?string, q?: ?string, entrepreneur_id?: ?int, bajo?: bool}  $filtros
     * @return Collection<int, array<string, mixed>>
     */
    public function filas(int $restaurantId, array $filtros = []): Collection
    {
        $origen = $filtros['origen'] ?? null;
        $entrepreneurId = ! empty($filtros['entrepreneur_id']) ? (int) $filtros['entrepreneur_id'] : null;
        if ($entrepreneurId !== null) {
            $origen = self::ORIGEN_EMPRENDEDOR;
        }

        $filas = collect();

        if ($origen === null || in_array($origen, [self::ORIGEN_ESPACIO, self::ORIGEN_EMPRENDEDOR], true)) {
            $q = MarketProduct::query()->where('restaurant_id', $restaurantId)->with('entrepreneur');
            if ($origen === self::ORIGEN_ESPACIO) {
                $q->whereNull('entrepreneur_id');
            }
            if ($origen === self::ORIGEN_EMPRENDEDOR) {
                $q->whereNotNull('entrepreneur_id');
            }
            if ($entrepreneurId !== null) {
                $q->where('entrepreneur_id', $entrepreneurId);
            }
            if (! empty($filtros['q'])) {
                $q->where('name', 'like', '%'.$filtros['q'].'%');
            }
            $filas = $filas->merge($q->get()->map(fn (MarketProduct $p) => $this->filaMercado($p)));
        }

        if ($origen === null || $origen === self::ORIGEN_BAR) {
            $stocks = Stock::query()->where('restaurant_id', $restaurantId)->pluck('quantity', 'product_id');
            $q = Product::query()->where('restaurant_id', $restaurantId)->where('is_active', true)
                ->where(fn ($w) => $w->where('has_stock', true)->orWhere('type', 'INSUMO'));
            if (! empty($filtros['q'])) {
                $q->where('name', 'like', '%'.$filtros['q'].'%');
            }
            $filas = $filas->merge($q->get()->map(fn (Product $p) => $this->filaBar($p, (float) ($stocks[$p->id] ?? 0))));
        }

        if (! empty($filtros['bajo'])) {
            $filas = $filas->filter(fn (array $f) => $f['bajo']);
        }

        return $filas->sortBy(fn (array $f) => mb_strtolower($f['nombre']))->values();
    }

    /** Cuántos productos del espacio y del bar están bajo su mínimo. */
    public function bajoMinimo(int $restaurantId): int
    {
        return $this->filas($restaurantId, ['origen' => null])
            ->filter(fn (array $f) => $f['bajo'] && in_array($f['origen'], [self::ORIGEN_ESPACIO, self::ORIGEN_BAR], true))
            ->count();
    }

    /** @return array<string, mixed> */
    private function filaMercado(MarketProduct $p): array
    {
        $minimo = $p->min_stock !== null ? (float) $p->min_stock : null;
        $cantidad = (float) $p->stock_quantity;
        $origen = $p->entrepreneur_id ? self::ORIGEN_EMPRENDEDOR : self::ORIGEN_ESPACIO;

        return [
            'key' => 'market:'.$p->id,
            'id' => $p->id,
            'kind' => 'market',
            'origen' => $origen,
            'origen_label' => $origen === self::ORIGEN_ESPACIO ? 'Espacio' : 'Emprendedor · '.($p->entrepreneur?->business_name ?? '—'),
            'nombre' => $p->name,
            'categoria' => $p->category,
            'unidad' => $p->unit,
            'cantidad' => $cantidad,
            'minimo' => $minimo,
            'bajo' => $minimo !== null && $cantidad <= $minimo,
            'activo' => (bool) $p->is_active,
            'precio' => $p->price_cents,
            'precio_emprendedor' => $p->entrepreneur_price_cents,
            'ficha_url' => route('market.products.show', $p),
            'editar_url' => route('market.products.edit', $p),
            'movimiento_url' => route('market.products.move', $p),
            'minimo_url' => route('market.products.minimo', $p),
            'minimo_campo' => 'min_stock',
            'tipos' => ['INGRESO' => 'Ingreso', 'VENTA' => 'Salida (venta o consumo)', 'AJUSTE_MAS' => 'Ajuste +', 'AJUSTE_MENOS' => 'Ajuste −'],
            'decimales' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function filaBar(Product $p, float $cantidad): array
    {
        $minimo = $p->stock_minimum !== null ? (float) $p->stock_minimum : null;

        return [
            'key' => 'bar:'.$p->id,
            'id' => $p->id,
            'kind' => 'bar',
            'origen' => self::ORIGEN_BAR,
            'origen_label' => 'Bar',
            'nombre' => $p->name,
            'categoria' => $p->type === 'INSUMO' ? 'Insumo' : 'Producto a la venta',
            'unidad' => $p->type === 'INSUMO' ? ($p->unit ?: 'unidad') : 'unidad',
            'cantidad' => $cantidad,
            'minimo' => $minimo,
            'bajo' => $minimo !== null && $cantidad <= $minimo,
            'activo' => true,
            'precio' => null,
            'precio_emprendedor' => null,
            'ficha_url' => route('products.show', $p),
            'editar_url' => route('products.edit', $p),
            'movimiento_url' => route('stock.espacio.movement'),
            'minimo_url' => route('stock.espacio.minimo', $p),
            'minimo_campo' => 'stock_minimum',
            'tipos' => ['ENTRADA' => 'Ingreso', 'SALIDA' => 'Salida (consumo)', 'AJUSTE' => 'Ajuste (cantidad contada)'],
            'decimales' => false,
        ];
    }
}
