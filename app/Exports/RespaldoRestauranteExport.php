<?php

namespace App\Exports;

use App\Services\Respaldo\PuestaACeroRestaurante;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Respaldo completo de un restaurante: una hoja por cada tabla que guarda datos
 * de ese restaurante (y las tablas hijas que no tienen restaurant_id).
 */
class RespaldoRestauranteExport implements WithMultipleSheets
{
    public function __construct(protected int $restaurantId) {}

    /** @return array<int, object> */
    public function sheets(): array
    {
        $hojas = [];
        foreach (self::tablasDelRestaurante() as $tabla) {
            $hojas[] = new RespaldoTablaSheet($tabla, $this->restaurantId);
        }

        return $hojas;
    }

    /**
     * Tablas con restaurant_id más las hijas conocidas, en el orden en que existen.
     *
     * @return list<string>
     */
    public static function tablasDelRestaurante(): array
    {
        $tablas = collect(Schema::getTables())
            ->pluck('name')
            ->filter(fn (string $tabla) => Schema::hasColumn($tabla, 'restaurant_id'))
            ->values()
            ->all();

        foreach (array_keys(PuestaACeroRestaurante::CADENA) as $hija) {
            if (Schema::hasTable($hija)) {
                $tablas[] = $hija;
            }
        }

        sort($tablas);

        return $tablas;
    }
}
