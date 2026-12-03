<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class OrderItem extends Model
{
    use HasFactory;

    // Estados del item
    const STATUS_PENDIENTE = 'PENDIENTE';

    const STATUS_EN_PREPARACION = 'EN_PREPARACION';

    const STATUS_LISTO = 'LISTO';

    const STATUS_ENTREGADO = 'ENTREGADO';

    protected $fillable = [
        'order_id',
        'product_id',
        'product_name_snapshot',
        'quantity',
        'unit_price',
        'unit_price_cents',
        'subtotal',
        'line_total_cents',
        'observations',
        'status',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price' => 'decimal:2',
        'unit_price_cents' => 'integer',
        'subtotal' => 'decimal:2',
        'line_total_cents' => 'integer',
    ];

    /**
     * Relación: Un item pertenece a un pedido
     *
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Relación: Un item pertenece a un producto
     *
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Nombre de la línea para cocina y tickets. Incluye la variante (sabor), por ejemplo
     * "Pizza · Jamón y queso": el snapshot la guarda al vender. Sin snapshot (pedidos viejos),
     * cae al nombre actual del producto.
     */
    public function nombreParaCocina(): string
    {
        return $this->product_name_snapshot ?: (string) ($this->product->name ?? '');
    }

    /*
     * V3 — detalle por producto (COMENTADO, NO ACTIVO).
     * Liberar cuando se avise. Avisa en cocina y en la toma de pedido si un sabor no
     * alcanza para sus insumos, y muestra qué insumos descuenta cada sabor.
     * Requiere hacer público StockService::consumptionPlan (hoy es private).
     *
     * public function alertaDeSabor(StockService $stock, int $restaurantId): ?string
     * {
     *     $variante = $this->modifiers->first(
     *         fn (OrderItemModifier $m) => $m->productModifier?->kind === ProductModifier::KIND_VARIANT
     *     );
     *     $modifierIds = $variante ? [$variante->product_modifier_id] : [];
     *
     *     try {
     *         $stock->ensureStockForSale($restaurantId, $this->product_id, $this->quantity, $modifierIds);
     *
     *         return null;
     *     } catch (\Exception $e) {
     *         return $variante
     *             ? "Sin stock para {$variante->name}: ".$e->getMessage()
     *             : $e->getMessage();
     *     }
     * }
     */

    /**
     * Relación: Un item tiene muchos modificadores
     *
     * @return HasMany<OrderItemModifier, $this>
     */
    public function modifiers(): HasMany
    {
        return $this->hasMany(OrderItemModifier::class);
    }

    /**
     * Ids de variante/extras elegidos: definen qué insumos descontó esta línea.
     *
     * @return list<int>
     */
    public function productModifierIds(): array
    {
        return $this->modifiers()
            ->whereNotNull('product_modifier_id')
            ->pluck('product_modifier_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Obtener todos los estados disponibles
     */
    public static function getStatuses(): array
    {
        return [
            self::STATUS_PENDIENTE,
            self::STATUS_EN_PREPARACION,
            self::STATUS_LISTO,
            self::STATUS_ENTREGADO,
        ];
    }

    /**
     * Calcular subtotal del item (precio * cantidad + modificadores)
     */
    public function calculateSubtotal(): void
    {
        $modifiersTotal = (float) $this->modifiers()->sum('price_modifier');
        $unit = (float) $this->unit_price;
        $qty = (int) $this->quantity;
        $itemSubtotal = ($unit * $qty) + ($modifiersTotal * $qty);
        $this->subtotal = $itemSubtotal;

        if (Schema::hasColumn('order_items', 'unit_price_cents')) {
            $this->unit_price_cents = (int) round($unit * 100);
            $this->line_total_cents = (int) round($itemSubtotal * 100);
        }

        $this->save();
    }
}
