<?php

namespace App\Services\Respaldo;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Puesta a cero general de un restaurante: borra la operación (ventas, pagos,
 * caja, movimientos de stock, mesas y distribución) y deja el stock en cero.
 * Conserva el catálogo (productos, categorías, insumos, recetas), usuarios,
 * configuración, contactos, talleres y eventos.
 */
class PuestaACeroRestaurante
{
    /** Tablas de operación que se vacían por completo para el restaurante (en orden de hijas a padres). */
    public const VACIAR = [
        'order_item_modifiers',   // hija de order_items (sin restaurant_id)
        'order_items',            // hija de orders (sin restaurant_id)
        'order_status_changes',
        'payments',
        'table_sessions',
        'cash_movements',
        'cash_register_sessions',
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
        'tables',                 // distribución: mesas
        'sectors',                // distribución: sectores/zonas
    ];

    /** Columnas de stock que se llevan a cero (la fila se conserva). */
    public const CERO = [
        'stocks' => 'quantity',
        'market_products' => 'stock_quantity',
    ];

    /**
     * Conteo de filas que se borrarían o pondrían en cero.
     *
     * @return array{borrar: array<string, int>, cero: array<string, int>}
     */
    public function plan(int $restaurantId): array
    {
        $borrar = [];
        foreach (self::VACIAR as $tabla) {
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

        return ['borrar' => $borrar, 'cero' => $cero];
    }

    /** Ejecuta la puesta a cero en una transacción. Devuelve el conteo de lo afectado. */
    public function ejecutar(int $restaurantId): array
    {
        $plan = $this->plan($restaurantId);

        DB::transaction(function () use ($restaurantId, $plan) {
            // Las claves foráneas se desactivan solo durante la operación; la transacción la deshace si falla.
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
            try {
                foreach (array_keys($plan['borrar']) as $tabla) {
                    self::filas($tabla, $restaurantId)->delete();
                }
                foreach (array_keys($plan['cero']) as $tabla) {
                    DB::table($tabla)->where('restaurant_id', $restaurantId)->update([self::CERO[$tabla] => 0]);
                }
            } finally {
                DB::statement('SET FOREIGN_KEY_CHECKS=1');
            }
        });

        return $plan;
    }

    /**
     * Tablas que no tienen restaurant_id: [columna FK, tabla padre]. Se resuelven
     * siguiendo la cadena hasta una tabla que sí lo tenga.
     */
    public const CADENA = [
        'order_items' => ['order_id', 'orders'],
        'order_item_modifiers' => ['order_item_id', 'order_items'],
        'order_status_changes' => ['order_id', 'orders'],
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
