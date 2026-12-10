<?php

namespace App\Services\Kitchen;

use App\Models\Order;
use App\Models\User;
use App\Notifications\OrderDispatchedNotification;
use App\Services\NotificationService;

/**
 * Aviso "pedido listo": notificación en la campana (y push si el usuario lo tiene activo) al salón.
 * Lo usan la cocina web y la API, así el aviso llega igual desde la pantalla o desde la app.
 */
class OrderReadyNotifier
{
    public function __construct(private NotificationService $notifications) {}

    public function notify(Order $order, string $status = 'LISTO'): void
    {
        $this->notifications->notifyOrderReady($order);

        User::where('restaurant_id', $order->restaurant_id)
            ->where('is_active', true)
            ->whereIn('role', ['MOZO', 'ENCARGADO', 'ADMIN', 'CAJERO'])
            ->get()
            ->each(fn (User $u) => $u->notify(new OrderDispatchedNotification($order, $status)));
    }
}
