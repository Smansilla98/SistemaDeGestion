<?php

declare(strict_types=1);

namespace App\Services\Radio;

use App\Models\Event;
use App\Models\EventStage;
use App\Models\RecurringActivity;
use App\Models\WorkshopSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Bloques de tiempo que ya ocupa el espacio: clases, eventos, etapas y actividades recurrentes.
 * Lee cada módulo (no guarda nada propio), igual que la agenda.
 */
final class RadioSpaceOccupancy
{
    /**
     * @return Collection<int, array{start: CarbonImmutable, end: CarbonImmutable, label: string}>
     */
    public function between(int $restaurantId, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $bloques = collect();
        $desde = $from->toDateString();
        $hasta = $to->toDateString();

        foreach (WorkshopSession::query()->with('workshop')
            ->whereHas('workshop', fn ($q) => $q->where('restaurant_id', $restaurantId))
            ->whereBetween('date', [$desde, $hasta])
            ->where('status', '!=', WorkshopSession::CANCELADA)
            ->get() as $s) {
            $fecha = $s->date->toDateString();
            $bloques->push([
                'start' => CarbonImmutable::parse("{$fecha} ".substr((string) $s->start_time, 0, 8)),
                'end' => CarbonImmutable::parse("{$fecha} ".substr((string) $s->end_time, 0, 8)),
                'label' => 'Clase: '.$s->workshop->name,
            ]);
        }

        foreach (Event::query()->where('restaurant_id', $restaurantId)
            ->whereBetween('date', [$desde, $hasta])
            ->where('status', '!=', Event::STATUS_CANCELADO)
            ->get() as $e) {
            $fecha = $e->date->toDateString();
            $inicio = $e->time ? CarbonImmutable::parse("{$fecha} ".substr((string) $e->time, 0, 8)) : CarbonImmutable::parse($fecha.' 00:00:00');
            $fin = $e->time
                ? $inicio->addMinutes((int) config('radio.duracion_evento_minutos'))
                : $inicio->addDay();
            $bloques->push(['start' => $inicio, 'end' => $fin, 'label' => 'Evento: '.$e->name]);
        }

        foreach (EventStage::query()->with('event')
            ->whereHas('event', fn ($q) => $q->where('restaurant_id', $restaurantId))
            ->whereBetween('starts_at', [$from->startOfDay(), $to->endOfDay()])
            ->get() as $st) {
            $inicio = CarbonImmutable::parse($st->starts_at);
            $bloques->push([
                'start' => $inicio,
                'end' => $inicio->addMinutes((int) config('radio.duracion_etapa_minutos')),
                'label' => "Etapa: {$st->event->name} · {$st->name}",
            ]);
        }

        foreach (RecurringActivity::query()->where('restaurant_id', $restaurantId)->where('is_active', true)->get() as $ra) {
            foreach ($ra->getInstancesForDateRange($desde, $hasta) as $inst) {
                if (empty($inst['time']) || empty($ra->end_time)) {
                    continue; // sin horario no ocupa un tramo concreto
                }
                $bloques->push([
                    'start' => CarbonImmutable::parse($inst['date'].' '.substr((string) $inst['time'], 0, 8)),
                    'end' => CarbonImmutable::parse($inst['date'].' '.substr((string) $ra->end_time, 0, 8)),
                    'label' => 'Actividad: '.$ra->name,
                ]);
            }
        }

        return $bloques->values();
    }
}
