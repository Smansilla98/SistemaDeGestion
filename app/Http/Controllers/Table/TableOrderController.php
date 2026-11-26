<?php

namespace App\Http\Controllers\Table;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\SubsectorItem;
use App\Models\Table;
use App\Services\Mesas\PedidoDesdeMesaService;
use App\Support\MensajeErrorSeguro;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

/**
 * Pedidos tomados desde el salón (mesa o item de subsector). La lógica vive en
 * App\Services\Mesas\PedidoDesdeMesaService.
 */
class TableOrderController extends Controller
{
    public function __construct(
        private PedidoDesdeMesaService $pedidosMesa
    ) {}

    /**
     * Crear un pedido desde el modal de mesas (AJAX)
     * POST /tables/{table}/orders
     */
    public function storeOrder(Request $request, Table $table)
    {
        if (! in_array(auth()->user()->role, Table::ORDER_TAKER_ROLES, true)) {
            abort(403, 'No tienes permisos para crear pedidos');
        }

        // Asegurar restaurante
        if ($table->restaurant_id !== auth()->user()->restaurant_id) {
            abort(403, 'No tienes acceso a esta mesa');
        }

        // Sentar + pedir: si la mesa está libre, se ocupa y abre sesión acá
        $error = $this->pedidosMesa->validarMesaLista($table, (int) auth()->id());
        if ($error !== null) {
            return response()->json(['success' => false, 'message' => $error], 422);
        }

        $validated = $request->validate([
            'observations' => 'nullable|string',
            'send_to_kitchen' => 'nullable|boolean',
            'idempotency_key' => 'nullable|string|max:26',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.variant_id' => 'nullable|integer',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.observations' => 'nullable|string',
        ]);

        // Normalizar boolean
        $validated['send_to_kitchen'] = $request->boolean('send_to_kitchen');

        try {
            $resultado = $this->pedidosMesa->crearDesdeMesa(
                $table,
                $validated,
                (int) auth()->user()->restaurant_id,
                (int) auth()->id(),
            );
            $order = $resultado['order'];

            if ($resultado['addedToExisting']) {
                return $this->respuestaItemsAgregados($order, $resultado['newItems']);
            }

            return response()->json([
                'success' => true,
                'message' => $resultado['printOk']
                    ? 'Pedido creado. Ticket enviado a la impresora.'
                    : 'Pedido creado. La impresora falló: se reintentará; podés reimprimir desde el pedido.',
                'order_id' => $order->id,
                'order_number' => $order->number,
                'added_to_existing' => false,
                'print_ok' => $resultado['printOk'],
                'kitchen_ticket_url' => route('orders.print.kitchen.auto', $order),
                'comanda_url' => route('orders.print.comanda', $order),
            ]);
        } catch (\Exception $e) {
            Log::error('Error al crear pedido desde mesa', ['error' => $e->getMessage(), 'exception' => $e::class]);

            return response()->json([
                'success' => false,
                'message' => MensajeErrorSeguro::de($e, 'No pudimos abrir el pedido. Reintentá en unos segundos.'),
            ], 422);
        }
    }

    /**
     * Crear pedido desde un item de subsector
     */
    public function storeOrderFromSubsectorItem(Request $request, SubsectorItem $item)
    {
        if (! in_array(auth()->user()->role, Table::ORDER_TAKER_ROLES, true)) {
            abort(403, 'No tienes permisos para crear pedidos');
        }

        // Asegurar restaurante
        if ($item->subsector->restaurant_id !== auth()->user()->restaurant_id) {
            abort(403, 'No tienes acceso a este elemento');
        }

        if ($item->status !== SubsectorItem::STATUS_OCUPADA && $item->status !== SubsectorItem::STATUS_LIBRE) {
            return response()->json([
                'success' => false,
                'message' => 'Solo se pueden tomar pedidos en elementos libres u ocupados.',
            ], 422);
        }

        $validated = $request->validate([
            'observations' => 'nullable|string',
            'send_to_kitchen' => 'nullable|boolean',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.variant_id' => 'nullable|integer',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.observations' => 'nullable|string',
        ]);

        // Normalizar boolean
        $validated['send_to_kitchen'] = $request->boolean('send_to_kitchen');

        try {
            $resultado = $this->pedidosMesa->crearDesdeSubsector(
                $item,
                $validated,
                (int) auth()->user()->restaurant_id,
                (int) auth()->id(),
            );
            $order = $resultado['order'];

            if ($resultado['addedToExisting']) {
                return $this->respuestaItemsAgregados($order, $resultado['newItems']);
            }

            return response()->json([
                'success' => true,
                'message' => 'Pedido creado. Ticket enviado a la impresora.',
                'order_id' => $order->id,
                'order_number' => $order->number,
                'added_to_existing' => false,
                'kitchen_ticket_url' => route('orders.print.kitchen.auto', $order),
                'comanda_url' => route('orders.print.comanda', $order),
            ]);
        } catch (\Exception $e) {
            Log::error('Error al crear pedido desde mesa', [
                'error' => $e->getMessage(),
                'exception' => $e::class,
                'user_id' => auth()->id(),
            ]);

            return response()->json([
                'success' => false,
                'message' => MensajeErrorSeguro::de($e, 'No pudimos abrir el pedido. Reintentá en unos segundos.'),
            ], 500);
        }
    }

    /**
     * Mostrar pedidos de la sesión actual de una mesa (no histórico)
     */
    public function tableOrders(Table $table)
    {
        Gate::authorize('view', $table);

        $table->load('sector');

        $sessionId = $table->current_session_id;
        $orders = collect();

        if ($sessionId) {
            $orders = Order::where('table_id', $table->id)
                ->where('table_session_id', $sessionId)
                ->with(['items.product.category', 'items.modifiers', 'user', 'payments'])
                ->orderBy('created_at', 'desc')
                ->get();
        }

        return view('tables.orders', compact('table', 'orders'));
    }

    /** Respuesta cuando los ítems se agregaron a un pedido ya abierto. */
    private function respuestaItemsAgregados(Order $order, array $newItems)
    {
        return response()->json([
            'success' => true,
            'message' => count($newItems) > 1
                ? count($newItems).' ítems agregados. Se imprimieron solo los nuevos ítems en cocina.'
                : 'Ítem agregado. Se imprimió el ticket del nuevo ítem en cocina.',
            'order_id' => $order->id,
            'order_number' => $order->number,
            'added_to_existing' => true,
            'kitchen_ticket_url' => null,
            'comanda_url' => route('orders.print.comanda', $order),
        ]);
    }
}
