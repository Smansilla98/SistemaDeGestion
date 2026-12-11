<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CashRegisterSession;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Services\Cash\PaymentChange;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Venta rápida (consumo inmediato): pedido sin mesa + pagos + cierre, en una sola transacción.
 * Lo usa la API; si algo falla, no queda pedido a medio cerrar (la transacción vuelve atrás).
 */
final class QuickSaleService
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly StockService $stock,
    ) {}

    /**
     * @param  array{customer_name: string, items: list<array<string, mixed>>, payments: list<array<string, mixed>>, idempotency_key?: ?string}  $data
     * @return array{order: Order, total_paid: float, change: float}
     *
     * @throws DomainException por reglas de negocio (caja cerrada, producto inválido, pago insuficiente, sin stock).
     */
    public function process(CashRegisterSession $session, int $userId, array $data): array
    {
        if ($session->status !== 'ABIERTA') {
            throw new DomainException('La sesión de caja no está abierta.');
        }

        $restaurantId = (int) $session->restaurant_id;

        return DB::transaction(function () use ($session, $userId, $data, $restaurantId) {
            foreach ($data['items'] as $itemData) {
                $product = Product::query()->where('restaurant_id', $restaurantId)->find($itemData['product_id']);
                if ($product === null) {
                    throw new DomainException('El producto seleccionado no pertenece a este restaurante.');
                }
                if (! $product->is_active) {
                    throw new DomainException("El producto '{$product->name}' no está activo.");
                }
                $this->stock->ensureStockForSale($restaurantId, $product->id, (int) $itemData['quantity']);
            }

            $order = $this->orders->createOrder([
                'restaurant_id' => $restaurantId,
                'user_id' => $userId,
                'table_id' => null,
                'subsector_item_id' => null,
                'table_session_id' => null,
                'customer_name' => $data['customer_name'],
                'observations' => 'Pedido rápido - Consumo inmediato',
                'items' => $data['items'],
                'idempotency_key' => $data['idempotency_key'] ?? null,
            ]);

            $order->refresh();
            $order->calculateTotal();
            $order->refresh();

            if ((float) $order->total <= 0) {
                throw new DomainException('El total del pedido debe ser mayor a 0.');
            }

            $totalPaid = round(collect($data['payments'])->sum(fn (array $p) => (float) $p['amount']), 2);
            $total = round((float) $order->total, 2);

            if ($totalPaid < $total - 0.01) {
                throw new DomainException(sprintf(
                    'El total pagado ($%s) es menor al total a pagar ($%s). Faltan $%s.',
                    number_format($totalPaid, 2),
                    number_format($total, 2),
                    number_format($total - $totalPaid, 2),
                ));
            }

            $pagosAplicados = PaymentChange::aplicar($data['payments'], $total)['payments'];

            foreach ($pagosAplicados as $p) {
                Payment::query()->create([
                    'restaurant_id' => $restaurantId,
                    'order_id' => $order->id,
                    'cash_register_session_id' => $session->id,
                    'user_id' => $userId,
                    'payment_method' => $p['payment_method'],
                    'amount' => $p['amount'],
                    'tendered_amount' => $p['tendered_amount'] ?? null,
                    'operation_number' => $p['operation_number'] ?? null,
                    'notes' => $p['notes'] ?? 'Pedido rápido - Consumo inmediato',
                ]);
            }

            $order->update([
                'status' => Order::STATUS_CERRADO,
                'closed_at' => now(),
            ]);

            return [
                'order' => $order->fresh(['items']),
                'total_paid' => $totalPaid,
                'change' => max(0.0, round($totalPaid - $total, 2)),
            ];
        });
    }
}
