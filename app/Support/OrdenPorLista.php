<?php

namespace App\Support;

/**
 * Orden por una lista fija de valores, portable (MySQL y SQLite).
 * Reemplaza FIELD(col, ...), que solo existe en MySQL. Los valores son constantes del código.
 */
final class OrdenPorLista
{
    /** @param  list<string>  $valores */
    public static function sql(string $columna, array $valores): string
    {
        $casos = '';
        foreach (array_values($valores) as $i => $v) {
            $casos .= " WHEN '".str_replace("'", "''", $v)."' THEN {$i}";
        }

        return "CASE {$columna}{$casos} ELSE ".count($valores).' END';
    }
}
