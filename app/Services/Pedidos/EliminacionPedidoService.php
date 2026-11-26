<?php

namespace App\Services\Pedidos;

use App\Models\Order;

/**
 * Reglas de eliminación de pedidos según el rol del usuario.
 * ADMIN (y roles equivalentes) pueden eliminar cualquier pedido; el resto sólo en
 * ABIERTO, EN_PREPARACION o CANCELADO y sin pagos asociados.
 */
class EliminacionPedidoService
{
    /** Motivo por el que el usuario no puede eliminar el pedido, o null si puede. */
    public function motivoNoEliminable(Order $order, bool $isAdmin): ?string
    {
        if ($isAdmin) {
            return null;
        }

        if (! in_array($order->status, ['ABIERTO', 'EN_PREPARACION', 'CANCELADO'])) {
            return 'Solo se pueden eliminar pedidos en estado ABIERTO, EN PREPARACIÓN o CANCELADO';
        }

        if ($order->payments()->count() > 0) {
            return 'No se puede eliminar un pedido que tiene pagos asociados';
        }

        return null;
    }
}
