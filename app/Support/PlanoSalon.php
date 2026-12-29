<?php

namespace App\Support;

use App\Models\Sector;
use App\Models\Table;

/**
 * Ubica escenario, barras y mesas en el plano sin que nada se pise.
 *
 * Respeta las posiciones guardadas; solo corre lo que se superpone o no tiene lugar.
 * No escribe en la base: lo corrido queda fijo recién cuando alguien guarda el plano.
 *
 * @phpstan-type Caja array{x: int, y: int, w: int, h: int}
 */
final class PlanoSalon
{
    public const GRILLA = 24;

    public const PASO = 144;

    private const MARGEN = 24;

    private const AIRE = 12;

    /** Lugar para el título de la zona de mesas. */
    private const TITULO = 64;

    private const ESCENARIO = ['w' => 220, 'h' => 84];

    private const ASIENTO = 44;

    /** @var array<int, Caja> */
    public array $mesas = [];

    /** @var array<int, Caja> */
    public array $barras = [];

    /** @var Caja|null */
    public ?array $escenario = null;

    /** @var Caja|null */
    public ?array $zona = null;

    public int $ancho = 0;

    public int $alto = 0;

    /** Desde dónde arrancan las mesas (también lo usa «Ordenar automáticamente»). */
    public int $inicioMesas = self::TITULO;

    /**
     * @param  iterable<Table>  $mesas
     * @param  iterable<Sector>  $barras  subsectores con sus items cargados
     */
    public function __construct(Sector $sector, iterable $mesas, iterable $barras)
    {
        $this->ubicarFijos($sector, $barras);
        $fijos = $this->fijos();
        $this->inicioMesas = $fijos === [] ? self::TITULO : $this->aGrilla($this->abajo($fijos) + self::TITULO);
        $this->ubicarMesas($mesas);
        $this->medir();
    }

    public static function esSalon(Sector $sector): bool
    {
        return (bool) preg_match('/sal[oó]n/iu', (string) $sector->name);
    }

    /** @return array{w: int, h: int} */
    public static function medidaMesa(int $lugares): array
    {
        return ['w' => $lugares >= 6 ? 124 : 96, 'h' => 92];
    }

    /** @return array{w: int, h: int, columnas: int} */
    public static function medidaBarra(int $asientos): array
    {
        $columnas = $asientos <= 4 ? 2 : min(5, (int) ceil($asientos / 2));
        $filas = max(1, (int) ceil($asientos / $columnas));

        return [
            'w' => max(160, $columnas * self::ASIENTO + ($columnas - 1) * 8 + 32),
            'h' => 86 + $filas * self::ASIENTO + ($filas - 1) * 8,
            'columnas' => $columnas,
        ];
    }

    /** @param  iterable<Sector>  $barras */
    private function ubicarFijos(Sector $sector, iterable $barras): void
    {
        $pendientes = [];
        foreach ($barras as $barra) {
            $cfg = is_array($barra->layout_config) ? $barra->layout_config : [];
            $medida = self::medidaBarra($barra->items->count());
            $pendientes[] = [
                'id' => (int) $barra->id, 'guardada' => isset($cfg['x'], $cfg['y']),
                'caja' => ['x' => (int) ($cfg['x'] ?? self::MARGEN), 'y' => (int) ($cfg['y'] ?? self::MARGEN), 'w' => $medida['w'], 'h' => $medida['h']],
            ];
        }
        if (self::esSalon($sector)) {
            $cfg = is_array($sector->layout_config) ? ($sector->layout_config['fixtures']['stage'] ?? []) : [];
            $pendientes[] = [
                'id' => null, 'guardada' => isset($cfg['x'], $cfg['y']),
                'caja' => ['x' => (int) ($cfg['x'] ?? 380), 'y' => (int) ($cfg['y'] ?? self::MARGEN), ...self::ESCENARIO],
            ];
        }

        // Lo que alguien ubicó a mano tiene prioridad sobre lo que todavía no tiene lugar.
        usort($pendientes, fn (array $a, array $b) => $b['guardada'] <=> $a['guardada']);
        $puestos = [];
        foreach ($pendientes as $p) {
            // Nada pegado al borde del plano.
            $p['caja']['x'] = max(self::AIRE, $p['caja']['x']);
            $p['caja']['y'] = max(self::AIRE, $p['caja']['y']);
            $caja = $this->correrHastaLibre($p['caja'], $puestos, self::MARGEN);
            $puestos[] = $caja;
            if ($p['id'] === null) {
                $this->escenario = $caja;
            } else {
                $this->barras[$p['id']] = $caja;
            }
        }
    }

    /** @param  iterable<Table>  $mesas */
    private function ubicarMesas(iterable $mesas): void
    {
        $guardadas = [];
        $sinLugar = [];
        foreach ($mesas as $mesa) {
            $medida = self::medidaMesa((int) $mesa->capacity);
            if ($mesa->position_x === null || $mesa->position_y === null) {
                $sinLugar[(int) $mesa->id] = $medida;
            } else {
                $guardadas[(int) $mesa->id] = ['x' => (int) $mesa->position_x, 'y' => (int) $mesa->position_y, ...$medida];
            }
        }

        // Si alguna pisa una barra o el escenario (o no deja lugar al título), baja todo el conjunto:
        // así se mantiene la distribución que armaron.
        $fijos = $this->fijos();
        if ($guardadas !== []) {
            $arriba = min(array_column($guardadas, 'y'));
            $pisa = collect($guardadas)->contains(fn (array $c) => $this->choca($c, $fijos) !== null);
            $minimo = $pisa ? $this->inicioMesas : self::TITULO;
            $bajar = max(0, $minimo - $arriba);
            foreach ($guardadas as $id => $caja) {
                $guardadas[$id]['y'] = $caja['y'] + $bajar;
            }
        }

        uasort($guardadas, fn (array $a, array $b) => [$a['y'], $a['x']] <=> [$b['y'], $b['x']]);
        $puestas = $fijos;
        foreach ($guardadas as $id => $caja) {
            // Mesas pegadas a propósito (se tocan) quedan como están; solo se separan las encimadas.
            $this->mesas[$id] = $puestas[] = $this->correrHastaLibre($caja, $puestas, 20, -8);
        }

        $lugar = 0;
        foreach ($sinLugar as $id => $medida) {
            do {
                $caja = [
                    'x' => self::MARGEN + ($lugar % 7) * self::PASO,
                    'y' => $this->inicioMesas + intdiv($lugar, 7) * self::PASO,
                    ...$medida,
                ];
                $lugar++;
            } while ($this->choca($caja, $puestas) !== null);
            $this->mesas[$id] = $puestas[] = $caja;
        }
    }

    private function medir(): void
    {
        if ($this->mesas !== []) {
            $x = max(4, min(array_column($this->mesas, 'x')) - 20);
            $y = max(4, min(array_column($this->mesas, 'y')) - 52);
            $this->zona = ['x' => $x, 'y' => $y, 'w' => $this->derecha($this->mesas) + 20 - $x, 'h' => $this->abajo($this->mesas) + 24 - $y];
        }
        $todo = [...$this->fijos(), ...array_values($this->mesas), ...($this->zona ? [$this->zona] : [])];
        $this->ancho = max(760, $todo === [] ? 0 : $this->derecha($todo) + self::MARGEN);
        $this->alto = max(320, $todo === [] ? 0 : $this->abajo($todo) + self::MARGEN);
    }

    /** @return list<Caja> */
    private function fijos(): array
    {
        return [...array_values($this->barras), ...($this->escenario ? [$this->escenario] : [])];
    }

    /**
     * @param  Caja  $caja
     * @param  list<Caja>  $puestas
     * @return Caja
     */
    private function correrHastaLibre(array $caja, array $puestas, int $separacion, int $aire = self::AIRE): array
    {
        while (($otra = $this->choca($caja, $puestas, $aire)) !== null) {
            $caja['x'] = $otra['x'] + $otra['w'] + max($separacion, $aire);
        }

        return $caja;
    }

    /**
     * @param  Caja  $caja
     * @param  list<Caja>  $puestas
     * @return Caja|null la primera que se superpone
     */
    private function choca(array $caja, array $puestas, int $aire = self::AIRE): ?array
    {
        foreach ($puestas as $o) {
            if ($caja['x'] < $o['x'] + $o['w'] + $aire && $o['x'] < $caja['x'] + $caja['w'] + $aire
                && $caja['y'] < $o['y'] + $o['h'] + $aire && $o['y'] < $caja['y'] + $caja['h'] + $aire) {
                return $o;
            }
        }

        return null;
    }

    /** @param  array<int, Caja>  $cajas */
    private function derecha(array $cajas): int
    {
        return $cajas === [] ? 0 : max(array_map(fn (array $c) => $c['x'] + $c['w'], $cajas));
    }

    /** @param  array<int, Caja>  $cajas */
    private function abajo(array $cajas): int
    {
        return $cajas === [] ? 0 : max(array_map(fn (array $c) => $c['y'] + $c['h'], $cajas));
    }

    private function aGrilla(int $v): int
    {
        return (int) ceil($v / self::GRILLA) * self::GRILLA;
    }
}
