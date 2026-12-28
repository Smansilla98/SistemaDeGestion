<?php

namespace App\Services\Respaldo;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Puesta a cero de un restaurante: borra la operación (ventas, pagos, caja, compras,
 * movimientos de stock) y deja el stock en cero.
 *
 * Dos modos:
 * - Completa: además borra mesas y sectores (distribución).
 * - Intermedia (conservarAbm): conserva mesas, sectores y barras como ABM; solo
 *   los lleva a estado libre. Es el punto de partida para volver a arrancar.
 *
 * Siempre conserva el catálogo (productos, categorías, insumos, recetas), usuarios,
 * configuración, contactos, talleres y eventos.
 */
class PuestaACeroRestaurante
{
    /** Tablas de operación que se vacían por completo (en orden de hijas a padres). */
    public const VACIAR = [
        'order_item_modifiers',   // hija de order_items (sin restaurant_id)
        'order_items',            // hija de orders (sin restaurant_id)
        'order_status_changes',
        'payments',
        'table_sessions',
        'cash_movements',
        'cash_session_counts',    // arqueo por medio: hija de cash_register_sessions
        'cash_register_sessions',
        'purchases',              // compra: hija de stock_movements (sin restaurant_id)
        'stock_movements',
        'market_stock_movements',
        'stock_reset_items',      // hija de stock_resets (sin restaurant_id)
        'stock_resets',
        'consignment_settlements',
        'consignment_items',
        'consignments',
        'cycle_order_items',
        'cycle_orders',
        'order_cycles',
        'distribution_payouts',
        'activity_entries',
        'order_counters',
        'orders',
        'audit_logs',
        'user_messages',
        'notification_dispatches',
    ];

    /** Solo en la puesta a cero completa: mesas y sectores (distribución). */
    public const VACIAR_DISTRIBUCION = [
        'tables',
        'sectors',
    ];

    /** Columnas de stock que se llevan a cero (la fila se conserva). */
    public const CERO = [
        'stocks' => 'quantity',
        'market_products' => 'stock_quantity',
    ];

    /** Valores de estado de mesas y barras en la puesta a cero intermedia. */
    public const ESTADO_LIBRE = [
        'status' => 'LIBRE',
        'current_order_id' => null,
        'current_session_id' => null,
    ];

    /**
     * Conteo de filas que se borrarían, se pondrían en cero o se liberarían.
     *
     * @return array{borrar: array<string, int>, cero: array<string, int>, liberar: array<string, int>}
     */
    public function plan(int $restaurantId, bool $conservarAbm = false): array
    {
        $borrar = [];
        $tablas = $conservarAbm ? self::VACIAR : array_merge(self::VACIAR, self::VACIAR_DISTRIBUCION);
        foreach ($tablas as $tabla) {
            if (Schema::hasTable($tabla)) {
                $borrar[$tabla] = self::filas($tabla, $restaurantId)->count();
            }
        }

        $cero = [];
        foreach (self::CERO as $tabla => $columna) {
            if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, $columna)) {
                $cero[$tabla] = DB::table($tabla)->where('restaurant_id', $restaurantId)->where($columna, '!=', 0)->count();
            }
        }

        $liberar = [];
        if ($conservarAbm) {
            $liberar['tables'] = $this->mesasOcupadas($restaurantId)->count();
            $liberar['subsector_items'] = $this->banquetasOcupadas($restaurantId)->count();
        }

        return ['borrar' => $borrar, 'cero' => $cero, 'liberar' => $liberar];
    }

    /** Ejecuta la puesta a cero en una transacción. Devuelve el conteo de lo afectado. */
    public function ejecutar(int $restaurantId, bool $conservarAbm = false): array
    {
        $plan = $this->plan($restaurantId, $conservarAbm);

        DB::transaction(function () use ($restaurantId, $plan, $conservarAbm) {
            // Las claves foráneas se desactivan solo durante la operación; la transacción la deshace si falla.
            $mysql = DB::getDriverName() === 'mysql';
            // SQLite (tests locales): PRAGMA foreign_keys no aplica dentro de una transacción; se difieren al commit.
            DB::statement($mysql ? 'SET FOREIGN_KEY_CHECKS=0' : 'PRAGMA defer_foreign_keys = ON');
            try {
                foreach (array_keys($plan['borrar']) as $tabla) {
                    self::filas($tabla, $restaurantId)->delete();
                }
                foreach (array_keys($plan['cero']) as $tabla) {
                    DB::table($tabla)->where('restaurant_id', $restaurantId)->update([self::CERO[$tabla] => 0]);
                }
                if ($conservarAbm) {
                    $this->mesasOcupadas($restaurantId)->update(self::ESTADO_LIBRE);
                    $this->banquetasOcupadas($restaurantId)->update(self::ESTADO_LIBRE);
                }
            } finally {
                if ($mysql) {
                    DB::statement('SET FOREIGN_KEY_CHECKS=1');
                }
            }
        });

        return $plan;
    }

    /** Mesas del restaurante que no están libres o tienen pedido/sesión enganchada. */
    private function mesasOcupadas(int $restaurantId): Builder
    {
        return DB::table('tables')
            ->where('restaurant_id', $restaurantId)
            ->where(function ($q) {
                $q->where('status', '!=', 'LIBRE')
                    ->orWhereNotNull('current_order_id')
                    ->orWhereNotNull('current_session_id');
            });
    }

    /** Banquetas o lugares de barra ocupados (se resuelven por su sector). */
    private function banquetasOcupadas(int $restaurantId): Builder
    {
        return DB::table('subsector_items')
            ->whereIn('subsector_id', DB::table('sectors')->where('restaurant_id', $restaurantId)->select('id'))
            ->where(function ($q) {
                $q->where('status', '!=', 'LIBRE')
                    ->orWhereNotNull('current_order_id')
                    ->orWhereNotNull('current_session_id');
            });
    }

    /**
     * Tablas que no tienen restaurant_id: [columna FK, tabla padre]. Se resuelven
     * siguiendo la cadena hasta una tabla que sí lo tenga.
     */
    public const CADENA = [
        'order_items' => ['order_id', 'orders'],
        'order_item_modifiers' => ['order_item_id', 'order_items'],
        'order_status_changes' => ['order_id', 'orders'],
        'purchases' => ['stock_movement_id', 'stock_movements'],
        'stock_reset_items' => ['stock_reset_id', 'stock_resets'],
        'consignment_items' => ['consignment_id', 'consignments'],
        'cycle_orders' => ['order_cycle_id', 'order_cycles'],
        'cycle_order_items' => ['cycle_order_id', 'cycle_orders'],
        'notification_dispatches' => ['user_id', 'users'],
    ];

    /** Consulta de filas de una tabla que pertenecen al restaurante (directa o a través de la cadena). */
    public static function filas(string $tabla, int $restaurantId): Builder
    {
        if (Schema::hasColumn($tabla, 'restaurant_id')) {
            return DB::table($tabla)->where($tabla.'.restaurant_id', $restaurantId);
        }

        if (! isset(self::CADENA[$tabla])) {
            throw new \InvalidArgumentException("Tabla sin relación de restaurante: {$tabla}");
        }

        [$fk, $padre] = self::CADENA[$tabla];

        return DB::table($tabla)->whereIn($fk, self::filas($padre, $restaurantId)->select('id'));
    }
}
