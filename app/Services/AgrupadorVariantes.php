<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductModifier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Junta productos sueltos que en realidad son sabores de uno solo
 * («Pizza Muzarella», «Pizza Napolitana»…) en un producto base con variantes («Pizza»).
 *
 * Los productos viejos no se borran: quedan inactivos para conservar el historial de
 * pedidos y ventas. Desde ahí, se vende el producto base eligiendo la variante.
 */
class AgrupadorVariantes
{
    /** Palabras que se ignoran al armar el nombre de la variante («Empanada de carne» → «Carne»). */
    private const CONECTORES = ['de', 'del', 'con', 'a', 'al', 'la', 'el'];

    /**
     * Sugerencias: productos activos de la misma categoría que empiezan con la misma palabra.
     *
     * @return Collection<int, array{base: string, category_id: int|null, productos: array<int, array{id: int, nombre: string, variante: string, precio: float}>}>
     */
    public function sugerencias(int $restaurantId): Collection
    {
        return $this->candidatos($restaurantId)
            ->groupBy(fn (Product $p) => ($p->category_id ?? 0).'|'.Str::lower($this->primeraPalabra($p->name)))
            ->filter(fn (Collection $g) => $g->count() >= 2)
            ->map(function (Collection $g) {
                $base = $this->primeraPalabra($g->first()->name);

                return [
                    'base' => $base,
                    'category_id' => $g->first()->category_id,
                    'productos' => $g->map(fn (Product $p) => [
                        'id' => (int) $p->id,
                        'nombre' => $p->name,
                        'variante' => $this->nombreVariante($p->name, $base),
                        'precio' => (float) $p->price,
                    ])->sortBy('precio')->values()->all(),
                ];
            })
            ->sortByDesc(fn ($s) => count($s['productos']))
            ->values();
    }

    /**
     * Crea el producto base con una variante por producto y deja los originales inactivos.
     *
     * @param  list<int>  $ids
     */
    public function agrupar(int $restaurantId, array $ids, string $nombreBase): Product
    {
        $nombreBase = trim($nombreBase);
        $productos = Product::withoutGlobalScopes()
            ->where('restaurant_id', $restaurantId)
            ->whereIn('id', array_unique(array_map('intval', $ids)))
            ->with('ingredients')
            ->get();

        if ($nombreBase === '') {
            throw ValidationException::withMessages(['base' => 'Poné el nombre del producto base (ej. «Pizza»).']);
        }
        if ($productos->count() < 2) {
            throw ValidationException::withMessages(['ids' => 'Elegí al menos dos productos para agrupar.']);
        }
        foreach ($productos as $p) {
            if ($p->type !== 'PRODUCT' || ! $p->is_active) {
                throw ValidationException::withMessages(['ids' => "«{$p->name}» no es un producto activo a la venta."]);
            }
            if ($p->has_stock) {
                throw ValidationException::withMessages(['ids' => "«{$p->name}» lleva stock propio: las variantes no llevan stock. Sacale el control de stock o dejalo afuera del grupo."]);
            }
            if ($p->modifiers()->where('kind', ProductModifier::KIND_VARIANT)->exists()) {
                throw ValidationException::withMessages(['ids' => "«{$p->name}» ya tiene variantes propias."]);
            }
        }

        return DB::transaction(function () use ($productos, $nombreBase, $restaurantId) {
            $primero = $productos->first();
            $conFoto = $productos->first(fn (Product $p) => (bool) $p->image);

            $base = Product::create([
                'restaurant_id' => $restaurantId,
                'category_id' => $primero->category_id,
                'name' => $nombreBase,
                'description' => null,
                'price' => (float) $productos->min('price'),
                'image' => $conFoto?->image,
                'has_stock' => false,
                'stock_minimum' => 0,
                'is_active' => true,
                'type' => 'PRODUCT',
            ]);

            $orden = 0;
            foreach ($productos->sortBy('price') as $p) {
                $variante = ProductModifier::create([
                    'product_id' => $base->id,
                    'name' => $this->nombreVariante($p->name, $nombreBase),
                    'kind' => ProductModifier::KIND_VARIANT,
                    'price_modifier' => 0,
                    'price' => (float) $p->price,
                    'is_active' => true,
                    'sort_order' => $orden++,
                ]);

                // La receta del producto viejo pasa a ser la receta propia de la variante.
                $receta = $p->ingredients->mapWithKeys(fn (Product $insumo) => [
                    $insumo->id => ['quantity' => max(1, (int) round((float) $insumo->pivot->quantity))],
                ])->all();
                if ($receta !== []) {
                    $variante->ingredients()->sync($receta);
                }

                // Inactivo, no borrado: los pedidos y reportes anteriores lo siguen mostrando.
                $p->forceFill(['is_active' => false])->save();
            }

            return $base->fresh('variants');
        });
    }

    /**
     * «Pizza Jamón y Morrones» con base «Pizza» → «Jamón Y Morrones»; «Empanada de carne» → «Carne».
     */
    public function nombreVariante(string $nombre, string $base): string
    {
        $resto = trim($nombre);
        $sinBase = preg_replace('/^'.preg_quote(trim($base), '/').'s?\b/iu', '', $resto);
        $resto = trim((string) ($sinBase ?? $resto));
        $palabras = preg_split('/\s+/u', $resto, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        while ($palabras !== [] && in_array(Str::lower($palabras[0]), self::CONECTORES, true)) {
            array_shift($palabras);
        }
        $resto = implode(' ', $palabras);

        return $resto === '' ? $nombre : Str::ucfirst($resto);
    }

    /** @return Collection<int, Product> */
    private function candidatos(int $restaurantId): Collection
    {
        return Product::withoutGlobalScopes()
            ->where('restaurant_id', $restaurantId)
            ->where('type', 'PRODUCT')
            ->where('is_active', true)
            ->where('has_stock', false)
            ->whereDoesntHave('modifiers', fn ($q) => $q->where('kind', ProductModifier::KIND_VARIANT))
            ->orderBy('name')
            ->get(['id', 'name', 'price', 'category_id', 'restaurant_id']);
    }

    private function primeraPalabra(string $nombre): string
    {
        return (string) (preg_split('/\s+/u', trim($nombre), 2)[0] ?? $nombre);
    }
}
