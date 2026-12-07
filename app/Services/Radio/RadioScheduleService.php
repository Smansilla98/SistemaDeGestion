<?php

declare(strict_types=1);

namespace App\Services\Radio;

use App\Models\RadioOperator;
use App\Models\RadioProgram;
use App\Models\RadioSlot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Horarios de Conur TV sin cruces: un operador no puede estar en dos emisiones, el estudio no puede
 * usarse mientras hay una actividad del espacio o otra emisión que lo necesite, y los operadores
 * sólo se asignan dentro de sus ventanas de disponibilidad.
 */
final class RadioScheduleService
{
    public function __construct(private RadioSpaceOccupancy $espacio, private RadioNotifier $avisos) {}

    /**
     * Motivos por los que el tramo no puede emitirse. Lista vacía = libre.
     *
     * @param  list<int>  $operadorIds
     * @param  list<array{start: CarbonImmutable, end: CarbonImmutable, operator_ids: list<int>, requires_studio: bool, label: string}>  $planificados  tramos ya propuestos en la misma corrida
     * @param  Collection|null  $bloquesEspacio  bloques del espacio ya calculados (si null se consultan)
     * @return list<string>
     */
    public function conflictos(int $restaurantId, CarbonImmutable $inicio, CarbonImmutable $fin, array $operadorIds, bool $requiereEstudio,
        ?int $ignorarSlotId = null, array $planificados = [], ?Collection $bloquesEspacio = null): array
    {
        return array_values(array_merge(
            $this->conflictosOperadores($restaurantId, $inicio, $fin, $operadorIds, $ignorarSlotId, $planificados),
            $requiereEstudio ? $this->conflictosEstudio($restaurantId, $inicio, $fin, $ignorarSlotId, $planificados, $bloquesEspacio) : [],
        ));
    }

    /** @return list<string> */
    public function conflictosOperadores(int $restaurantId, CarbonImmutable $inicio, CarbonImmutable $fin, array $operadorIds,
        ?int $ignorarSlotId = null, array $planificados = []): array
    {
        $motivos = [];
        $operadores = RadioOperator::query()->where('restaurant_id', $restaurantId)->whereIn('id', $operadorIds)
            ->with('availabilities')->get();

        foreach ($operadores as $op) {
            if (! $this->disponible($op, $inicio, $fin)) {
                $motivos[] = "{$op->name} no trabaja ese día en ese horario.";
            }
        }

        $ocupados = RadioSlot::query()->with(['operators:id,name', 'program:id,name'])
            ->where('restaurant_id', $restaurantId)->where('status', RadioSlot::PROGRAMADO)
            ->where('starts_at', '<', $fin->toDateTimeString())->where('ends_at', '>', $inicio->toDateTimeString())
            ->when($ignorarSlotId, fn ($q) => $q->where('id', '!=', $ignorarSlotId))
            ->whereHas('operators', fn ($q) => $q->whereIn('radio_operators.id', $operadorIds))
            ->get();
        foreach ($ocupados as $s) {
            $nombres = $s->operators->whereIn('id', $operadorIds)->pluck('name')->implode(', ');
            $motivos[] = "{$nombres} ya está en «{$s->program->name}» de {$s->starts_at->format('H:i')} a {$s->ends_at->format('H:i')}.";
        }

        foreach ($planificados as $p) {
            if (array_intersect($p['operator_ids'], $operadorIds) && $this->solapa($p['start'], $p['end'], $inicio, $fin)) {
                $motivos[] = "Ya quedó propuesto «{$p['label']}» con ese operador a esa hora.";
            }
        }

        return $motivos;
    }

    /** @return list<string> */
    public function conflictosEstudio(int $restaurantId, CarbonImmutable $inicio, CarbonImmutable $fin,
        ?int $ignorarSlotId = null, array $planificados = [], ?Collection $bloquesEspacio = null): array
    {
        $motivos = [];

        $emisiones = RadioSlot::query()->with('program:id,name')
            ->where('restaurant_id', $restaurantId)->where('status', RadioSlot::PROGRAMADO)->where('requires_studio', true)
            ->where('starts_at', '<', $fin->toDateTimeString())->where('ends_at', '>', $inicio->toDateTimeString())
            ->when($ignorarSlotId, fn ($q) => $q->where('id', '!=', $ignorarSlotId))
            ->get();
        foreach ($emisiones as $s) {
            $motivos[] = "El estudio está ocupado por «{$s->program->name}» de {$s->starts_at->format('H:i')} a {$s->ends_at->format('H:i')}.";
        }

        foreach ($planificados as $p) {
            if ($p['requires_studio'] && $this->solapa($p['start'], $p['end'], $inicio, $fin)) {
                $motivos[] = "El estudio ya quedó propuesto para «{$p['label']}» a esa hora.";
            }
        }

        $bloques = $bloquesEspacio ?? $this->espacio->between($restaurantId, $inicio->startOfDay(), $inicio->endOfDay());
        foreach ($bloques as $b) {
            if ($this->solapa($b['start'], $b['end'], $inicio, $fin)) {
                $motivos[] = "Choca con la actividad del espacio: {$b['label']} ({$b['start']->format('H:i')}–{$b['end']->format('H:i')}).";
            }
        }

        return $motivos;
    }

    /**
     * Propone horarios para cada programa que tiene día y hora preferidos, entre dos fechas.
     * No escribe nada: devuelve la propuesta para revisar antes de aplicarla.
     *
     * @return list<array{program: RadioProgram, start: CarbonImmutable, end: CarbonImmutable, operator_ids: list<int>, status: string, motivo: string|null}>
     */
    public function plan(int $restaurantId, CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        $programas = RadioProgram::query()->with('operators')
            ->where('restaurant_id', $restaurantId)->where('is_active', true)
            ->whereNotNull('weekday')->whereNotNull('preferred_start')
            ->orderBy('preferred_start')->get();

        $bloques = $this->espacio->between($restaurantId, $desde, $hasta);
        $planificados = [];
        $propuestas = [];

        for ($dia = $desde->startOfDay(); $dia->lte($hasta); $dia = $dia->addDay()) {
            foreach ($programas->where('weekday', $dia->dayOfWeekIso) as $programa) {
                $propuesta = $this->proponer($restaurantId, $programa, $dia, $bloques, $planificados);
                $propuestas[] = $propuesta;
                if (in_array($propuesta['status'], ['ok', 'desplazado'], true)) {
                    $planificados[] = ['start' => $propuesta['start'], 'end' => $propuesta['end'], 'operator_ids' => $propuesta['operator_ids'],
                        'requires_studio' => $programa->requires_studio, 'label' => $programa->name];
                }
            }
        }

        return $propuestas;
    }

    /** @return array{program: RadioProgram, start: CarbonImmutable, end: CarbonImmutable, operator_ids: list<int>, status: string, motivo: string|null} */
    private function proponer(int $restaurantId, RadioProgram $programa, CarbonImmutable $dia, Collection $bloques, array $planificados): array
    {
        $preferido = $dia->setTimeFromTimeString(substr((string) $programa->preferred_start, 0, 8));
        $necesarios = max(1, (int) $programa->operators_needed);

        if ($programa->operators->isEmpty()) {
            return $this->resultado($programa, $preferido, 'sin_lugar', [], 'El programa no tiene operadores asignados.');
        }

        $yaExiste = RadioSlot::query()->where('radio_program_id', $programa->id)->where('status', RadioSlot::PROGRAMADO)
            ->where('starts_at', $preferido->toDateTimeString())->exists();
        if ($yaExiste) {
            return $this->resultado($programa, $preferido, 'ya_existe', [], 'Ya está agendado en ese horario.');
        }

        $motivoPreferido = null;
        foreach ($this->candidatos($preferido) as $indice => $inicio) {
            $fin = $inicio->addMinutes((int) $programa->duration_minutes);
            if (! $fin->isSameDay($inicio)) {
                continue;
            }

            // Operadores que no tienen cruce ni fuera de su disponibilidad en este tramo.
            $libres = $programa->operators->filter(fn ($op) => $this->conflictosOperadores($restaurantId, $inicio, $fin, [$op->id], null, $planificados) === [])
                ->take($necesarios)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
            if (count($libres) < $necesarios) {
                $motivoPreferido ??= 'Faltan operadores libres en ese horario.';

                continue;
            }

            $motivos = $programa->requires_studio
                ? $this->conflictosEstudio($restaurantId, $inicio, $fin, null, $planificados, $bloques)
                : [];
            if ($motivos === []) {
                return $this->resultado($programa, $inicio, $indice === 0 ? 'ok' : 'desplazado', $libres,
                    $indice === 0 ? null : "El horario preferido ({$preferido->format('H:i')}) estaba ocupado: {$motivoPreferido}");
            }
            $motivoPreferido ??= implode(' ', $motivos);
        }

        return $this->resultado($programa, $preferido, 'sin_lugar', [], $motivoPreferido ?? 'No hay un tramo libre en la franja.');
    }

    /**
     * Crea las emisiones propuestas que todavía están libres. Vuelve a validar cada una contra la base,
     * así que nada se pisa aunque alguien haya cargado algo mientras tanto.
     *
     * @param  list<array{program: RadioProgram, start: CarbonImmutable, end: CarbonImmutable, operator_ids: list<int>, status: string, motivo: string|null}>  $propuestas
     * @return array{creadas: int, omitidas: int}
     */
    public function aplicar(int $restaurantId, array $propuestas, ?int $userId): array
    {
        $creadas = 0;
        $omitidas = 0;

        DB::transaction(function () use ($restaurantId, $propuestas, $userId, &$creadas, &$omitidas) {
            foreach ($propuestas as $p) {
                if (! in_array($p['status'], ['ok', 'desplazado'], true)) {
                    $omitidas++;

                    continue;
                }
                $programa = $p['program'];
                $motivos = $this->conflictos($restaurantId, $p['start'], $p['end'], $p['operator_ids'], $programa->requires_studio);
                if ($motivos !== []) {
                    $omitidas++;

                    continue;
                }

                $slot = RadioSlot::query()->create([
                    'restaurant_id' => $restaurantId, 'radio_program_id' => $programa->id,
                    'starts_at' => $p['start'], 'ends_at' => $p['end'], 'requires_studio' => $programa->requires_studio,
                    'status' => RadioSlot::PROGRAMADO, 'created_by' => $userId,
                    'triggers' => $this->avisos->normalizarDisparadores([], $restaurantId),
                ]);
                $slot->operators()->sync($p['operator_ids']);
                $this->avisos->asignacion($slot);
                $creadas++;
            }
        });

        return ['creadas' => $creadas, 'omitidas' => $omitidas];
    }

    /**
     * Preferido primero, después los horarios de la franja más cercanos a él (antes y después), así
     * un corrimiento es mínimo.
     *
     * @return list<CarbonImmutable>
     */
    private function candidatos(CarbonImmutable $preferido): array
    {
        $desde = $preferido->startOfDay()->setTimeFromTimeString((string) config('radio.ventana.desde'));
        $hasta = $preferido->startOfDay()->setTimeFromTimeString((string) config('radio.ventana.hasta'));
        $paso = max(5, (int) config('radio.paso_minutos'));

        $grilla = [];
        for ($t = $desde; $t->lte($hasta); $t = $t->addMinutes($paso)) {
            $grilla[] = $t;
        }

        $grilla = array_values(array_filter($grilla, fn (CarbonImmutable $t) => ! $t->equalTo($preferido)));
        usort($grilla, fn (CarbonImmutable $a, CarbonImmutable $b) => abs($a->diffInMinutes($preferido, false)) <=> abs($b->diffInMinutes($preferido, false))
            ?: $a->timestamp <=> $b->timestamp);

        return [$preferido, ...$grilla];
    }

    /** @return array{program: RadioProgram, start: CarbonImmutable, end: CarbonImmutable, operator_ids: list<int>, status: string, motivo: string|null} */
    private function resultado(RadioProgram $programa, CarbonImmutable $inicio, string $estado, array $operadores, ?string $motivo): array
    {
        return ['program' => $programa, 'start' => $inicio, 'end' => $inicio->addMinutes((int) $programa->duration_minutes),
            'operator_ids' => $operadores, 'status' => $estado, 'motivo' => $motivo];
    }

    private function disponible(RadioOperator $op, CarbonImmutable $inicio, CarbonImmutable $fin): bool
    {
        if ($op->availabilities->isEmpty()) {
            return true; // sin ventanas cargadas = disponible siempre
        }
        $dia = $inicio->dayOfWeekIso;
        $ini = $inicio->format('H:i:s');
        $end = $fin->format('H:i:s');

        return $op->availabilities->contains(fn ($v) => (int) $v->weekday === $dia
            && substr((string) $v->starts_at, 0, 8) <= $ini && substr((string) $v->ends_at, 0, 8) >= $end);
    }

    private function solapa(CarbonImmutable $a1, CarbonImmutable $a2, CarbonImmutable $b1, CarbonImmutable $b2): bool
    {
        return $a1->lt($b2) && $b1->lt($a2);
    }
}
