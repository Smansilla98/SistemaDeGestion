<?php

namespace App\Models;

use App\Services\ProductPricingService;
use App\Support\NombreProducto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Facades\Storage;

/**
 * Atributos que algunas pantallas calculan y le asignan al vuelo (no son columnas).
 *
 * @property string $name nombre normalizado al guardar (ver el mutador name())
 * @property float|null $current_stock
 * @property bool|null $is_low_stock
 * @property-read (Pivot&object{quantity: float|int|string, unit: string|null, expected_quantity: float|int|string|null})|null $pivot cantidad y unidad en la receta, o lo esperado en un evento
 */
class Product extends Model
{
    use Concerns\BelongsToRestaurant;
    use HasFactory;

    public const MENSAJE_INACTIVO_STOCK = 'El producto está inactivo: activalo para registrarle ingresos o egresos de stock.';

    protected $fillable = [
        'restaurant_id',
        'category_id',
        'name',
        'description',
        'price',
        'cost_price',
        'image',
        'has_stock',
        'stock_minimum',
        'is_active',
        'type', // PRODUCT o INSUMO
        'unit', // unidad de medida para insumos
        'serving_size', // medida del vaso (cc/ml) para tragos armados por proporción
        'unit_cost', // costo unitario para insumos
        'supplier_id', // proveedor del insumo
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'cost_price' => 'decimal:2',
        'unit_cost' => 'decimal:2',
        'has_stock' => 'boolean',
        'stock_minimum' => 'integer',
        'serving_size' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * Todo nombre se guarda con formato prolijo, venga de la web, la API o un import.
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => NombreProducto::normalizar($value),
        );
    }

    /**
     * Relación: Un producto pertenece a un restaurante
     *
     * @return BelongsTo<Restaurant, $this>
     */
    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    /**
     * Relación: Un producto pertenece a una categoría
     *
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Relación: Un producto tiene muchos modificadores
     *
     * @return HasMany<ProductModifier, $this>
     */
    public function modifiers(): HasMany
    {
        return $this->hasMany(ProductModifier::class);
    }

    /**
     * Variantes activas (ej. sabores de una pizza): definen el precio de venta.
     *
     * @return HasMany<ProductModifier, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductModifier::class)
            ->where('kind', ProductModifier::KIND_VARIANT)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name');
    }

    /**
     * Si tiene variantes activas, no se puede vender sin elegir una.
     */
    public function hasVariants(): bool
    {
        return $this->variants()->exists();
    }

    /**
     * Relación: Un producto puede estar en muchos eventos
     *
     * @return BelongsToMany<Event, $this>
     */
    public function events(): BelongsToMany
    {
        return $this->belongsToMany(Event::class, 'event_products')
            ->withPivot('expected_quantity', 'actual_quantity', 'notes')
            ->withTimestamps();
    }

    /**
     * Relación: Un producto tiene muchas entradas de pedido
     *
     * @return HasMany<OrderItem, $this>
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Relación: Un producto tiene stock
     *
     * @return HasMany<Stock, $this>
     */
    public function stock(): HasMany
    {
        return $this->hasMany(Stock::class);
    }

    /**
     * Relación: Un producto tiene movimientos de stock
     *
     * @return HasMany<StockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * Relación: Un producto vendible puede estar compuesto por insumos (receta).
     * product_id = este producto, ingredient_id = producto tipo INSUMO.
     *
     * @return BelongsToMany<Product, $this>
     */
    public function ingredients(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_ingredients', 'product_id', 'ingredient_id')
            ->withPivot('quantity', 'percentage', 'unit')
            ->withTimestamps();
    }

    /**
     * Relación: Un insumo puede ser usado en varios productos (recetas que lo incluyen).
     *
     * @return BelongsToMany<Product, $this>
     */
    public function usedInProducts(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_ingredients', 'ingredient_id', 'product_id')
            ->withPivot('quantity', 'percentage', 'unit')
            ->withTimestamps();
    }

    /**
     * Relación: Un insumo puede tener un proveedor
     *
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * Obtener el stock actual del producto en un restaurante
     */
    public function getCurrentStock(int $restaurantId): int
    {
        $stock = Stock::where('restaurant_id', $restaurantId)
            ->where('product_id', $this->id)
            ->first();

        return $stock ? $stock->quantity : 0;
    }

    /**
     * Verificar si es un producto vendible
     */
    public function isProduct(): bool
    {
        return $this->type === 'PRODUCT';
    }

    /**
     * Verificar si es un insumo
     */
    public function isInsumo(): bool
    {
        return $this->type === 'INSUMO';
    }

    /**
     * Porcentaje de ganancia sobre costo.
     *
     * Ejemplo: costo 1, venta 2 = 100%.
     */
    public function getProfitMarginAttribute(): ?float
    {
        return app(ProductPricingService::class)->profitMargin(
            $this->cost_price !== null ? (float) $this->cost_price : null,
            $this->price !== null ? (float) $this->price : null
        );
    }

    /**
     * Scope para filtrar solo productos vendibles
     */
    public function scopeProducts($query)
    {
        return $query->where('type', 'PRODUCT');
    }

    /**
     * Scope para filtrar solo insumos
     */
    public function scopeInsumos($query)
    {
        return $query->where('type', 'INSUMO');
    }

    /**
     * Productos configurados para controlar stock o que ya tienen una fila de stock cargada.
     *
     * Un insumo puede conservar una fila de stock aunque el checkbox «Maneja stock»
     * esté desactivado. En ese caso sigue descontándose en las recetas y debe
     * aparecer en los listados de stock para poder cargarle movimientos.
     */
    public function scopeStockTrackedOrLoaded(Builder $query, int $restaurantId): Builder
    {
        return $query->where(function (Builder $query) use ($restaurantId) {
            $query->where('has_stock', true)
                ->orWhereHas('stock', fn (Builder $stockQuery) => $stockQuery->where('restaurant_id', $restaurantId));
        });
    }

    /**
     * Indica si el producto tiene receta (insumos asociados).
     */
    public function hasRecipe(): bool
    {
        return $this->ingredients()->exists();
    }

    /** URL pública de la foto del producto, o null si no tiene. */
    public function imageUrl(): ?string
    {
        return $this->image ? Storage::disk('public')->url($this->image) : null;
    }
}
