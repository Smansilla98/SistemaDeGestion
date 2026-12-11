<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\ApiResponse;
use App\Exceptions\StockInsuficienteException;
use App\Models\CashRegisterSession;
use App\Models\Order;
use App\Models\PaymentMethodConfiguration;
use App\Services\QuickSaleService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Ventas rápidas (sin mesa, cobradas y cerradas en el acto) para la app.
 * Mismas reglas que la web: caja abierta, stock suficiente, pago que cubra el total.
 */
final class QuickSaleOpsController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $rid = $this->rid($request);
        if ($rid instanceof JsonResponse) {
            return $rid;
        }

        $orders = Order::query()
            ->where('restaurant_id', $rid)
            ->whereNull('table_id')
            ->whereNull('subsector_item_id')
            ->whereNotIn('status', [Order::STATUS_CERRADO, Order::STATUS_CANCELADO])
            ->with(['user', 'items'])
            ->latest('created_at')
            ->get();

        $sesion = CashRegisterSession::query()
            ->where('restaurant_id', $rid)
            ->where('status', 'ABIERTA')
            ->latest('id')
            ->first();

        return ApiResponse::success([
            'caja_abierta' => $sesion ? ['id' => $sesion->id] : null,
            'pedidos' => $orders->map(fn (Order $o) => [
                'id' => $o->id,
                'number' => $o->number,
                'customer_name' => $o->customer_name,
                'status' => $o->status,
                'total' => (float) $o->total,
                'items_count' => $o->items->count(),
                'created_at' => $o->created_at?->toIso8601String(),
            ])->values()->all(),
        ]);
    }

    public function store(Request $request, QuickSaleService $sales): JsonResponse
    {
        $rid = $this->rid($request);
        if ($rid instanceof JsonResponse) {
            return $rid;
        }

        $data = $request->validate([
            'cash_register_session_id' => ['nullable', 'integer'],
            'customer_name' => ['required', 'string', 'min:2', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.variant_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.observations' => ['nullable', 'string', 'max:500'],
            'payments' => ['required', 'array', 'min:1'],
            // Mismos medios que se configuran en la web (Patuka no tiene Mercado Pago).
            'payments.*.payment_method' => ['required', Rule::in(PaymentMethodConfiguration::types())],
            'payments.*.amount' => ['required', 'numeric', 'min:0.01'],
            'payments.*.operation_number' => ['nullable', 'string', 'max:255'],
            'payments.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        // Sin sesión explícita, la venta va a la caja abierta del restaurante.
        $sesion = CashRegisterSession::query()
            ->where('restaurant_id', $rid)
            ->when(
                isset($data['cash_register_session_id']),
                fn ($q) => $q->whereKey($data['cash_register_session_id']),
                fn ($q) => $q->where('status', 'ABIERTA')->latest('id'),
            )
            ->first();
        if ($sesion === null) {
            return ApiResponse::error('No hay caja abierta para registrar la venta.', 422, 'NO_OPEN_CASH');
        }

        try {
            $r = $sales->process($sesion, (int) $request->user()->id, $data);
        } catch (DomainException $e) {
            return ApiResponse::error($e->getMessage(), 422, 'QUICK_SALE_ERROR');
        } catch (StockInsuficienteException $e) {
            return ApiResponse::error($e->getMessage(), 422, 'STOCK_INSUFICIENTE');
        }

        return ApiResponse::success([
            'order_id' => $r['order']->id,
            'number' => $r['order']->number,
            'total' => (float) $r['order']->total,
            'total_paid' => $r['total_paid'],
            'change' => $r['change'],
        ], 201, 'Venta rápida registrada.');
    }

    private function rid(Request $request): int|JsonResponse
    {
        $rid = $request->user()?->restaurant_id;
        if (! $rid) {
            return ApiResponse::error('Usuario sin restaurante asignado', 403, 'NO_RESTAURANT');
        }

        return (int) $rid;
    }
}
