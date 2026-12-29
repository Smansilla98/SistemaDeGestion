<?php

namespace App\Services\Stock;

use App\Models\Product;
use App\Models\Stock;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Conteo de inventario: el usuario cuenta y carga solo lo que contó. Se ajustan únicamente
 * los productos cuyo conteo difiere del stock del sistema; el resto no se toca.
 */
class ConteoStockService
{
    public function __construct(private StockService $stock) {}

    /**
     * Productos con stock controlado y su cantidad actual.
     *
     * @return Collection<int, array{id:int, name:string, category:?string, actual:int}>
     */
    public function filas(int $restaurantId)
    {
        $cantidades = Stock::where('restaurant_id', $restaurantId)->pluck('quantity', 'product_id');

        return Product::query()
            ->where('restaurant_id', $restaurantId)
            ->where('has_stock', true)
            ->where('is_active', true)
            ->with('category')
            ->orderBy('name')
            ->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'category' => $p->category?->name,
                'actual' => (int) ($cantidades[$p->id] ?? 0),
            ]);
    }

    /**
     * Aplica el conteo. `$contados` es producto_id => cantidad contada (vacío o null = no contado).
     * Devuelve cuántos productos se ajustaron.
     *
     * @param  array<int|string, int|string|null>  $contados
     */
    public function aplicar(int $restaurantId, User $usuario, array $contados, ?string $nota = null): int
    {
        $ajustados = 0;

        DB::transaction(function () use ($restaurantId, $usuario, $contados, $nota, &$ajustados) {
            $actuales = Stock::where('restaurant_id', $restaurantId)->lockForUpdate()->pluck('quantity', 'product_id');

            foreach ($contados as $productoId => $valor) {
                if ($valor === null || $valor === '') {
                    continue; // no contado: no se toca
                }

                $productoId = (int) $productoId;
                $contado = (int) $valor;
                $actual = (int) ($actuales[$productoId] ?? 0);
                if ($contado === $actual) {
                    continue; // sin diferencia: no hay movimiento
                }

                $producto = Product::where('restaurant_id', $restaurantId)->findOrFail($productoId);

                $this->stock->recordMovement([
                    'restaurant_id' => $restaurantId,
                    'product_id' => $producto->id,
                    'user_id' => $usuario->id,
                    'type' => 'AJUSTE',
                    'quantity' => $contado,
                    'reason' => 'Conteo de inventario',
                    'reference' => $nota,
                ]);
                $ajustados++;
            }
        });

        return $ajustados;
    }
}
