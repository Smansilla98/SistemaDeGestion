<?php

namespace App\Services\Tables;

use App\Models\Order;
use App\Models\Table;
use Illuminate\Support\Collection;

/**
 * Arma la vista del mozo: cada mesa con su estado, cuánto hace que está ocupada, el total
 * y qué tan urgente es atenderla. Las mesas urgentes aparecen primero.
 */
class MozoFloorService
{
    public const URGENCIA = [
        'LISTO' => 0,      // hay un pedido listo para llevar
        'CUENTA' => 1,     // el cliente pidió la cuenta
        'OCUPADA' => 2,    // en consumo, la más antigua primero
        'RESERVADA' => 3,
        'LIBRE' => 4,
        'CERRADA' => 5,
    ];

    /** @return Collection<int, array<string, mixed>> */
    public function mesas(int $restaurantId, int $userId): Collection
    {
        $mesas = Table::query()
            ->where('restaurant_id', $restaurantId)
            ->with(['sector', 'currentOrder', 'currentSession.waiter'])
            ->get();

        return $mesas
            ->map(fn (Table $mesa) => $this->vista($mesa, $userId))
            ->sortBy(fn (array $m) => [$m['urgencia'], $m['desde_timestamp'] ?? PHP_INT_MAX])
            ->values();
    }

    /** @return array<string, mixed> */
    private function vista(Table $mesa, int $userId): array
    {
        $sesion = $mesa->currentSession;
        $pedido = $mesa->currentOrder;
        $ocupada = $mesa->status === Table::STATUS_OCUPADA;

        $estado = match (true) {
            $pedido?->status === Order::STATUS_LISTO => 'LISTO',
            $ocupada && $sesion?->bill_requested_at !== null => 'CUENTA',
            default => $mesa->status,
        };

        $desde = $ocupada ? $sesion?->started_at : null;

        return [
            'id' => $mesa->id,
            'numero' => $mesa->number,
            'etiqueta' => is_numeric($mesa->number) ? 'Mesa '.$mesa->number : (string) $mesa->number,
            'sector' => $mesa->sector?->name,
            'capacidad' => (int) $mesa->capacity,
            'estado' => $estado,
            'estado_label' => match ($estado) {
                'LISTO' => 'Listo para llevar',
                'CUENTA' => 'Pidió la cuenta',
                'OCUPADA' => 'En consumo',
                'RESERVADA' => 'Reservada',
                'LIBRE' => 'Libre',
                default => 'Cerrada',
            },
            'urgencia' => self::URGENCIA[$estado] ?? 9,
            'mozo' => $sesion?->waiter?->name,
            'es_mia' => $sesion?->waiter_id === $userId,
            'minutos' => $desde ? max(0, (int) $desde->diffInMinutes(now())) : null,
            'desde_timestamp' => $desde?->timestamp,
            'total' => $pedido && (float) $pedido->total > 0 ? (float) $pedido->total : null,
            'puede_cobrar' => $ocupada,
            'pidio_cuenta_at' => $ocupada ? $sesion?->bill_requested_at : null,
        ];
    }
}
