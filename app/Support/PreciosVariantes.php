<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ProductModifier;

/**
 * Precio a mostrar en la carta: un producto con variantes no tiene precio único,
 * se muestra «$18.000 – $24.000» o «Desde $10.000».
 */
class PreciosVariantes
{
    /** @var array<int, array<int, array{min: float, max: float, cantidad: int}>> */
    private static array $cache = [];

    /** @return array<int, array{min: float, max: float, cantidad: int}> */
    public static function mapa(int $restaurantId): array
    {
        return self::$cache[$restaurantId] ??= ProductModifier::query()
            ->where('kind', ProductModifier::KIND_VARIANT)
            ->where('is_active', true)
            ->whereHas('product', fn ($q) => $q->where('restaurant_id', $restaurantId))
            ->selectRaw('product_id, MIN(price) AS min_price, MAX(price) AS max_price, COUNT(*) AS cantidad')
            ->groupBy('product_id')
            ->toBase()
            ->get()
            ->mapWithKeys(fn ($f) => [(int) $f->product_id => [
                'min' => (float) $f->min_price,
                'max' => (float) $f->max_price,
                'cantidad' => (int) $f->cantidad,
            ]])
            ->all();
    }

    public static function etiqueta(Product $product, int $restaurantId): string
    {
        $v = self::mapa($restaurantId)[$product->id] ?? null;
        if ($v === null) {
            return self::plata((float) $product->price);
        }
        if ($v['min'] === $v['max']) {
            return self::plata($v['min']);
        }

        return $v['cantidad'] > 3
            ? 'Desde '.self::plata($v['min'])
            : self::plata($v['min']).' – '.self::plata($v['max']);
    }

    public static function cantidad(Product $product, int $restaurantId): int
    {
        return self::mapa($restaurantId)[$product->id]['cantidad'] ?? 0;
    }

    public static function plata(float $n): string
    {
        return '$'.number_format($n, 0, ',', '.');
    }

    /** Para tests: la caché vive por proceso. */
    public static function olvidar(): void
    {
        self::$cache = [];
    }
}
