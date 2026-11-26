<?php

namespace App\Services\Pedidos;

use App\Enums\OrderStatus;
use App\Exceptions\InvalidOrderTransition;
use App\Exceptions\StaleOrderException;
use App\Models\Order;
use App\Models\User;

/**
 * Cambio de estado de un pedido, con lock optimista cuando el cliente envía la versión.
 * Las transiciones inválidas y los conflictos de versión se propagan al controlador.
 */
class CambioEstadoPedidoService
{
    /**
     * @throws InvalidOrderTransition si la transición no está permitida
     * @throws StaleOrderException si la versión del pedido ya no coincide
     */
    public function cambiar(Order $order, OrderStatus $target, ?int $lockVersion, User $usuario): void
    {
        $from = $order->statusEnum() ?? OrderStatus::ABIERTO;

        if (! $from->canTransitionTo($target)) {
            throw new InvalidOrderTransition($from, $target);
        }

        if ($lockVersion !== null) {
            $order->lock_version = $lockVersion;
            $order->saveWithVersion(['status' => $target->value]);
            $order->recordStatusChange($from, $target, $usuario, 'Cambio de estado (optimistic lock)');
        } else {
            $order->transitionTo($target, $usuario, 'Cambio de estado');
        }
    }
}
