<?php

declare(strict_types=1);

namespace App\Services\Events;

use App\Models\ActivityCategory;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Ida y vuelta entre los eventos del sistema y la planilla de agenda del espacio
 * (una hoja por mes: DÍA, FECHA, DISPONIBILIDAD, HS, EVENTO, TIPO, HORARIO, RESPONSABLE, SONIDISTA,
 * SALÓN, ENTRADA, FLYER, CONVOCATORIA, REDES / CONTACTO, DETALLES).
 *
 * Importar no borra nada: crea los eventos nuevos y actualiza los que ya existen (mismo día y mismo nombre).
 * Exportar arma el mismo Excel, con los días libres y las listas desplegables.
 */
final class AgendaPlanillaService
{
    /** Campos de la fila que se comparan para saber si un evento cambió. */
    private const CAMPOS = ['time', 'time_slot', 'tipo', 'responsible', 'sound_tech', 'room_setup', 'entry', 'flyer',
        'expected_attendance', 'contact_info', 'description', 'to_confirm'];

    /**
     * Lee el Excel y devuelve las filas con evento, normalizadas.
     *
     * @return array{filas: list<array<string, mixed>>, avisos: list<string>}
     */
    public function leer(string $ruta, int $anio): array
    {
        $libro = IOFactory::load($ruta);
        $meses = array_flip(array_map([self::class, 'plano'], config('agenda_planilla.meses')));
        $filas = [];
        $avisos = [];

        foreach ($libro->getAllSheets() as $hoja) {
            $mes = $meses[self::plano($hoja->getTitle())] ?? null;
            if ($mes === null) {
                $avisos[] = "Hoja «{$hoja->getTitle()}» ignorada: el nombre no es un mes.";

                continue;
            }
            $col = $this->columnas($hoja);
            if (! isset($col['EVENTO'], $col['FECHA'])) {
                $avisos[] = "Hoja «{$hoja->getTitle()}» ignorada: no tiene las columnas FECHA y EVENTO.";

                continue;
            }

            // La planilla suele ser una temporada (ej. mayo a abril): cada hoja toma el año en que sus
            // nombres de día coinciden con las fechas.
            $anioHoja = $this->anioDeLaHoja($hoja, $col, $mes, $anio);
            if ($anioHoja === null) {
                $avisos[] = "Hoja «{$hoja->getTitle()}»: los nombres de día no coinciden con las fechas de {$anio} ni de los años vecinos. Se toma {$anio}; revisala antes de importar.";
                $anioHoja = $anio;
            } elseif ($anioHoja !== $anio) {
                $avisos[] = "Hoja «{$hoja->getTitle()}» tomada como {$anioHoja}: sus días de la semana corresponden a ese año.";
            }

            $dia = null;
            for ($r = 2; $r <= $hoja->getHighestRow(); $r++) {
                $v = fn (string $c) => isset($col[$c]) ? trim((string) $hoja->getCell($col[$c].$r)->getFormattedValue()) : '';
                // Las filas siguientes del mismo día dejan DÍA y FECHA vacíos.
                $fecha = $v('FECHA');
                if ($fecha !== '') {
                    $dia = $this->diaDelMes($fecha);
                }
                $nombre = $v('EVENTO');
                if ($nombre === '' || $dia === null) {
                    continue;
                }
                if (! checkdate($mes, $dia, $anioHoja)) {
                    $avisos[] = "{$hoja->getTitle()} fila {$r}: el día {$dia} no existe.";

                    continue;
                }

                $hs = $v('HS');
                $hora = self::hora($hs);
                $conv = preg_replace('/\D/', '', $v('CONVOCATORIA APROX'));
                $filas[] = [
                    'hoja' => $hoja->getTitle(), 'fila' => $r,
                    'date' => sprintf('%04d-%02d-%02d', $anioHoja, $mes, $dia),
                    'name' => Str::limit($nombre, 250, ''),
                    'time' => $hora,
                    'time_slot' => self::opcion($v('HORARIO'), config('agenda_planilla.franjas')) ?: self::franjaDeHora($hora),
                    'tipo' => self::opcion($v('TIPO DE EVENTO'), config('agenda_planilla.tipos')),
                    'responsible' => Str::limit($v('RESPONSABLE'), 150, '') ?: null,
                    'sound_tech' => Str::limit(self::opcion($v('SONIDISTA'), config('agenda_planilla.sonidistas')), 80, '') ?: null,
                    'room_setup' => Str::limit(self::opcion($v('SALÓN / ESCENARIO'), config('agenda_planilla.salones')), 40, '') ?: null,
                    'entry' => Str::limit($v('ENTRADA'), 120, '') ?: null,
                    'flyer' => Str::limit($v('FLYER'), 255, '') ?: null,
                    'expected_attendance' => $conv !== '' ? (int) $conv : null,
                    'contact_info' => Str::limit($v('REDES / CONTACTO'), 255, '') ?: null,
                    // HS con texto que no es una hora (ej. «15 a 19») va a detalles para no perderlo.
                    'description' => trim(implode("\n", array_filter([$v('DETALLES'), ($hs !== '' && $hora === null) ? "HS: {$hs}" : null]))) ?: null,
                    'to_confirm' => self::plano($v('DISPONIBILIDAD')) === 'A CONFIRMAR',
                ];
            }
        }

        return ['filas' => $filas, 'avisos' => $avisos];
    }

    /**
     * Marca cada fila como nueva, con cambios o igual, comparando con los eventos del local.
     *
     * @param  list<array<string, mixed>>  $filas
     * @return list<array<string, mixed>>
     */
    public function comparar(int $org, array $filas): array
    {
        if ($filas === []) {
            return [];
        }
        $existentes = $this->existentes($org, array_column($filas, 'date'));

        return array_map(function (array $f) use ($existentes) {
            $ev = $existentes->get(self::clave($f['date'], $f['name']));
            $f['event_id'] = $ev?->id;
            $f['accion'] = $ev === null ? 'nuevo' : ($this->cambios($ev, $f) ? 'actualiza' : 'igual');

            return $f;
        }, $filas);
    }

    /**
     * Crea o actualiza los eventos. Nada se borra.
     *
     * @param  list<array<string, mixed>>  $filas
     * @return array{creados:int, actualizados:int, iguales:int}
     */
    public function aplicar(int $org, int $userId, array $filas): array
    {
        $res = ['creados' => 0, 'actualizados' => 0, 'iguales' => 0];

        DB::transaction(function () use ($org, $userId, $filas, &$res) {
            $existentes = $this->existentes($org, array_column($filas, 'date'));
            foreach ($filas as $f) {
                $clave = self::clave($f['date'], $f['name']);
                $ev = $existentes->get($clave);
                $datos = $this->datosEvento($org, $f);
                if ($ev === null) {
                    $ev = Event::query()->create($datos + ['restaurant_id' => $org, 'created_by' => $userId, 'name' => $f['name'],
                        'date' => $f['date'], 'status' => Event::STATUS_PROGRAMADO]);
                    $existentes->put($clave, $ev);
                    $res['creados']++;
                } elseif ($this->cambios($ev, $f)) {
                    $ev->update($datos);
                    $res['actualizados']++;
                } else {
                    $res['iguales']++;
                }
            }
        });

        return $res;
    }

    /** Excel con una hoja por mes (desde el mes indicado, tantos meses como se pidan), en el formato de la planilla. */
    public function exportar(int $org, CarbonImmutable $desde, int $meses = 12): Spreadsheet
    {
        $desde = $desde->startOfMonth();
        $hasta = $desde->addMonthsNoOverflow(max(1, min(24, $meses)) - 1)->endOfMonth();
        $libro = new Spreadsheet;
        $libro->removeSheetByIndex(0);
        $eventos = Event::query()->with('category')->where('restaurant_id', $org)
            ->whereBetween('date', [$desde->toDateString(), $hasta->toDateString()])
            ->where('status', '!=', Event::STATUS_CANCELADO)
            ->orderBy('date')->orderByRaw('time IS NULL')->orderBy('time')->get()
            ->groupBy(fn (Event $e) => $e->date->toDateString());

        for ($m = $desde; $m->lte($hasta); $m = $m->addMonthNoOverflow()) {
            $hoja = $libro->createSheet();
            $hoja->setTitle(config('agenda_planilla.meses')[$m->month]);
            $this->hojaDelMes($hoja, $m, $eventos);
        }
        $libro->setActiveSheetIndex(0);

        return $libro;
    }

    public static function hora(string $texto): ?string
    {
        $t = self::plano($texto);
        if (preg_match('/^(\d{1,2})(?:[:.](\d{2}))?\s*(?:HS|H|HRS)?\.?$/', $t, $m) && (int) $m[1] < 24) {
            return sprintf('%02d:%02d', (int) $m[1], (int) ($m[2] ?? 0));
        }

        return null;
    }

    /** Franja de la planilla según la hora (si no se cargó a mano). */
    public static function franjaDeHora(?string $hora): ?string
    {
        if ($hora === null) {
            return null;
        }
        $h = (int) substr($hora, 0, 2);

        return match (true) {
            $h >= 6 && $h < 19 => 'DÍA / TARDE',
            $h >= 19 => 'NOCHE',
            default => 'TRASNOCHE',
        };
    }

    /** Valor como se escribe en la lista desplegable, si coincide (sin importar mayúsculas ni tildes). */
    public static function opcion(string $valor, array $opciones): string
    {
        $p = self::plano($valor);
        foreach ($opciones as $o) {
            if (self::plano($o) === $p) {
                return $o;
            }
        }

        return trim($valor);
    }

    /** Datos del evento a partir de una fila (crea la categoría si el tipo es nuevo). */
    public function datosEvento(int $org, array $f): array
    {
        return [
            // Igual que lo guarda la base (HH:MM:SS), así una fila sin cambios no queda como modificada.
            'time' => ! empty($f['time']) ? substr((string) $f['time'], 0, 5).':00' : null,
            'time_slot' => $f['time_slot'] ?? null,
            'activity_category_id' => ! empty($f['tipo']) ? ActivityCategory::findOrCreateByName($org, (string) $f['tipo'])?->id : null,
            'responsible' => $f['responsible'] ?? null,
            'sound_tech' => $f['sound_tech'] ?? null,
            'room_setup' => $f['room_setup'] ?? null,
            'entry' => $f['entry'] ?? null,
            'flyer' => $f['flyer'] ?? null,
            'expected_attendance' => $f['expected_attendance'] ?? null,
            'contact_info' => $f['contact_info'] ?? null,
            'description' => $f['description'] ?? null,
            'to_confirm' => (bool) ($f['to_confirm'] ?? false),
        ];
    }

    private function cambios(Event $ev, array $f): bool
    {
        $actual = [
            'time' => $ev->time ? substr((string) $ev->time, 0, 5) : null,
            'time_slot' => $ev->time_slot, 'tipo' => $ev->category?->name, 'responsible' => $ev->responsible,
            'sound_tech' => $ev->sound_tech, 'room_setup' => $ev->room_setup, 'entry' => $ev->entry, 'flyer' => $ev->flyer,
            'expected_attendance' => $ev->expected_attendance, 'contact_info' => $ev->contact_info,
            'description' => $ev->description, 'to_confirm' => (bool) $ev->to_confirm,
        ];
        foreach (self::CAMPOS as $c) {
            $a = $actual[$c];
            $b = $f[$c] ?? null;
            if ($c === 'tipo' ? self::plano((string) $a) !== self::plano((string) $b) : (string) $a !== (string) $b) {
                return true;
            }
        }

        return false;
    }

    /** @return Collection<string, Event> clave día+nombre => evento (los cancelados también, para no duplicarlos). */
    private function existentes(int $org, array $fechas): Collection
    {
        if ($fechas === []) {
            return collect();
        }

        return Event::query()->with('category')->where('restaurant_id', $org)
            ->whereDate('date', '>=', min($fechas))->whereDate('date', '<=', max($fechas))->get()
            ->keyBy(fn (Event $e) => self::clave($e->date->toDateString(), $e->name));
    }

    private function hojaDelMes(Worksheet $hoja, CarbonImmutable $inicio, Collection $eventos): void
    {
        $cols = config('agenda_planilla.columnas');
        $hoja->fromArray($cols, null, 'A1');
        $ultima = chr(ord('A') + count($cols) - 1);
        $hoja->getStyle("A1:{$ultima}1")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $hoja->getStyle("A1:{$ultima}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1F4E5F');
        $hoja->freezePane('A2');

        $r = 2;
        $dias = config('agenda_planilla.dias');
        for ($d = $inicio; $d->month === $inicio->month; $d = $d->addDay()) {
            $delDia = $eventos->get($d->toDateString(), collect())->values();
            if ($delDia->isEmpty()) {
                $hoja->fromArray([$dias[$d->dayOfWeekIso], $d->day, 'LIBRE'], null, "A{$r}");
                $hoja->getStyle("C{$r}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9EAD3');
                $r++;

                continue;
            }
            foreach ($delDia as $i => $e) {
                $hoja->fromArray([
                    $i === 0 ? $dias[$d->dayOfWeekIso] : null,
                    $i === 0 ? $d->day : null,
                    $e->to_confirm ? 'A CONFIRMAR' : 'COMPLETO',
                    $e->time ? substr((string) $e->time, 0, 5).' hs' : null,
                    $e->name,
                    $e->category?->name,
                    $e->time_slot ?: self::franjaDeHora($e->time ? substr((string) $e->time, 0, 5) : null),
                    $e->responsible, $e->sound_tech, $e->room_setup, $e->entry, $e->flyer,
                    $e->expected_attendance, $e->contact_info, $e->description,
                ], null, "A{$r}");
                $hoja->getStyle("C{$r}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($e->to_confirm ? 'FFF2CC' : 'F4CCCC');
                $r++;
            }
        }
        $fin = $r - 1;

        $listas = ['C' => 'disponibilidad', 'F' => 'tipos', 'G' => 'franjas', 'I' => 'sonidistas', 'J' => 'salones'];
        foreach ($listas as $col => $clave) {
            $v = new DataValidation;
            $v->setType(DataValidation::TYPE_LIST)->setErrorStyle(DataValidation::STYLE_INFORMATION)
                ->setAllowBlank(true)->setShowDropDown(true)->setShowErrorMessage(false)
                ->setFormula1('"'.implode(',', config("agenda_planilla.{$clave}")).'"');
            $hoja->setDataValidation("{$col}2:{$col}".max($fin, 2), $v);
        }
        foreach (['A' => 12, 'B' => 7, 'C' => 15, 'D' => 9, 'E' => 34, 'F' => 20, 'G' => 14, 'H' => 16, 'I' => 14, 'J' => 17,
            'K' => 12, 'L' => 12, 'M' => 12, 'N' => 24, 'O' => 40] as $c => $w) {
            $hoja->getColumnDimension($c)->setWidth($w);
        }
    }

    /** @return array<string, string> encabezado normalizado => letra de columna */
    private function columnas(Worksheet $hoja): array
    {
        $buscadas = [];
        foreach (config('agenda_planilla.columnas') as $c) {
            $buscadas[self::plano($c)] = $c;
        }
        $res = [];
        foreach ($hoja->getRowIterator(1, 1)->current()->getCellIterator() as $celda) {
            $titulo = self::plano((string) $celda->getValue());
            if (isset($buscadas[$titulo])) {
                $res[$buscadas[$titulo]] = $celda->getColumn();
            }
        }

        return $res;
    }

    /**
     * Año (entre el elegido y sus vecinos) en el que coinciden los nombres de día con las fechas de la hoja.
     * Sin columna DÍA, el elegido; si ninguno coincide, null.
     *
     * @param  array<string, string>  $col
     */
    private function anioDeLaHoja(Worksheet $hoja, array $col, int $mes, int $anio): ?int
    {
        if (! isset($col['DÍA'])) {
            return $anio;
        }
        $nombres = array_flip(array_map([self::class, 'plano'], config('agenda_planilla.dias')));
        $pares = [];
        for ($r = 2; $r <= $hoja->getHighestRow(); $r++) {
            $dia = $this->diaDelMes(trim((string) $hoja->getCell($col['FECHA'].$r)->getFormattedValue()));
            $iso = $nombres[self::plano((string) $hoja->getCell($col['DÍA'].$r)->getFormattedValue())] ?? null;
            if ($dia !== null && $iso !== null) {
                $pares[] = [$dia, $iso];
            }
        }
        if ($pares === []) {
            return $anio;
        }

        $mejor = null;
        $aciertos = 0;
        foreach ([$anio, $anio + 1, $anio - 1] as $candidato) {
            $n = count(array_filter($pares, fn ($p) => checkdate($mes, $p[0], $candidato)
                && CarbonImmutable::create($candidato, $mes, $p[0])->dayOfWeekIso === $p[1]));
            if ($n > $aciertos) {
                [$mejor, $aciertos] = [$candidato, $n];
            }
        }

        // Mayoría: alguna fila mal escrita no cambia el año.
        return $aciertos * 2 > count($pares) ? $mejor : null;
    }

    private function diaDelMes(string $fecha): ?int
    {
        if (preg_match('/^\d{1,2}$/', $fecha)) {
            return (int) $fecha;
        }
        // Fecha completa (dd/mm o dd/mm/aaaa): se toma el día.
        if (preg_match('/^(\d{1,2})[\/\-.]\d{1,2}/', $fecha, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    private static function clave(string $fecha, string $nombre): string
    {
        return $fecha.'|'.self::plano($nombre);
    }

    /** Mayúsculas, sin tildes y sin espacios de más. */
    private static function plano(string $t): string
    {
        return preg_replace('/\s+/', ' ', mb_strtoupper(trim(Str::ascii($t))));
    }
}
