<?php

namespace App\Services\Pedidos;

use App\Models\Order;
use App\Services\OrderService;
use App\Services\PrintService;
use Illuminate\Support\Facades\Log;

/**
 * Alta de pedidos tomados en mesa, con impresión automática del ticket de cocina.
 */
class CreacionPedidoService
{
    public function __construct(
        private OrderService $orderService,
        private PrintService $printService
    ) {}

    /**
     * Crea el pedido y lo deja listo para responder. La impresión es automática y
     * su falla no impide crear el pedido.
     */
    public function crearEnMesa(array $validated): Order
    {
        $order = $this->orderService->createOrder($validated);

        $order->load(['table', 'items.product', 'items.modifiers']);

        // Impresión automática sin pedir permiso: enviar a la impresora configurada
        try {
            $printer = $this->printService->getPrinterForKitchenTicket($order->restaurant_id);
            if ($printer) {
                $this->printService->printKitchenTicket($order, $printer);
            }
        } catch (\Exception $e) {
            Log::warning('Error al imprimir ticket: '.$e->getMessage(), ['order_id' => $order->id]);
        }

        return $order;
    }
}
