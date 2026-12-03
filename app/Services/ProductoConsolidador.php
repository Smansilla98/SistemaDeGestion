<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductModifier;
use App\Support\NombreProducto;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Une varios productos parecidos (Pizza Capresse, Pizza Napolitana…) en uno solo con variantes
 * (sabores) y su precio. Los productos originales no se borran: quedan inactivos, así los
 * pedidos viejos conservan su historial.
 */
final class ProductoConsolidador
{
    /**
     * Calcula (y opcionalmente aplica) la unión. Devuelve el plan con el nombre de cada variante.
     *
     * @param  Collection<int, Product>  $origenes
     * @return array{base: string, categoria: int|null, precio_base: float, variantes: list<array{nombre: string, precio: float, origen_id: int, activa: bool}>}
     */
    public function plan(int $restaurantId, Collection $origenes, string $nombreBase): array
    {
        if ($origenes->isEmpty()) {
            throw new InvalidArgumentException('No hay productos para unir.');
        }
        if ($origenes->contains(fn (Product $p) => (int) $p->restaurant_id !== $restaurantId || $p->type !== 'PRODUCT')) {
            throw new InvalidArgumentException('Todos los productos tienen que ser vendibles y del mismo restaurante.');
        }

        $base = NombreProducto::normalizar($nombreBase);
        if (Product::query()->withoutGlobalScopes()->where('restaurant_id', $restaurantId)->where('name', $base)->exists()) {
            throw new InvalidArgumentException("Ya existe un producto llamado «{$base}». Elegí otro nombre base o renombralo primero.");
        }

        $variantes = $origenes->map(function (Product $p) use ($nombreBase) {
            $sinBase = trim((string) preg_replace('/^'.preg_quote($nombreBase, '/').'\s*/iu', '', (string) $p->name));

            return [
                'nombre' => NombreProducto::normalizar($sinBase !== '' ? $sinBase : $p->name),
                'precio' => (float) $p->price,
                'origen_id' => $p->id,
                'activa' => (bool) $p->is_active,
            ];
        })->values();

        $repetidos = $variantes->groupBy(fn (array $v) => NombreProducto::clave($v['nombre']))->filter(fn ($g) => $g->count() > 1);
        if ($repetidos->isNotEmpty()) {
            $nombres = $repetidos->flatten(1)->pluck('nombre')->unique()->implode(', ');
            throw new InvalidArgumentException("Hay sabores repetidos ({$nombres}). Unílos antes o sacá uno de la lista.");
        }

        return [
            'base' => $base,
            'categoria' => $origenes->first()->category_id,
            'precio_base' => (float) $variantes->min('precio'),
            'variantes' => $variantes->all(),
        ];
    }

    /** Aplica el plan en una transacción. */
    public function aplicar(int $restaurantId, Collection $origenes, string $nombreBase): Product
    {
        $plan = $this->plan($restaurantId, $origenes, $nombreBase);

        return DB::transaction(function () use ($restaurantId, $origenes, $plan) {
            $base = Product::create([
                'restaurant_id' => $restaurantId,
                'category_id' => $plan['categoria'],
                'name' => $plan['base'],
                'type' => 'PRODUCT',
                'price' => $plan['precio_base'],
                'has_stock' => false,
                'is_active' => true,
            ]);

            foreach ($plan['variantes'] as $v) {
                $origen = $origenes->firstWhere('id', $v['origen_id']);
                $origen->loadMissing('ingredients');

                $variante = $base->modifiers()->create([
                    'name' => $v['nombre'],
                    'kind' => ProductModifier::KIND_VARIANT,
                    'price' => $v['precio'],
                    'price_modifier' => 0,
                    'is_active' => $v['activa'],
                ]);

                // La receta del producto original pasa a la variante (cada sabor descuenta sus insumos).
                foreach ($origen->ingredients as $insumo) {
                    $variante->ingredients()->attach($insumo->id, ['quantity' => (int) $insumo->pivot->quantity]);
                }

                // El original queda inactivo: sale de la carta, pero conserva su historial de pedidos.
                $origen->update(['is_active' => false]);
            }

            return $base->fresh('modifiers');
        });
    }
}
