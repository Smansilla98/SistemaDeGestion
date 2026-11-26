<?php

namespace App\Services\Mesas;

use App\Jobs\PrintKitchenTicket;
use App\Models\Order;
use App\Models\SubsectorItem;
use App\Models\Table;
use App\Models\TableSession;
use App\Services\OrderService;
use App\Services\PrintService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Pedidos tomados desde el salón: desde una mesa o desde un item de subsector (barra, banco).
 * Si el lugar ya tiene un pedido abierto, los ítems nuevos se agregan a ese pedido y sólo
 * se imprimen los ítems nuevos.
 */
class PedidoDesdeMesaService
{
    public function __construct(
        private OrderService $orderService,
        private PrintService $printService
    ) {}

    /**
     * Prepara la mesa para tomar pedido (la ocupa y abre sesión si estaba libre).
     * Devuelve el mensaje de error o null si la mesa quedó lista.
     */
    public function validarMesaLista(Table $table, int $userId): ?string
    {
        try {
            $this->orderService->ensureTableReadyForOrder($table, $userId);
            $table->refresh();
        } catch (\Throwable $e) {
            return $e->getMessage() ?: 'No se pudo preparar la mesa.';
        }

        $session = TableSession::find($table->current_session_id);
        if (! $session || ! $session->isOpen()) {
            return 'No se pudo abrir la sesión de la mesa. Reintentá.';
        }

        return null;
    }

    /**
     * @return array{order: Order, addedToExisting: bool, newItems: array, printOk: bool}
     */
    public function crearDesdeMesa(Table $table, array $validated, int $restaurantId, int $userId): array
    {
        $order = null;
        $addedToExisting = false;

        // Si la mesa ya tiene un pedido abierto, agregar ítems a ese pedido e imprimir solo los nuevos
        if ($table->current_order_id) {
            $existingOrder = Order::find($table->current_order_id);
            if ($existingOrder && $existingOrder->table_id == $table->id
                && ! in_array($existingOrder->status, [Order::STATUS_CERRADO, Order::STATUS_CANCELADO])) {
                $order = $existingOrder;
                $addedToExisting = true;
            }
        }

        if ($addedToExisting && $order) {
            $newItems = [];
            foreach ($validated['items'] as $itemData) {
                $newItems[] = $this->orderService->addItem($order, $itemData);
            }
            $order->load(['table', 'items.product', 'items.modifiers']);

            if ($validated['send_to_kitchen']) {
                $this->imprimirItemsNuevos($order, $newItems);
            }

            return ['order' => $order, 'addedToExisting' => true, 'newItems' => $newItems, 'printOk' => true];
        }

        // Pedido nuevo atómico (items en la misma transacción)
        $order = $this->orderService->createOrder([
            'restaurant_id' => $restaurantId,
            'table_id' => $table->id,
            'user_id' => $userId,
            'observations' => $validated['observations'] ?? null,
            'items' => $validated['items'],
            'idempotency_key' => $validated['idempotency_key'] ?? null,
            'ensure_table_occupied' => true,
        ]);

        $order->load(['table', 'items.product', 'items.modifiers']);

        $printOk = true;
        if ($validated['send_to_kitchen']) {
            try {
                $this->orderService->sendToKitchen($order);
            } catch (\Throwable $e) {
                Log::warning('sendToKitchen: '.$e->getMessage(), ['order_id' => $order->id]);
            }
            try {
                $printer = $this->printService->getPrinterForKitchenTicket($order->restaurant_id);
                if ($printer) {
                    $this->printService->printKitchenTicket($order, $printer);
                    $order->forceFill(['kitchen_printed_at' => now()])->saveQuietly();
                }
            } catch (\Exception $e) {
                $printOk = false;
                Log::warning('Error al imprimir ticket: '.$e->getMessage(), ['order_id' => $order->id]);
                DB::afterCommit(fn () => PrintKitchenTicket::dispatch($order->id)->onQueue('printing'));
            }
        }

        return ['order' => $order, 'addedToExisting' => false, 'newItems' => [], 'printOk' => $printOk];
    }

    /**
     * @return array{order: Order, addedToExisting: bool, newItems: array}
     */
    public function crearDesdeSubsector(SubsectorItem $item, array $validated, int $restaurantId, int $userId): array
    {
        $order = null;
        $addedToExisting = false;

        if ($item->current_order_id) {
            $existingOrder = Order::find($item->current_order_id);
            if ($existingOrder && $existingOrder->subsector_item_id == $item->id
                && ! in_array($existingOrder->status, [Order::STATUS_CERRADO, Order::STATUS_CANCELADO])) {
                $order = $existingOrder;
                $addedToExisting = true;
            }
        }

        if ($addedToExisting && $order) {
            $newItems = [];
            foreach ($validated['items'] as $itemData) {
                $newItems[] = $this->orderService->addItem($order, $itemData);
            }
            $order->load(['subsectorItem.subsector', 'items.product', 'items.modifiers']);

            if ($validated['send_to_kitchen']) {
                $this->imprimirItemsNuevos($order, $newItems);
            }

            return ['order' => $order, 'addedToExisting' => true, 'newItems' => $newItems];
        }

        $data = [
            'restaurant_id' => $restaurantId,
            'subsector_item_id' => $item->id,
            'user_id' => $userId,
            'observations' => $validated['observations'] ?? null,
            'items' => $validated['items'],
        ];
        $order = $this->orderService->createOrder($data);

        foreach ($data['items'] as $itemData) {
            $this->orderService->addItem($order, $itemData);
        }

        $order->load(['subsectorItem.subsector', 'items.product', 'items.modifiers']);

        if ($validated['send_to_kitchen']) {
            try {
                $printer = $this->printService->getPrinterForKitchenTicket($order->restaurant_id);
                if ($printer) {
                    $this->printService->printKitchenTicket($order, $printer);
                }
            } catch (\Exception $e) {
                Log::warning('Error al imprimir ticket: '.$e->getMessage(), ['order_id' => $order->id]);
            }
        }

        return ['order' => $order, 'addedToExisting' => false, 'newItems' => []];
    }

    /** Un ticket por cada ítem nuevo (no el pedido completo). */
    private function imprimirItemsNuevos(Order $order, array $newItems): void
    {
        $printer = $this->printService->getPrinterForKitchenTicket($order->restaurant_id);
        foreach ($newItems as $orderItem) {
            try {
                $this->printService->printItemTicket($order, $orderItem, $printer);
            } catch (\Exception $e) {
                Log::warning('Error al imprimir ticket ítem: '.$e->getMessage(), ['item_id' => $orderItem->id]);
            }
        }
    }
}
