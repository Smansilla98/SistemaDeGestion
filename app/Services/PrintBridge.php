<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Puente app móvil -> web: la app pide una impresión y la web abierta en el equipo de la impresora
 * la toma, abre la vista automática (comanda, ticket de ítem o cuenta) y la imprime.
 */
class PrintBridge
{
    public const TABLA = 'print_jobs';

    public const COCINA = 'cocina';

    public const TICKET_ITEM = 'ticket_item';

    public const CUENTA = 'cuenta';

    /** Un trabajo tomado y no confirmado se libera tras este tiempo (el equipo se cerró). */
    public const RECLAMO_SEGUNDOS = 90;

    /** Trabajos más viejos que esto no se imprimen: una comanda de hace una hora confunde. */
    public const VIGENCIA_MINUTOS = 15;

    public function solicitar(int $restaurantId, string $kind, ?int $orderId, ?int $itemId, ?int $tableId, ?int $userId): int
    {
        return (int) DB::table(self::TABLA)->insertGetId([
            'restaurant_id' => $restaurantId,
            'kind' => $kind,
            'order_id' => $orderId,
            'order_item_id' => $itemId,
            'table_id' => $tableId,
            'requested_by' => $userId,
            'status' => 'PENDING',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Trabajos que este restaurante todavía tiene que imprimir, con la URL de la vista a imprimir. */
    public function pendientes(int $restaurantId): array
    {
        $desde = now()->subMinutes(self::VIGENCIA_MINUTOS);
        $liberable = now()->subSeconds(self::RECLAMO_SEGUNDOS);

        return DB::table(self::TABLA)
            ->where('restaurant_id', $restaurantId)
            ->where('created_at', '>=', $desde)
            ->where(function ($q) use ($liberable) {
                $q->where('status', 'PENDING')
                    ->orWhere(fn ($q2) => $q2->where('status', 'CLAIMED')->where('claimed_at', '<', $liberable));
            })
            ->orderBy('id')
            ->limit(10)
            ->get()
            ->map(fn ($job) => ['id' => (int) $job->id, 'kind' => $job->kind, 'url' => $this->url($job)])
            ->filter(fn (array $job) => $job['url'] !== null)
            ->values()
            ->all();
    }

    /** Un solo equipo imprime cada trabajo: el primero que lo reclama. */
    public function reclamar(int $jobId, int $restaurantId, int $userId): ?string
    {
        $job = DB::table(self::TABLA)->where('id', $jobId)->where('restaurant_id', $restaurantId)->first();
        if ($job === null) {
            return null;
        }

        $liberable = now()->subSeconds(self::RECLAMO_SEGUNDOS);
        $tomados = DB::table(self::TABLA)
            ->where('id', $jobId)
            ->where('restaurant_id', $restaurantId)
            ->where(function ($q) use ($liberable) {
                $q->where('status', 'PENDING')
                    ->orWhere(fn ($q2) => $q2->where('status', 'CLAIMED')->where('claimed_at', '<', $liberable));
            })
            ->update(['status' => 'CLAIMED', 'claimed_by' => $userId, 'claimed_at' => now(), 'updated_at' => now()]);

        return $tomados === 1 ? $this->url($job) : null;
    }

    public function marcarImpresa(int $jobId, int $restaurantId): bool
    {
        return DB::table(self::TABLA)
            ->where('id', $jobId)
            ->where('restaurant_id', $restaurantId)
            ->where('status', 'CLAIMED')
            ->update(['status' => 'PRINTED', 'printed_at' => now(), 'updated_at' => now()]) === 1;
    }

    /** URL de la vista automática (imprime sola al cargarse). Se resuelve acá, nunca desde el cliente. */
    public function url(object $job): ?string
    {
        return match ($job->kind) {
            self::COCINA => $job->order_id ? route('orders.print.kitchen.auto', ['order' => $job->order_id]) : null,
            self::TICKET_ITEM => ($job->order_id && $job->order_item_id)
                ? route('orders.print.item-ticket.auto', ['order' => $job->order_id, 'item' => $job->order_item_id])
                : null,
            self::CUENTA => $job->table_id ? route('tables.print-consolidated-receipt-auto', ['table' => $job->table_id]) : null,
            default => null,
        };
    }
}
