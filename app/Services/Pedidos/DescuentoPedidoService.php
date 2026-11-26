<?php

namespace App\Services\Pedidos;

use App\Domain\Money\Money;
use App\Exceptions\StaleOrderException;
use App\Models\AuditLog;
use App\Models\DiscountType;
use App\Models\Order;
use Illuminate\Support\Facades\Schema;

/**
 * Aplica o quita un descuento sobre un pedido abierto y lo deja auditado.
 */
class DescuentoPedidoService
{
    /**
     * @param  array{discount_type_id?: mixed, reason?: mixed, lock_version?: mixed}  $datos
     * @return array{error: ?string, success: ?string}
     */
    public function aplicar(Order $order, array $datos): array
    {
        $oldDiscount = (float) $order->discount;
        $newDiscount = 0.0;

        if (! empty($datos['discount_type_id'])) {
            $discountType = DiscountType::find($datos['discount_type_id']);
            if (! $discountType || $discountType->restaurant_id !== $order->restaurant_id) {
                return ['error' => 'Tipo de descuento inválido.', 'success' => null];
            }
            $newDiscount = (float) $discountType->calculateDiscount($order->subtotal);
        }

        try {
            $payload = [
                'discount' => $newDiscount,
                'total' => (float) $order->subtotal - $newDiscount,
            ];
            if (Schema::hasColumn('orders', 'discount_cents')) {
                $payload['discount_cents'] = Money::fromDecimal($newDiscount)->cents;
                $payload['subtotal_cents'] = Money::fromDecimal($order->subtotal)->cents;
                $payload['total_cents'] = max(0, $payload['subtotal_cents'] - $payload['discount_cents']);
            }
            if (isset($datos['lock_version'])) {
                $order->lock_version = (int) $datos['lock_version'];
                $order->saveWithVersion($payload);
            } else {
                $order->update($payload);
            }
        } catch (StaleOrderException $e) {
            return ['error' => $e->getMessage(), 'success' => null];
        }

        AuditLog::record($order, 'discount.applied', [
            'discount' => $oldDiscount,
        ], [
            'discount' => $newDiscount,
            'discount_type_id' => $datos['discount_type_id'] ?? null,
        ], $datos['reason'] ?? 'Descuento en cuenta abierta');

        return [
            'error' => null,
            'success' => $newDiscount > 0
                ? 'Descuento aplicado: $'.number_format((float) $newDiscount, 2)
                : 'Descuento quitado.',
        ];
    }
}
