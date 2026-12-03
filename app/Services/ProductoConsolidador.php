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
 *
 * Dos originales pueden ser un mismo sabor (ej. "Pizza Muzarella" y "Pizza muzza"): para eso
 * hay que nombrar el sabor de ambos en $sabores. Así la unión es explícita y no pasa por accidente.
 */
final class ProductoConsolidador
{
    /**
     * @param  Collection<int, Product>  $origenes
     * @param  array<int, string>  $sabores  id de producto => nombre del sabor
     * @return array{base: string, categoria: int|null, precio_base: float, variantes: list<array{nombre: string, precio: float, origen_ids: list<int>, activa: bool}>}
     */
    public function plan(int $restaurantId, Collection $origenes, string $nombreBase, array $sabores = []): array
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

        $filas = $origenes->map(function (Product $p) use ($nombreBase, $sabores) {
            $sinBase = trim((string) preg_replace('/^'.preg_quote($nombreBase, '/').'\s*/iu', '', (string) $p->name));
            $nombre = $sabores[$p->id] ?? ($sinBase !== '' ? $sinBase : (string) $p->name);

            return ['nombre' => NombreProducto::normalizar($nombre), 'precio' => (float) $p->price, 'id' => $p->id, 'activa' => (bool) $p->is_active, 'nombrado' => isset($sabores[$p->id])];
        })->values();

        // Varios productos con el mismo sabor: solo si cada uno fue nombrado a propósito en $sabores.
        $variantes = $filas->groupBy(fn (array $f) => NombreProducto::clave($f['nombre']))->map(function (Collection $grupo) {
            if ($grupo->count() > 1 && $grupo->contains(fn (array $f) => ! $f['nombrado'])) {
                $nombres = $grupo->pluck('nombre')->unique()->implode(', ');
                throw new InvalidArgumentException("Hay sabores repetidos ({$nombres}). Si son el mismo sabor, nombralos en --sabor; si no, sacá uno.");
            }

            return [
                'nombre' => $grupo->first()['nombre'],
                'precio' => $grupo->first()['precio'],
                'origen_ids' => $grupo->pluck('id')->values()->all(),
                'activa' => $grupo->contains(fn (array $f) => $f['activa']),
            ];
        })->values();

        return [
            'base' => $base,
            'categoria' => $origenes->first()->category_id,
            'precio_base' => (float) $variantes->min('precio'),
            'variantes' => $variantes->all(),
        ];
    }

    /** Aplica el plan en una transacción. */
    public function aplicar(int $restaurantId, Collection $origenes, string $nombreBase, array $sabores = []): Product
    {
        $plan = $this->plan($restaurantId, $origenes, $nombreBase, $sabores);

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
                $principal = $origenes->firstWhere('id', $v['origen_ids'][0]);
                $principal->loadMissing('ingredients');

                $variante = $base->modifiers()->create([
                    'name' => $v['nombre'],
                    'kind' => ProductModifier::KIND_VARIANT,
                    'price' => $v['precio'],
                    'price_modifier' => 0,
                    'is_active' => $v['activa'],
                ]);

                // La receta del original principal pasa a la variante (cada sabor descuenta sus insumos).
                foreach ($principal->ingredients as $insumo) {
                    $variante->ingredients()->attach($insumo->id, ['quantity' => (int) $insumo->pivot->quantity]);
                }

                // Los originales quedan inactivos: salen de la carta, pero conservan su historial de pedidos.
                Product::query()->withoutGlobalScopes()->whereIn('id', $v['origen_ids'])->update(['is_active' => false]);
            }

            return $base->fresh('modifiers');
        });
    }
}
