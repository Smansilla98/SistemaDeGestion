<?php

declare(strict_types=1);

namespace App\Services\Recuperacion;

use App\Enums\OrderStatus;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderStatusChange;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Recupera pedidos al estado que tenían en un momento exacto.
 *
 * Reconstruye el estado de cada pedido a partir de order_status_changes (la historia de transiciones):
 * el estado "en T" es el to_status del último cambio anterior o igual a T. Así se ve qué estaba
 * abierto a las 11:00 y lo cerró o canceló una puesta a punto a las 11:05.
 *
 * Reglas de seguridad:
 * - Sólo se restauran pedidos sin pagos: un pago ya es registro contable y no se revierte desde acá.
 * - No toca stock: una puesta a punto ya fijó el stock con el conteo.
 * - Una mesa ocupada por otro pedido, o una sesión de mesa cerrada, no se pisan: se omiten con motivo.
 */
final class RecuperacionPedidosService
{
    private const CERRADOS = [OrderStatus::CERRADO, OrderStatus::CANCELADO];

    /**
     * Pedidos que estaban activos en T y hoy están cerrados o cancelados.
     *
     * @return Collection<int, array{id: int, number: ?string, customer_name: ?string, table_id: ?int, en_t: string, hoy: string, cambio_at: ?string, motivo: ?string, pagos: int, recuperable: bool, motivo_bloqueo: ?string}>
     */
    public function recuperables(int $restaurantId, CarbonInterface $at): Collection
    {
        $candidatos = Order::query()
            ->withoutGlobalScopes()
            ->where('restaurant_id', $restaurantId)
            ->where('created_at', '<=', $at)
            ->whereIn('status', array_map(fn (OrderStatus $s) => $s->value, self::CERRADOS))
            ->where('updated_at', '>', $at)
            ->get();

        if ($candidatos->isEmpty()) {
            return collect();
        }

        $cambios = OrderStatusChange::query()
            ->whereIn('order_id', $candidatos->pluck('id'))
            ->orderBy('created_at')->orderBy('id')
            ->get()
            ->groupBy('order_id');

        $pagos = Payment::query()
            ->withoutGlobalScopes()
            ->whereIn('order_id', $candidatos->pluck('id'))
            ->selectRaw('order_id, COUNT(*) as n')
            ->groupBy('order_id')
            ->pluck('n', 'order_id');

        return $candidatos
            ->map(function (Order $order) use ($at, $cambios, $pagos) {
                $historia = $cambios->get($order->id, collect());
                $antes = $historia->filter(fn (OrderStatusChange $c) => $c->created_at <= $at);
                $despues = $historia->filter(fn (OrderStatusChange $c) => $c->created_at > $at);

                // Sin cambios previos a T: el estado en T es el "from" del primer cambio posterior.
                $enT = $antes->last()?->to_status ?? $despues->first()?->from_status;
                if ($enT === null || in_array($enT, self::CERRADOS, true)) {
                    return null; // ya estaba cerrado en T, o no hay historia para saber qué tenía
                }
                if ($despues->isEmpty()) {
                    return null;
                }

                $enTValor = $enT instanceof OrderStatus ? $enT->value : (string) $enT;
                $pagosCount = (int) ($pagos[$order->id] ?? 0);
                [$bloqueo] = $this->bloqueoPara($order, $pagosCount);

                return [
                    'id' => $order->id,
                    'number' => $order->number,
                    'customer_name' => $order->customer_name,
                    'table_id' => $order->table_id,
                    'en_t' => $enTValor,
                    'hoy' => $order->status instanceof OrderStatus ? $order->status->value : (string) $order->status,
                    'cambio_at' => $despues->first()?->created_at?->toIso8601String(),
                    'motivo' => $despues->last()?->reason,
                    'pagos' => $pagosCount,
                    'recuperable' => $bloqueo === null,
                    'motivo_bloqueo' => $bloqueo,
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * Cambios de estado de los pedidos del restaurante en la ventana [T, ahora]: la línea de tiempo.
     *
     * @return Collection<int, array{order_id: int, number: ?string, from: ?string, to: string, reason: ?string, user: ?string, at: string}>
     */
    public function cambiosDesde(int $restaurantId, CarbonInterface $at, int $limite = 300): Collection
    {
        return OrderStatusChange::query()
            ->join('orders', 'orders.id', '=', 'order_status_changes.order_id')
            ->where('orders.restaurant_id', $restaurantId)
            ->where('order_status_changes.created_at', '>=', $at)
            ->orderByDesc('order_status_changes.created_at')
            ->limit($limite)
            ->select('order_status_changes.*', 'orders.number as order_number')
            ->with('user:id,name')
            ->get()
            ->map(fn (OrderStatusChange $c) => [
                'order_id' => $c->order_id,
                'number' => $c->getAttribute('order_number'),
                'from' => $c->from_status instanceof OrderStatus ? $c->from_status->value : $c->from_status,
                'to' => $c->to_status instanceof OrderStatus ? $c->to_status->value : (string) $c->to_status,
                'reason' => $c->reason,
                'user' => $c->user?->name,
                'at' => $c->created_at?->toIso8601String(),
            ]);
    }

    /**
     * @param  list<int>  $orderIds
     * @return array{restaurados: list<int>, omitidos: list<array{id: int, motivo: string}>}
     */
    public function restaurar(int $restaurantId, array $orderIds, CarbonInterface $at, User $por): array
    {
        $permitidos = $this->recuperables($restaurantId, $at)->keyBy('id');
        $restaurados = [];
        $omitidos = [];

        foreach (array_values(array_unique(array_map('intval', $orderIds))) as $id) {
            $fila = $permitidos->get($id);
            if ($fila === null) {
                $omitidos[] = ['id' => $id, 'motivo' => 'No figura como recuperable para ese momento.'];

                continue;
            }
            if (! $fila['recuperable']) {
                $omitidos[] = ['id' => $id, 'motivo' => $fila['motivo_bloqueo'] ?? 'No recuperable.'];

                continue;
            }

            DB::transaction(function () use ($id, $restaurantId, $fila, $at, $por, &$restaurados, &$omitidos) {
                $order = Order::query()->withoutGlobalScopes()->where('restaurant_id', $restaurantId)->lockForUpdate()->find($id);
                if ($order === null) {
                    $omitidos[] = ['id' => $id, 'motivo' => 'El pedido ya no existe.'];

                    return;
                }

                // Revalidar dentro del lock: pudo cambiar entre la vista y el clic.
                $pagos = Payment::query()->withoutGlobalScopes()->where('order_id', $order->id)->count();
                [$bloqueo] = $this->bloqueoPara($order, $pagos);
                $actual = $order->status instanceof OrderStatus ? $order->status->value : (string) $order->status;
                if ($bloqueo !== null || $actual !== $fila['hoy']) {
                    $omitidos[] = ['id' => $id, 'motivo' => $bloqueo ?? 'El pedido cambió mientras lo revisabas. Volvé a verlo.'];

                    return;
                }

                $desde = $order->status;
                $hasta = OrderStatus::from($fila['en_t']);
                $order->forceFill([
                    'status' => $hasta->value,
                    'closed_at' => null,
                ])->save();

                $motivo = 'Recuperación: estado al '.$at->format('d/m/Y H:i:s');
                OrderStatusChange::query()->create([
                    'order_id' => $order->id,
                    'from_status' => $desde instanceof OrderStatus ? $desde->value : $desde,
                    'to_status' => $hasta->value,
                    'user_id' => $por->id,
                    'reason' => $motivo,
                    'created_at' => now(),
                ]);

                AuditLog::record($order, 'order.recuperado', ['status' => $actual], ['status' => $hasta->value], $motivo);
                $restaurados[] = $order->id;
            });
        }

        return ['restaurados' => $restaurados, 'omitidos' => $omitidos];
    }

    /**
     * @return array{0: ?string}  motivo por el que no se puede restaurar, o null
     */
    private function bloqueoPara(Order $order, int $pagos): array
    {
        if ($pagos > 0) {
            return ['Tiene pagos registrados: un cobro no se revierte desde acá.'];
        }
        if ($order->table_id !== null) {
            $ocupadaPorOtro = Order::query()->withoutGlobalScopes()
                ->where('restaurant_id', $order->restaurant_id)
                ->where('table_id', $order->table_id)
                ->where('id', '!=', $order->id)
                ->whereNotIn('status', array_map(fn (OrderStatus $s) => $s->value, self::CERRADOS))
                ->exists();
            if ($ocupadaPorOtro) {
                return ['La mesa ya tiene otro pedido abierto.'];
            }
            if ($order->table_session_id !== null) {
                $sesionAbierta = DB::table('table_sessions')->where('id', $order->table_session_id)->where('status', 'ABIERTA')->exists();
                if (! $sesionAbierta) {
                    return ['La sesión de mesa está cerrada: reabrila antes de recuperar este pedido.'];
                }
            }
        }

        return [null];
    }
}
