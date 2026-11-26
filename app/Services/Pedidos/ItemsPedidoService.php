<?php

namespace App\Services\Pedidos;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\OrderService;
use Illuminate\Support\Facades\DB;

/**
 * Operaciones sobre los items de un pedido: quitar o reemplazar un grupo de
 * items del mismo producto, y cambiar el estado de un item (y, con él, el del pedido).
 *
 * Los métodos que devuelven ?string entregan el mensaje de error para el usuario
 * (null si todo salió bien); así el controlador redirige con el mismo texto de siempre.
 */
class ItemsPedidoService
{
    public function __construct(private OrderService $orderService) {}

    /**
     * Quita del pedido los items indicados (IDs separados por coma o espacio).
     */
    public function quitarGrupo(Order $order, string $oldItemIds): ?string
    {
        $ids = $this->idsDesdeTexto($oldItemIds);

        if (empty($ids)) {
            return 'No se encontró ningún item válido para eliminar.';
        }

        $foundIds = OrderItem::where('order_id', $order->id)
            ->whereIn('id', $ids)
            ->pluck('id')
            ->all();

        if (empty($foundIds)) {
            return 'Los items no pertenecen a este pedido.';
        }

        $this->orderService->removeOrderItems($order, $foundIds);

        return null;
    }

    /**
     * Reemplaza un grupo de items (misma cantidad) por otro producto.
     */
    public function reemplazarGrupo(Order $order, array $datos): ?string
    {
        $ids = $this->idsDesdeTexto((string) $datos['old_item_ids']);
        if (empty($ids)) {
            return 'No se encontró ningún item válido para reemplazar.';
        }

        $foundItems = OrderItem::where('order_id', $order->id)
            ->whereIn('id', $ids)
            ->get();

        if ($foundItems->isEmpty()) {
            return 'Los items no pertenecen a este pedido.';
        }

        // Validación adicional: el producto debe pertenecer al mismo restaurante
        $product = Product::findOrFail($datos['new_product_id']);
        if ($product->restaurant_id !== $order->restaurant_id) {
            return 'El producto seleccionado no pertenece a este restaurante.';
        }

        try {
            DB::transaction(function () use ($order, $foundItems, $product, $datos) {
                // 1) Eliminar items antiguos (resta stock inversa)
                $this->orderService->removeOrderItems($order, $foundItems->pluck('id')->all());

                // 2) Agregar el producto nuevo con la cantidad elegida
                $itemData = [
                    'product_id' => $product->id,
                    'quantity' => (int) $datos['quantity'],
                    'observations' => $datos['observations'] ?? null,
                    'variant_id' => $datos['new_variant_id'] ?? null,
                ];

                $this->orderService->addItem($order, $itemData);
            });
        } catch (\Exception $e) {
            return $e->getMessage();
        }

        return null;
    }

    /**
     * Cambia el estado de un item y recalcula el estado del pedido según sus items.
     * Devuelve el pedido recargado. Propaga las excepciones de OrderService.
     */
    public function actualizarEstadoItem(OrderItem $item, string $status): Order
    {
        $this->orderService->updateItemStatus($item, $status);

        // Actualizar estado del pedido si es necesario
        $order = $item->order->fresh();
        $allItemsDelivered = $order->items()
            ->where('status', '!=', 'ENTREGADO')
            ->count() === 0;

        $hasItemsInPreparation = $order->items()
            ->whereIn('status', ['EN_PREPARACION', 'LISTO'])
            ->count() > 0;

        // Si todos los items están entregados, marcar el pedido como ENTREGADO
        if ($allItemsDelivered && $order->status !== 'CERRADO') {
            $order->update(['status' => 'ENTREGADO']);
        }
        // Si hay items en preparación y el pedido está ABIERTO o ENVIADO, cambiar a EN_PREPARACION
        elseif ($hasItemsInPreparation && in_array($order->status, ['ABIERTO', 'ENVIADO'])) {
            $order->update(['status' => 'EN_PREPARACION']);
        }
        // Si el pedido está EN_PREPARACION y todos los items están LISTO o ENTREGADO, cambiar a LISTO
        elseif ($order->status === 'EN_PREPARACION') {
            $allItemsReadyOrDelivered = $order->items()
                ->whereNotIn('status', ['LISTO', 'ENTREGADO'])
                ->count() === 0;
            if ($allItemsReadyOrDelivered && ! $allItemsDelivered) {
                $order->update(['status' => 'LISTO']);
            }
        }

        return $order;
    }

    /** Conteo de items del pedido (total, entregados y pendientes) para la respuesta JSON. */
    public function estadisticas(Order $order): array
    {
        $totalItems = $order->items->count();
        $completedItems = $order->items()->where('status', 'ENTREGADO')->count();

        return [
            'total' => $totalItems,
            'completed' => $completedItems,
            'pending' => $totalItems - $completedItems,
        ];
    }

    /** @return list<int> */
    private function idsDesdeTexto(string $texto): array
    {
        return array_values(array_filter(array_map('intval', preg_split('/[,\s]+/', $texto))));
    }
}
