<?php

namespace App\Http\Controllers\Order;

use App\Enums\OrderStatus;
use App\Exceptions\InvalidOrderTransition;
use App\Exceptions\StaleOrderException;
use App\Http\Controllers\Controller;
use App\Models\DiscountType;
use App\Models\Order;
use App\Models\Product;
use App\Services\OrderService;
use App\Services\Pedidos\AgrupadorItemsPedido;
use App\Services\Pedidos\CambioEstadoPedidoService;
use App\Services\Pedidos\DescuentoPedidoService;
use App\Services\Pedidos\EliminacionPedidoService;
use App\Services\Pedidos\ListadoPedidosService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

class OrderController extends Controller
{
    public function __construct(
        private OrderService $orderService,
        private AgrupadorItemsPedido $agrupador,
        private DescuentoPedidoService $descuentos,
        private CambioEstadoPedidoService $cambioEstado,
        private EliminacionPedidoService $eliminacion,
        private ListadoPedidosService $listado
    ) {}

    /**
     * Mostrar lista de pedidos
     */
    public function index(Request $request)
    {
        $orders = $this->listado->filtrar(auth()->user()->restaurant_id, $request);

        return view('orders.index', compact('orders'));
    }

    /**
     * Mostrar pedido
     */
    public function show(Order $order)
    {
        Gate::authorize('view', $order);

        $order->load(['table', 'user', 'items.product.category', 'items.modifiers', 'payments']);

        // Agrupar items por producto
        $groupedItems = $this->agrupador->agrupar($order->items);

        $products = Product::where('restaurant_id', $order->restaurant_id)
            ->where('is_active', true)
            ->with('category')
            ->get()
            ->sortBy(function ($p) {
                $c = $p->category->name ?? '';

                return $c.'|'.$p->name;
            })
            ->values();

        $discountTypes = DiscountType::where('restaurant_id', $order->restaurant_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('orders.show', compact('order', 'groupedItems', 'products', 'discountTypes'));
    }

    /**
     * Enviar pedido a cocina
     */
    public function sendToKitchen(Order $order)
    {
        Gate::authorize('update', $order);

        $this->orderService->sendToKitchen($order);

        return back()->with('success', 'Pedido enviado a cocina');
    }

    /**
     * Cerrar pedido y mostrar resumen
     */
    public function close(Order $order)
    {
        Gate::authorize('update', $order);

        // Cerrar el pedido
        $this->orderService->closeOrder($order);

        // Redirigir al resumen
        return redirect()->route('orders.summary', $order)
            ->with('success', 'Pedido cerrado exitosamente. Aquí está el resumen para el cliente.');
    }

    /**
     * Mostrar resumen del pedido para el cliente
     */
    public function summary(Order $order)
    {
        Gate::authorize('view', $order);

        $order->load([
            'restaurant',
            'table',
            'user',
            'items.product.category',
            'items.modifiers',
            'payments',
        ]);

        // Agrupar items por producto
        $groupedItems = $this->agrupador->agrupar($order->items);

        return view('orders.summary', compact('order', 'groupedItems'));
    }

    /**
     * Cambiar estado del pedido (mozo: → ENTREGADO) con lock optimista.
     */
    public function updateStatus(Request $request, Order $order)
    {
        Gate::authorize('update', $order);

        $validated = $request->validate([
            'status' => 'required|in:ENTREGADO,LISTO,ENVIADO,EN_PREPARACION,CANCELADO',
            'lock_version' => 'nullable|integer|min:0',
        ]);

        $target = OrderStatus::from($validated['status']);

        try {
            $this->cambioEstado->cambiar(
                $order,
                $target,
                isset($validated['lock_version']) ? (int) $validated['lock_version'] : null,
                auth()->user(),
            );
        } catch (StaleOrderException $e) {
            return back()->with('error', $e->getMessage());
        } catch (InvalidOrderTransition $e) {
            return back()->with('error', $e->getMessage());
        }

        $order->load(['table']);

        if ($target === OrderStatus::ENTREGADO || $target === OrderStatus::LISTO) {
            if ($order->table) {
                return back()->with('success', "✅ Pedido #{$order->number} listo/entregado en Mesa {$order->table->number}")
                    ->with('order_delivered', [
                        'order_number' => $order->number,
                        'table_number' => $order->table->number,
                    ]);
            }

            return back()->with('success', "✅ Pedido #{$order->number} listo/entregado")
                ->with('order_delivered', [
                    'order_number' => $order->number,
                    'customer_name' => $order->customer_name ?? 'Cliente',
                ]);
        }

        return back()->with('success', "Estado del pedido actualizado a {$target->value}");
    }

    /**
     * Aplicar/quitar descuento sobre pedido abierto (ADMIN/GERENTE/ENCARGADO).
     */
    public function applyDiscount(Request $request, Order $order)
    {
        Gate::authorize('update', $order);

        if (! auth()->user()->canManageOrdersLikeAdmin()
            && ! in_array(auth()->user()->role ?? '', ['GERENTE', 'ENCARGADO'], true)) {
            abort(403, 'No tenés permiso para aplicar descuentos');
        }

        if (in_array($order->status, [Order::STATUS_CERRADO, Order::STATUS_CANCELADO], true)) {
            return back()->with('error', 'No se puede descontar un pedido cerrado o anulado.');
        }

        $validated = $request->validate([
            'discount_type_id' => 'nullable|exists:discount_types,id',
            'reason' => 'nullable|string|max:255',
            'lock_version' => 'nullable|integer|min:0',
        ]);

        $resultado = $this->descuentos->aplicar($order, $validated);

        if ($resultado['error'] !== null) {
            return back()->with('error', $resultado['error']);
        }

        return back()->with('success', $resultado['success']);
    }

    /**
     * Eliminar pedido.
     * ADMIN puede eliminar cualquier pedido en cualquier estado (con o sin pagos; los pagos se eliminan en cascada).
     * MOZO y CAJERO solo pueden eliminar en ABIERTO, EN_PREPARACION o CANCELADO y sin pagos.
     */
    public function destroy(Order $order)
    {
        Gate::authorize('delete', $order);

        $motivo = $this->eliminacion->motivoNoEliminable($order, auth()->user()->canManageOrdersLikeAdmin());

        if ($motivo !== null) {
            return back()->with('error', $motivo);
        }

        try {
            $wasQuickOrder = ! $order->table_id;
            $this->orderService->deleteOrder($order, 'Eliminado desde panel');

            if ($wasQuickOrder && Route::has('orders.quick.index')) {
                return redirect()->route('orders.quick.index')
                    ->with('success', 'Pedido eliminado exitosamente');
            }

            return redirect()->route('orders.index')
                ->with('success', 'Pedido eliminado exitosamente');
        } catch (\Exception $e) {
            return back()->with('error', 'No pudimos eliminar el pedido. Reintentá o avisá al encargado.');
        }
    }
}
