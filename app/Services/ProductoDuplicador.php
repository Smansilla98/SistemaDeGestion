<?php

namespace App\Services;

use App\Models\Product;
use App\Support\NombreProducto;
use Illuminate\Support\Facades\DB;

/**
 * Copia un producto o insumo con su receta, variantes y extras (con sus insumos).
 * No copia stock ni vínculos con eventos: la copia arranca en cero.
 */
final class ProductoDuplicador
{
    public function duplicar(Product $origen): Product
    {
        return DB::transaction(function () use ($origen) {
            $origen->loadMissing(['ingredients', 'modifiers.ingredients']);

            $copia = $origen->replicate(['name', 'created_at', 'updated_at']);
            $copia->name = $this->nombreLibre($origen);
            $copia->save();

            foreach ($origen->ingredients as $insumo) {
                $copia->ingredients()->attach($insumo->id, $this->datosPivot($insumo->pivot));
            }

            foreach ($origen->modifiers as $modificador) {
                $nuevo = $modificador->replicate(['created_at', 'updated_at']);
                $nuevo->product_id = $copia->id;
                $nuevo->save();

                foreach ($modificador->ingredients as $insumo) {
                    $nuevo->ingredients()->attach($insumo->id, $this->datosPivot($insumo->pivot));
                }
            }

            return $copia;
        });
    }

    /** "Campari (copia)", o "Campari (copia 2)" si ya existe. */
    private function nombreLibre(Product $origen): string
    {
        $nombre = $origen->name.' (copia)';
        $n = 2;

        while (Product::query()->withoutGlobalScopes()
            ->where('restaurant_id', $origen->restaurant_id)
            ->where('name', NombreProducto::normalizar($nombre))
            ->exists()) {
            $nombre = $origen->name." (copia {$n})";
            $n++;
        }

        return $nombre;
    }

    /** @return array<string, mixed> */
    private function datosPivot(object $pivot): array
    {
        return array_filter([
            'quantity' => $pivot->quantity ?? 1,
            'percentage' => $pivot->percentage ?? null,
            'unit' => $pivot->unit ?? null,
        ], fn ($v) => $v !== null);
    }
}
