<?php

namespace App\Support;

use App\Models\Table;

/**
 * Etiquetas cortas y parejas para leer rápido el plano: «3 bis» → «3B», «3 bisss» → «3C».
 *
 * Solo cambia cómo se muestra: el nombre guardado (tickets, pedidos, app) queda igual.
 */
final class EtiquetaMesa
{
    /**
     * Las «bis» de un mismo número toman letras en orden (menos «s» primero, después la más antigua),
     * salteando las letras que ya usa otra mesa, para que nunca haya dos iguales.
     *
     * @param  iterable<Table>  $mesas  mesas de un mismo sector
     * @return array<int, string> etiqueta por id de mesa
     */
    public static function mapa(iterable $mesas): array
    {
        $etiquetas = [];
        $usadas = [];
        $bis = [];

        foreach ($mesas as $mesa) {
            $nombre = trim((string) $mesa->number);
            if (preg_match('/^(?:mesa\s+)?(\d+)\s*[-.]?\s*(bis+)$/iu', $nombre, $m)) {
                $bis[$m[1]][] = ['id' => (int) $mesa->id, 'eses' => strlen($m[2]) - 2, 'nombre' => $nombre];

                continue;
            }
            $corta = preg_match('/^(?:mesa\s+)?(\d+)\s*[-.]?\s*([a-z])?$/iu', $nombre, $m)
                ? $m[1].strtoupper($m[2] ?? '')
                : $nombre;
            // «3b» y «3 B» a la vez: la segunda conserva su nombre para poder distinguirlas.
            $etiquetas[(int) $mesa->id] = isset($usadas[$corta]) ? $nombre : $corta;
            $usadas[$corta] = true;
        }

        foreach ($bis as $numero => $grupo) {
            usort($grupo, fn (array $a, array $b) => [$a['eses'], $a['id']] <=> [$b['eses'], $b['id']]);
            $letras = range('B', 'Z');
            foreach ($grupo as $mesa) {
                while ($letras !== [] && isset($usadas[$numero.$letras[0]])) {
                    array_shift($letras);
                }
                $letra = array_shift($letras);
                $etiquetas[$mesa['id']] = $letra === null ? $mesa['nombre'] : $numero.$letra;
            }
        }

        return $etiquetas;
    }

    /** «3B» → «Mesa 3B»; «Barra 1» queda igual. */
    public static function conMesa(string $etiqueta): string
    {
        return preg_match('/^\d/', $etiqueta) ? 'Mesa '.$etiqueta : $etiqueta;
    }
}
