<?php

namespace App\Services\Pedidos;

use App\Jobs\PrintKitchenTicket;
use App\Models\CashRegisterSession;
use App\Models\DiscountType;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Printer;
use App\Models\Product;
use App\Services\OrderService;
use App\Services\PrintService;
use App\Services\StockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Casos de uso de pedidos rápidos (consumo en barra, sin mesa): alta desde la
 * barra, cobro de una cuenta abierta y consumo inmediato.
 *
 * Los rechazos de negocio se devuelven como ['ok' => false, 'message' => ...]
 * dentro de la transacción (se hace commit de lo ya persistido, como antes);
 * el controlador decide la respuesta HTTP.
 */
class PedidoRapidoService
{
    public function __construct(
        private OrderService $orderService,
        private PrintService $printService,
        private StockService $stockService
    ) {}

    /**
     * Alta de pedido rápido. Opcionalmente lo envía a cocina e imprime el ticket
     * en la impresora configurada sin pedir permiso.
     *
     * @return array{order: Order, printMessage: string, printOk: bool}
     */
    public function crearDesdeBarra(int $restaurantId, int $userId, array $datos, bool $enviarACocina): array
    {
        $customerName = ! empty(trim((string) ($datos['customer_name'] ?? '')))
            ? trim($datos['customer_name'])
            : 'Pedido en la barra';

        $order = $this->orderService->createOrder([
            'restaurant_id' => $restaurantId,
            'user_id' => $userId,
            'table_id' => null,
            'subsector_item_id' => null,
            'table_session_id' => null,
            'customer_name' => $customerName,
            'observations' => $datos['observations'] ?? null,
            'items' => $datos['items'],
            'idempotency_key' => $datos['idempotency_key'] ?? null,
        ]);

        // Recargar el pedido con sus relaciones
        $order->load(['items.product', 'items.modifiers']);

        $printMessage = '';
        $printOk = true;
        if ($enviarACocina) {
            try {
                $this->orderService->sendToKitchen($order);
                $printMessage = ' Pedido enviado a cocina.';
            } catch (\Exception $e) {
                Log::warning('Error al enviar pedido rápido a cocina: '.$e->getMessage());
                $printMessage = ' Pedido creado. Error al enviar a cocina.';
            }
        }

        // Impresión automática sin pedir permiso: enviar a la impresora configurada
        try {
            $printer = $this->printService->getPrinterForKitchenTicket($restaurantId);
            if ($printer) {
                $this->printService->printKitchenTicket($order, $printer);
                $order->forceFill(['kitchen_printed_at' => now()])->saveQuietly();
                $printMessage .= ' Ticket enviado a la impresora.';
            }
        } catch (\Exception $e) {
            $printOk = false;
            Log::warning('Error al imprimir ticket: '.$e->getMessage(), ['order_id' => $order->id]);
            $printMessage .= ' Impresora falló: reintentá desde el ticket.';
            DB::afterCommit(
                fn () => PrintKitchenTicket::dispatch($order->id)->onQueue('printing')
            );
        }

        return ['order' => $order, 'printMessage' => $printMessage, 'printOk' => $printOk];
    }

    /**
     * Cobra un pedido rápido abierto: aplica el descuento elegido, registra los
     * pagos, cierra el pedido e imprime el ticket si hay impresora.
     *
     * Un pago insuficiente devuelve rechazo sin revertir el descuento ya guardado
     * (comportamiento histórico que se conserva).
     *
     * @return array{ok: bool, message?: string, successMessage?: string, total?: float, totalPaid?: float, change?: float, printUrl?: ?string}
     */
    public function cobrar(Order $order, array $validated, CashRegisterSession $sesion, int $restaurantId, int $userId): array
    {
        return DB::transaction(function () use ($order, $validated, $sesion, $restaurantId, $userId) {
            // Aplicar descuento si se seleccionó un tipo
            if (! empty($validated['discount_type_id'])) {
                $discountType = DiscountType::find($validated['discount_type_id']);
                if ($discountType && $discountType->restaurant_id === $restaurantId) {
                    $order->discount = $discountType->calculateDiscount($order->subtotal);
                    $order->total = $order->subtotal - $order->discount;
                    $order->save();
                }
            }

            $totalAmount = (float) $order->total;
            $totalPaid = (float) collect($validated['payments'])->sum('amount');

            // Validar que el total pagado sea mayor o igual al total
            if ($totalPaid < $totalAmount - 0.01) {
                return [
                    'ok' => false,
                    'message' => 'El total pagado ($'.number_format($totalPaid, 2).') es menor al total a pagar ($'.number_format($totalAmount, 2).'). Faltan $'.number_format($totalAmount - $totalPaid, 2),
                ];
            }

            $change = $totalPaid - $totalAmount;

            foreach ($validated['payments'] as $paymentData) {
                Payment::create([
                    'restaurant_id' => $restaurantId,
                    'order_id' => $order->id,
                    'cash_register_session_id' => $sesion->id,
                    'user_id' => $userId,
                    'payment_method' => $paymentData['payment_method'],
                    'amount' => $paymentData['amount'],
                    'operation_number' => $paymentData['operation_number'] ?? null,
                    'notes' => $paymentData['notes'] ?? 'Pedido rápido - '.$order->customer_name,
                ]);
            }

            $this->orderService->closeOrder($order, false);

            $successMessage = 'Pago procesado exitosamente. Pedido cerrado.';
            if ($change > 0.01) {
                $successMessage .= ' Cambio: $'.number_format($change, 2).'.';
            }

            // Imprimir ticket si hay impresora
            $printUrl = null;
            try {
                $printer = $this->printService->getPrinterByType($restaurantId, 'bar');
                if (! $printer) {
                    $printer = Printer::where('restaurant_id', $restaurantId)
                        ->where('is_active', true)
                        ->first();
                }
                if ($printer) {
                    $this->printService->printTicket($order, $printer);
                    $printUrl = route('orders.print.ticket', $order);
                }
            } catch (\Exception $printError) {
                Log::warning('Error al imprimir ticket de pedido rápido: '.$printError->getMessage());
            }

            return [
                'ok' => true,
                'successMessage' => $successMessage,
                'total' => $totalAmount,
                'totalPaid' => $totalPaid,
                'change' => $change,
                'printUrl' => $printUrl,
            ];
        });
    }

    /**
     * Crea y cobra un pedido rápido en un solo paso (consumo inmediato) dentro de
     * una transacción: valida productos y stock, registra pagos y deja el pedido CERRADO.
     *
     * @return array{ok: bool, message?: string, order?: Order, sesion?: CashRegisterSession, successMessage?: string, totalPaid?: float, change?: float}
     */
    public function procesarConsumoInmediato(int $restaurantId, int $userId, array $validated): array
    {
        return DB::transaction(function () use ($restaurantId, $userId, $validated) {
            $cashRegisterSession = CashRegisterSession::findOrFail($validated['cash_register_session_id']);

            // Verificar que la sesión esté abierta
            if ($cashRegisterSession->status !== 'ABIERTA') {
                return ['ok' => false, 'message' => 'La sesión de caja no está abierta'];
            }

            // Verificar que pertenezca al restaurante
            if ($cashRegisterSession->restaurant_id !== $restaurantId) {
                abort(403, 'No tienes acceso a esta sesión de caja');
            }

            // Validar productos antes de crear el pedido
            foreach ($validated['items'] as $itemData) {
                // find (no findOrFail): el scope del restaurante oculta los productos ajenos; eso es un error de negocio, no un 500.
                $product = Product::find($itemData['product_id']);
                if ($product === null) {
                    throw new \RuntimeException('Un producto del pedido no existe o no pertenece a este restaurante.');
                }
                if ($product->restaurant_id !== $restaurantId) {
                    throw new \RuntimeException("El producto '{$product->name}' no pertenece a este restaurante");
                }
                if (! $product->is_active) {
                    throw new \Exception("El producto '{$product->name}' no está activo");
                }
                // Validar stock (producto con has_stock o receta con insumos)
                $this->stockService->ensureStockForSale($restaurantId, $product->id, (int) $itemData['quantity']);
            }

            // Crear pedido rápido atómico (sin mesa)
            $order = $this->orderService->createOrder([
                'restaurant_id' => $restaurantId,
                'user_id' => $userId,
                'table_id' => null,
                'subsector_item_id' => null,
                'table_session_id' => null,
                'customer_name' => $validated['customer_name'],
                'observations' => 'Pedido rápido - Consumo inmediato',
                'items' => $validated['items'],
                'idempotency_key' => $validated['idempotency_key'] ?? null,
            ]);
            Log::info('Pedido creado', ['order_id' => $order->id, 'order_number' => $order->number]);

            $order->refresh();
            $order->calculateTotal();
            $order->refresh();

            // Validar que el pedido tenga items
            $itemsCount = $order->items()->count();
            if ($itemsCount === 0) {
                Log::error('Pedido sin items', ['order_id' => $order->id]);
                $order->update(['status' => Order::STATUS_CANCELADO]);
                throw new \Exception('El pedido no tiene items. No se puede procesar.');
            }

            // Validar que el total del pedido sea mayor a 0
            if ($order->total <= 0) {
                Log::error('Pedido con total inválido', [
                    'order_id' => $order->id,
                    'total' => $order->total,
                    'items_count' => $itemsCount,
                ]);
                $order->update(['status' => Order::STATUS_CANCELADO]);
                throw new \Exception('El total del pedido debe ser mayor a 0.');
            }

            Log::info('Pedido validado correctamente', [
                'order_id' => $order->id,
                'items_count' => $itemsCount,
                'total' => $order->total,
            ]);

            // Calcular total pagado
            $totalPaid = collect($validated['payments'])->sum(function ($payment) {
                return (float) $payment['amount'];
            });

            // Validar que el total pagado sea válido
            if ($totalPaid <= 0) {
                $order->update(['status' => Order::STATUS_CANCELADO]);

                return ['ok' => false, 'message' => 'El total pagado debe ser mayor a 0.'];
            }

            $change = $totalPaid - $order->total;

            // Validar que el pago sea suficiente (revierte el pedido si no lo es)
            if ($totalPaid < $order->total - 0.01) {
                $order->update(['status' => Order::STATUS_CANCELADO]);

                return [
                    'ok' => false,
                    'message' => 'El total pagado ($'.number_format($totalPaid, 2).') es menor al total a pagar ($'.number_format((float) $order->total, 2).'). Faltan $'.number_format((float) $order->total - $totalPaid, 2),
                ];
            }

            // Registrar pagos
            foreach ($validated['payments'] as $index => $paymentData) {
                try {
                    Payment::create([
                        'restaurant_id' => $restaurantId,
                        'order_id' => $order->id,
                        'cash_register_session_id' => $cashRegisterSession->id,
                        'user_id' => $userId,
                        'payment_method' => $paymentData['payment_method'],
                        'amount' => $paymentData['amount'],
                        'operation_number' => $paymentData['operation_number'] ?? null,
                        'notes' => $paymentData['notes'] ?? 'Pedido rápido - Consumo inmediato',
                    ]);
                    Log::debug('Pago registrado', [
                        'order_id' => $order->id,
                        'payment_index' => $index,
                        'method' => $paymentData['payment_method'],
                        'amount' => $paymentData['amount'],
                    ]);
                } catch (\Exception $e) {
                    Log::error('Error al registrar pago', [
                        'order_id' => $order->id,
                        'payment_index' => $index,
                        'error' => $e->getMessage(),
                    ]);
                    throw new \Exception('Error al registrar pago: '.$e->getMessage());
                }
            }

            // Cerrar el pedido inmediatamente
            $order->update([
                'status' => Order::STATUS_CERRADO,
                'closed_at' => now(),
            ]);

            // Impresión automática sin pedir permiso: enviar a la impresora configurada
            $printMessage = '';
            try {
                $printer = $this->printService->getPrinterForKitchenTicket($restaurantId);
                if ($printer) {
                    $this->printService->printKitchenTicket($order, $printer);
                    $printMessage = ' Ticket enviado a la impresora.';
                }
            } catch (\Exception $e) {
                Log::warning('Error al imprimir ticket: '.$e->getMessage(), ['order_id' => $order->id]);
            }

            $successMessage = 'Pedido rápido procesado exitosamente.';
            if ($change > 0.01) {
                $successMessage .= ' Cambio: $'.number_format($change, 2).'.';
            }
            $successMessage .= $printMessage;

            return [
                'ok' => true,
                'order' => $order,
                'sesion' => $cashRegisterSession,
                'successMessage' => $successMessage,
                'totalPaid' => $totalPaid,
                'change' => $change,
            ];
        });
    }
}
