<?php

namespace App\Http\Controllers\Order;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Services\Pedidos\AgrupadorItemsPedido;
use App\Services\Pedidos\PedidoRapidoConsultaService;
use App\Services\Pedidos\PedidoRapidoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Pedidos rápidos (consumo en barra, sin mesa): pantalla, APIs de consulta,
 * alta, cobro y consumo inmediato. La lógica vive en App\Services\Pedidos.
 */
class QuickOrderController extends Controller
{
    public function __construct(
        private PedidoRapidoConsultaService $consultaRapida,
        private AgrupadorItemsPedido $agrupador,
        private PedidoRapidoService $pedidosRapidos
    ) {}

    /**
     * Mostrar lista de pedidos rápidos
     */
    public function quickOrder()
    {
        Gate::authorize('create', Order::class);

        $restaurantId = auth()->user()->restaurant_id;

        return view('orders.quick-order', [
            'activeSession' => $this->consultaRapida->sesionCajaAbierta($restaurantId),
            'activeQuickOrders' => $this->consultaRapida->pedidosActivos($restaurantId),
            'products' => $this->consultaRapida->productosAgrupadosPorCategoria($restaurantId),
        ]);
    }

    /**
     * API: Obtener pedidos rápidos activos (JSON)
     */
    public function quickOrdersApi()
    {
        Gate::authorize('create', Order::class);

        return response()->json([
            'success' => true,
            'orders' => $this->consultaRapida->listadoApi(auth()->user()->restaurant_id),
        ]);
    }

    /**
     * API: Obtener lista de nombres de clientes de pedidos rápidos abiertos
     */
    public function quickOrdersCustomersApi()
    {
        Gate::authorize('create', Order::class);

        return response()->json([
            'success' => true,
            'customers' => $this->consultaRapida->clientesApi(auth()->user()->restaurant_id),
        ]);
    }

    /**
     * API: Obtener un pedido rápido por ID con sus items
     */
    public function quickOrderDetailsApi(Order $order)
    {
        Gate::authorize('view', $order);

        // Verificar que sea un pedido rápido
        if ($order->table_id !== null || $order->subsector_item_id !== null) {
            return response()->json([
                'success' => false,
                'message' => 'Este no es un pedido rápido',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'order' => $this->consultaRapida->detalleApi($order),
        ]);
    }

    /**
     * Crear nuevo pedido rápido
     */
    public function storeQuickOrder(Request $request)
    {
        Gate::authorize('create', Order::class);

        $restaurantId = auth()->user()->restaurant_id;

        if (! $this->consultaRapida->sesionCajaAbierta($restaurantId)) {
            return response()->json([
                'success' => false,
                'message' => 'Debes tener una sesión de caja abierta para realizar pedidos rápidos',
            ], 422);
        }

        $validated = $request->validate([
            'customer_name' => 'nullable|string|max:255',
            'observations' => 'nullable|string|max:500',
            'send_to_kitchen' => 'nullable|boolean',
            'idempotency_key' => 'nullable|string|max:26',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.variant_id' => 'nullable|integer',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.observations' => 'nullable|string|max:500',
        ]);

        try {
            $resultado = $this->pedidosRapidos->crearDesdeBarra(
                $restaurantId,
                auth()->id(),
                $validated,
                $request->boolean('send_to_kitchen'),
            );
            $order = $resultado['order'];

            // Para órdenes rápidas: imprimir automáticamente desde /orders/{id}/print/item/{itemId}/ticket/auto
            $itemTicketUrls = $order->items->map(fn ($item) => route('orders.print.item-ticket.auto', [$order, $item]))->values()->all();

            return response()->json([
                'success' => true,
                'message' => 'Pedido rápido creado exitosamente.'.$resultado['printMessage'],
                'order_id' => $order->id,
                'order_number' => $order->number,
                'print_ok' => $resultado['printOk'],
                'kitchen_ticket_url' => $itemTicketUrls ? $itemTicketUrls[0] : route('orders.print.kitchen.auto', $order),
                'item_ticket_urls' => $itemTicketUrls,
            ]);
        } catch (\Exception $e) {
            Log::error('Error al crear pedido rápido: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => $e instanceof \RuntimeException
                    ? $e->getMessage()
                    : 'No pudimos abrir el pedido. Reintentá en unos segundos.',
            ], 422);
        }
    }

    /**
     * Mostrar pedido rápido
     */
    public function showQuickOrder(Order $order)
    {
        Gate::authorize('view', $order);

        // Verificar que sea un pedido rápido (sin mesa)
        if ($order->table_id !== null || $order->subsector_item_id !== null) {
            abort(404, 'Este no es un pedido rápido');
        }

        $order->load(['user', 'items.product.category', 'items.modifiers', 'payments']);

        // Agrupar items por producto para mostrar en tabla
        $groupedItems = $this->agrupador->agrupar($order->items);

        // Items individuales para gestión de estados (sin agrupar)
        $individualItems = $order->items;

        // Obtener productos para el modal de agregar items
        $products = $this->consultaRapida->productosAgrupadosPorCategoria(auth()->user()->restaurant_id);

        return view('orders.quick-show', compact('order', 'products', 'groupedItems', 'individualItems'));
    }

    /**
     * Mostrar formulario para cerrar cuenta de pedido rápido
     */
    public function closeQuickOrder(Order $order)
    {
        Gate::authorize('update', $order);

        // Verificar que sea un pedido rápido
        if ($order->table_id !== null || $order->subsector_item_id !== null) {
            abort(404, 'Este no es un pedido rápido');
        }

        if ($order->status === Order::STATUS_CERRADO) {
            return redirect()->route('orders.quick.show', $order)
                ->with('error', 'Este pedido ya está cerrado');
        }

        // Verificar sesión de caja activa
        $restaurantId = auth()->user()->restaurant_id;
        $activeSession = $this->consultaRapida->sesionCajaAbierta($restaurantId);

        if (! $activeSession) {
            return redirect()->route('orders.quick')
                ->with('error', 'Debes tener una sesión de caja abierta para cerrar pedidos');
        }

        $order->load(['items.product.category', 'items.modifiers', 'user']);

        // Agrupar items por producto
        $groupedItems = $this->agrupador->agrupar($order->items);

        $discountTypes = $this->consultaRapida->tiposDescuentoActivos($restaurantId);

        return view('orders.quick-close', compact('order', 'activeSession', 'groupedItems', 'discountTypes'));
    }

    /**
     * Procesar pago y cerrar pedido rápido
     */
    public function processQuickPayment(Request $request, Order $order)
    {
        Gate::authorize('update', $order);

        // Verificar que sea un pedido rápido
        if ($order->table_id !== null || $order->subsector_item_id !== null) {
            abort(404, 'Este no es un pedido rápido');
        }

        if ($order->status === Order::STATUS_CERRADO) {
            return response()->json([
                'success' => false,
                'message' => 'Este pedido ya está cerrado',
            ], 422);
        }

        // Verificar sesión de caja activa
        $restaurantId = auth()->user()->restaurant_id;
        $activeSession = $this->consultaRapida->sesionCajaAbierta($restaurantId);

        if (! $activeSession) {
            return response()->json([
                'success' => false,
                'message' => 'Debes tener una sesión de caja abierta para procesar pagos',
            ], 422);
        }

        try {
            $validated = $request->validate([
                'payments' => 'required|array|min:1',
                'payments.*.payment_method' => 'required|in:EFECTIVO,DEBITO,CREDITO,TRANSFERENCIA,QR,MIXTO',
                'payments.*.amount' => 'required|numeric|min:0.01',
                'payments.*.operation_number' => 'nullable|string|max:255',
                'payments.*.notes' => 'nullable|string|max:500',
                'discount_type_id' => 'nullable|exists:discount_types,id',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error de validación',
                'errors' => $e->errors(),
            ], 422);
        }

        try {
            $resultado = $this->pedidosRapidos->cobrar($order, $validated, $activeSession, $restaurantId, auth()->id());

            if (! $resultado['ok']) {
                return response()->json(['success' => false, 'message' => $resultado['message']], 422);
            }

            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $resultado['successMessage'],
                    'order_id' => $order->id,
                    'order_number' => $order->number,
                    'total' => $resultado['total'],
                    'total_paid' => $resultado['totalPaid'],
                    'change' => $resultado['change'] > 0.01 ? $resultado['change'] : 0,
                    'print_url' => $resultado['printUrl'],
                ]);
            }

            return redirect()->route('orders.quick.show', $order)
                ->with('success', $resultado['successMessage']);
        } catch (\Exception $e) {
            Log::error('Error al procesar pago de pedido rápido: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error al procesar el pago: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Crear y procesar pedido rápido (consumo inmediato)
     */
    public function processQuickOrder(Request $request)
    {
        Gate::authorize('create', Order::class);

        $restaurantId = auth()->user()->restaurant_id;

        $validated = $request->validate([
            'cash_register_session_id' => 'required|exists:cash_register_sessions,id',
            'customer_name' => 'required|string|min:2|max:255',
            'items' => 'required|array|min:1',
            'items.*.product_id' => [
                'required',
                'exists:products,id',
                function ($attribute, $value, $fail) use ($restaurantId) {
                    $product = Product::find($value);
                    if ($product && $product->restaurant_id !== $restaurantId) {
                        $fail('El producto seleccionado no pertenece a este restaurante.');
                    }
                    if ($product && ! $product->is_active) {
                        $fail('El producto seleccionado no está activo.');
                    }
                },
            ],
            'items.*.variant_id' => 'nullable|integer',
            'items.*.quantity' => 'required|integer|min:1|max:999',
            'items.*.observations' => 'nullable|string|max:500',
            'payments' => 'required|array|min:1',
            'payments.*.payment_method' => 'required|in:EFECTIVO,DEBITO,CREDITO,TRANSFERENCIA,QR,MIXTO',
            'payments.*.amount' => 'required|numeric|min:0.01',
            'payments.*.operation_number' => 'nullable|string|max:255',
            'payments.*.notes' => 'nullable|string|max:500',
            'print_ticket' => 'nullable|boolean',
        ]);

        try {
            Log::info('Iniciando procesamiento de pedido rápido', [
                'user_id' => auth()->id(),
                'restaurant_id' => auth()->user()->restaurant_id,
                'items_count' => count($validated['items']),
                'payments_count' => count($validated['payments']),
            ]);

            $resultado = $this->pedidosRapidos->procesarConsumoInmediato($restaurantId, auth()->id(), $validated);

            if (! $resultado['ok']) {
                return response()->json(['success' => false, 'message' => $resultado['message']], 422);
            }

            $order = $resultado['order'];

            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $resultado['successMessage'],
                    'order_id' => $order->id,
                    'order_number' => $order->number,
                    'total' => $order->total,
                    'total_paid' => $resultado['totalPaid'],
                    'change' => $resultado['change'] > 0.01 ? $resultado['change'] : 0,
                    'kitchen_ticket_url' => route('orders.print.kitchen.auto', $order),
                    'print_url' => route('orders.print.kitchen.auto', $order),
                ]);
            }

            return redirect()->route('cash-register.session', $resultado['sesion'])
                ->with('success', $resultado['successMessage']);
        } catch (\Exception $e) {
            Log::error('Error al procesar pedido rápido', [
                'user_id' => auth()->id(),
                'restaurant_id' => auth()->user()->restaurant_id ?? null,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e instanceof \RuntimeException
                        ? $e->getMessage()
                        : 'No pudimos procesar el pedido. Reintentá en unos segundos.',
                ], 500);
            }

            return back()->with(
                'error',
                $e instanceof \RuntimeException
                    ? $e->getMessage()
                    : 'No pudimos procesar el pedido. Reintentá en unos segundos.'
            )->withInput();
        }
    }
}
