<?php

namespace App\Http\Controllers\Order;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Services\Pedidos\PedidoRapidoConsultaService;
use App\Services\Pedidos\PedidoRapidoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Cobro de pedidos rápidos: pago de una cuenta abierta y consumo inmediato
 * (alta + cobro en un paso). La lógica vive en App\Services\Pedidos.
 */
class QuickOrderPaymentController extends Controller
{
    public function __construct(
        private PedidoRapidoConsultaService $consultaRapida,
        private PedidoRapidoService $pedidosRapidos
    ) {}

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
                    // Sin el scope del restaurante: si no, el producto ajeno "no existe" y se cuela hasta el servicio.
                    $product = Product::withoutGlobalScope('restaurant')->find($value);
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
                ], $e instanceof \RuntimeException ? 422 : 500);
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
