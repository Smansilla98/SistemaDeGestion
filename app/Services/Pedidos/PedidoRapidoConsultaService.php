<?php

namespace App\Services\Pedidos;

use App\Models\CashRegisterSession;
use App\Models\DiscountType;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * Consultas de pedidos rápidos (consumo en barra, sin mesa): listados, APIs de
 * lectura y datos para los formularios de cobro.
 */
class PedidoRapidoConsultaService
{
    /** Sesión de caja abierta del restaurante, si existe. */
    public function sesionCajaAbierta(int $restaurantId): ?CashRegisterSession
    {
        return CashRegisterSession::where('restaurant_id', $restaurantId)
            ->where('status', 'ABIERTA')
            ->first();
    }

    /** Pedidos rápidos activos: sin mesa, sin subsector y no cerrados ni cancelados. */
    public function pedidosActivos(int $restaurantId): Collection
    {
        return Order::where('restaurant_id', $restaurantId)
            ->whereNull('table_id')
            ->whereNull('subsector_item_id')
            ->where('status', '!=', Order::STATUS_CERRADO)
            ->where('status', '!=', Order::STATUS_CANCELADO)
            ->with(['user', 'items'])
            ->orderBy('created_at', 'desc')
            ->get();
    }

    /** Pedidos activos en el formato que consume la API de la pantalla rápida. */
    public function listadoApi(int $restaurantId): Collection
    {
        return $this->pedidosActivos($restaurantId)->map(function ($order) {
            return [
                'id' => $order->id,
                'number' => $order->number,
                'customer_name' => $order->customer_name,
                'user_name' => $order->user->name,
                'items_count' => $order->items->count(),
                'total' => $order->total,
                'status' => $order->status,
                'created_at' => $order->created_at->format('d/m/Y H:i'),
            ];
        });
    }

    /** Clientes con pedido rápido abierto (un registro por cliente). */
    public function clientesApi(int $restaurantId): Collection
    {
        return Order::where('restaurant_id', $restaurantId)
            ->whereNull('table_id')
            ->whereNull('subsector_item_id')
            ->where('status', '!=', Order::STATUS_CERRADO)
            ->where('status', '!=', Order::STATUS_CANCELADO)
            ->whereNotNull('customer_name')
            ->select('customer_name', 'id', 'number', 'total', 'status')
            ->distinct()
            ->orderBy('customer_name')
            ->get()
            ->map(function ($order) {
                return [
                    'id' => $order->id,
                    'number' => $order->number,
                    'customer_name' => $order->customer_name,
                    'total' => $order->total,
                    'status' => $order->status,
                ];
            });
    }

    /** Detalle de un pedido rápido para la API (carga sus relaciones). */
    public function detalleApi(Order $order): array
    {
        $order->load(['items.product.category', 'items.modifiers', 'user']);

        return [
            'id' => $order->id,
            'number' => $order->number,
            'customer_name' => $order->customer_name,
            'observations' => $order->observations,
            'total' => $order->total,
            'status' => $order->status,
            'items' => $order->items->map(function ($item) {
                return [
                    'product_id' => $item->product_id,
                    'product_name' => $item->product->name,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'subtotal' => $item->subtotal,
                    'observations' => $item->observations,
                    'modifiers' => $item->modifiers->pluck('id')->toArray(),
                ];
            }),
        ];
    }

    /** Productos vendibles y activos, agrupados por nombre de categoría. */
    public function productosAgrupadosPorCategoria(int $restaurantId): Collection
    {
        return Product::where('restaurant_id', $restaurantId)
            ->where('type', 'PRODUCT')
            ->where('is_active', true)
            ->with('category')
            ->orderBy('name')
            ->get()
            ->groupBy(function ($product) {
                return $product->category ? $product->category->name : 'Sin Categoría';
            });
    }

    /** Tipos de descuento activos del restaurante. */
    public function tiposDescuentoActivos(int $restaurantId): Collection
    {
        return DiscountType::where('restaurant_id', $restaurantId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }
}
