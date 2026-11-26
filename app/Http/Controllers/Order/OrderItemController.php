<?php

namespace App\Http\Controllers\Order;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\OrderService;
use App\Services\Pedidos\ItemsPedidoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Items de un pedido: alta, quitar o reemplazar grupos de items del mismo producto
 * y cambio de estado de cada item (la lógica vive en App\Services\Pedidos).
 */
class OrderItemController extends Controller
{
    public function __construct(
        private OrderService $orderService,
        private ItemsPedidoService $itemsPedido
    ) {}

    /**
     * Agregar item al pedido
     */
    public function addItem(Request $request, Order $order)
    {
        Gate::authorize('update', $order);

        // Verificar que el pedido no esté cerrado
        if ($order->status === Order::STATUS_CERRADO || $order->status === Order::STATUS_CANCELADO) {
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se pueden agregar items a un pedido cerrado o cancelado',
                ], 422);
            }

            return back()->with('error', 'No se pueden agregar items a un pedido cerrado o cancelado');
        }

        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'variant_id' => 'nullable|integer',
            'quantity' => 'required|integer|min:1',
            'observations' => 'nullable|string',
            'modifiers' => 'nullable|array',
            'modifiers.*' => 'exists:product_modifiers,id',
        ]);

        try {
            $orderItem = $this->orderService->addItem($order, $validated);

            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Item agregado al pedido exitosamente',
                    'item_id' => $orderItem->id,
                ]);
            }

            return back()->with('success', 'Item agregado al pedido');
        } catch (\Exception $e) {
            // Si es un error de stock, retornar con el mensaje
            if (str_contains($e->getMessage(), 'Stock insuficiente')) {
                if ($request->expectsJson() || $request->wantsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => $e->getMessage(),
                    ], 422);
                }

                return back()
                    ->with('error', $e->getMessage())
                    ->withInput();
            }

            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            // Re-lanzar otras excepciones
            throw $e;
        }
    }

    /**
     * Elimina un grupo de items (subitems) agrupados por producto en la vista.
     */
    public function removeItemGroup(Request $request, Order $order)
    {
        Gate::authorize('update', $order);

        $validated = $request->validate([
            'old_item_ids' => 'required|string',
        ]);

        $error = $this->itemsPedido->quitarGrupo($order, (string) $validated['old_item_ids']);

        if ($error !== null) {
            return redirect()->route('orders.show', $order)->with('error', $error);
        }

        return redirect()->route('orders.show', $order)->with('success', 'Item(s) eliminado(s) correctamente.');
    }

    /**
     * Reemplaza un grupo de items (misma cantidad) por otro producto.
     */
    public function replaceItemGroup(Request $request, Order $order)
    {
        Gate::authorize('update', $order);

        $validated = $request->validate([
            'old_item_ids' => 'required|string',
            'new_product_id' => 'required|exists:products,id',
            'new_variant_id' => 'nullable|integer',
            'quantity' => 'required|integer|min:1',
            'observations' => 'nullable|string|max:1000',
        ]);

        $error = $this->itemsPedido->reemplazarGrupo($order, $validated);

        if ($error !== null) {
            return redirect()->route('orders.show', $order)->with('error', $error);
        }

        return redirect()->route('orders.show', $order)->with('success', 'Item(s) reemplazado(s) correctamente.');
    }

    /**
     * Actualizar estado de un item del pedido
     */
    public function updateItemStatus(Request $request, OrderItem $item)
    {
        Gate::authorize('update', $item->order);

        $validated = $request->validate([
            'status' => 'required|in:EN_PREPARACION,LISTO,ENTREGADO',
        ]);

        try {
            $order = $this->itemsPedido->actualizarEstadoItem($item, $validated['status']);

            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Estado del item actualizado correctamente',
                    'item' => $item->fresh(['product']),
                    'order' => $order->fresh(),
                    'stats' => $this->itemsPedido->estadisticas($order),
                ]);
            }

            return back()->with('success', 'Estado del item actualizado correctamente');
        } catch (\Exception $e) {
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Error al actualizar el estado: '.$e->getMessage(),
                ], 500);
            }

            return back()->with('error', 'Error al actualizar el estado: '.$e->getMessage());
        }
    }
}
