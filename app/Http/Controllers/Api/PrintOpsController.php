<?php

namespace App\Http\Controllers\Api;

use App\Core\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Table;
use App\Services\PrintBridge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * La app pide una impresión; la web abierta en el equipo de la impresora la ejecuta.
 */
class PrintOpsController extends Controller
{
    public function __construct(private PrintBridge $bridge) {}

    public function kitchen(Request $request, int $id): JsonResponse
    {
        $rid = (int) $request->user()->restaurant_id;
        $order = Order::query()->where('restaurant_id', $rid)->find($id);
        if ($order === null) {
            return ApiResponse::error('Pedido no encontrado', 404, 'NOT_FOUND');
        }

        $jobId = $this->bridge->solicitar($rid, PrintBridge::COCINA, $order->id, null, null, (int) $request->user()->id);

        return ApiResponse::success(['job_id' => $jobId], 202, 'Comanda enviada a imprimir');
    }

    public function ticketItem(Request $request, int $orderId, int $itemId): JsonResponse
    {
        $rid = (int) $request->user()->restaurant_id;
        $item = OrderItem::query()
            ->where('id', $itemId)
            ->where('order_id', $orderId)
            ->whereHas('order', fn ($q) => $q->where('restaurant_id', $rid))
            ->first();
        if ($item === null) {
            return ApiResponse::error('Ítem no encontrado', 404, 'NOT_FOUND');
        }

        $jobId = $this->bridge->solicitar($rid, PrintBridge::TICKET_ITEM, $orderId, $itemId, null, (int) $request->user()->id);

        return ApiResponse::success(['job_id' => $jobId], 202, 'Ticket enviado a imprimir');
    }

    public function cuenta(Request $request, int $id): JsonResponse
    {
        $rid = (int) $request->user()->restaurant_id;
        $table = Table::query()->where('restaurant_id', $rid)->find($id);
        if ($table === null) {
            return ApiResponse::error('Mesa no encontrada', 404, 'NOT_FOUND');
        }

        $jobId = $this->bridge->solicitar($rid, PrintBridge::CUENTA, null, null, $table->id, (int) $request->user()->id);

        return ApiResponse::success(['job_id' => $jobId], 202, 'Cuenta enviada a imprimir');
    }
}
