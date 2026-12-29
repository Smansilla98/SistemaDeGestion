<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class Stock extends Model
{
    use HasFactory;

    protected $fillable = [
        'restaurant_id',
        'product_id',
        'quantity',
        'minimum_stock',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'minimum_stock' => 'integer',
    ];

    /**
     * Stock actual de todos los productos, en una sola consulta (para listados).
     *
     * @return Collection<int, int> product_id => cantidad
     */
    public static function cantidades(int $restaurantId): Collection
    {
        return self::query()->where('restaurant_id', $restaurantId)->pluck('quantity', 'product_id')->map(fn ($q) => (int) $q);
    }

    /**
     * Relación: Un stock pertenece a un restaurante
     *
     * @return BelongsTo<Restaurant, $this>
     */
    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    /**
     * Relación: Un stock pertenece a un producto
     *
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
