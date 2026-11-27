<?php

namespace App\Services\Finance;

use App\Models\FixedExpense;
use App\Models\MarketProduct;
use App\Models\Workshop;
use App\Models\WorkshopEnrollment;
use App\Services\Community\WorkshopService;
use Carbon\Carbon;

/**
 * Cuánto le queda al espacio por cada taller.
 *
 * Reglas (acordadas con la dirección):
 * - Ingreso bruto = arancel mensual por alumno × alumnos activos.
 * - La parte del docente se calcula sobre el bruto (porcentaje de la regla de reparto).
 * - Los costos fijos del espacio (gastos fijos activos, mensualizados) se reparten entre los talleres
 *   según horas dictadas por semana: más horas, más parte.
 * - Neto del espacio = bruto − parte docente − costos fijos asignados.
 */
class RentabilidadTallerService
{
    /** 52 semanas / 12 meses: pasa de semanas a meses y al revés. */
    public const SEMANAS_POR_MES = 4.33;

    /** Parte del reparto que es del docente (por nombre de la parte). */
    private const PATRON_DOCENTE = '/profe|docente|tallerista|maestr|instructor/iu';

    /** Colores de respaldo cuando la categoría del taller no tiene color. */
    private const PALETA = ['#2BA8E0', '#F26A1B', '#3DAE49', '#8A5A2B', '#5B2A86', '#C8202B', '#1D3E8A', '#B5452A', '#56BF61', '#E0A800'];

    /**
     * @return array{
     *     talleres: list<array<string, mixed>>,
     *     bloques: list<array<string, mixed>>,
     *     totales: array<string, mixed>,
     *     costos_fijos_mes: int,
     *     stock_espacio_bajo_minimo: int
     * }
     */
    public function calcular(int $restaurantId, ?Carbon $hoy = null): array
    {
        $hoy ??= today();

        $talleres = Workshop::query()
            ->where('restaurant_id', $restaurantId)
            ->whereIn('status', WorkshopService::ACTIVE_STATUSES)
            ->with(['schedules', 'distributionRule', 'category', 'teacher'])
            ->withCount(['enrollments as alumnos' => fn ($q) => $q->where('status', WorkshopEnrollment::ACTIVA)])
            ->orderBy('name')
            ->get();

        $costosFijosCents = $this->costosFijosMensualesCents($restaurantId, $hoy);
        $horasTotales = $talleres->sum(fn (Workshop $w) => $this->horasSemana($w));

        $filas = [];
        $bloques = [];
        foreach ($talleres->values() as $indice => $taller) {
            $horas = $this->horasSemana($taller);
            $reparto = $this->porcentajeDocente($taller);
            $fijosAsignados = $horasTotales > 0 ? (int) round($costosFijosCents * $horas / $horasTotales) : 0;
            $color = $taller->category?->color ?: self::PALETA[$indice % count(self::PALETA)];

            $filas[] = $this->fila($taller, $horas, $reparto, $fijosAsignados, $color);

            foreach ($taller->schedules as $h) {
                $bloques[] = [
                    'workshop_id' => $taller->id,
                    'nombre' => $taller->name,
                    'color' => $color,
                    'weekday' => (int) $h->weekday,
                    'inicio' => substr((string) $h->start_time, 0, 5),
                    'fin' => substr((string) $h->end_time, 0, 5),
                    'neto_mes' => $filas[array_key_last($filas)]['neto_mes_cents'],
                ];
            }
        }

        $totales = $this->totales($filas);

        return [
            'talleres' => $filas,
            'bloques' => $bloques,
            'totales' => $totales,
            'costos_fijos_mes' => $costosFijosCents,
            'stock_espacio_bajo_minimo' => $this->stockEspacioBajoMinimo($restaurantId),
        ];
    }

    /** Horas por semana que ocupa el taller (suma de sus horarios). */
    public function horasSemana(Workshop $taller): float
    {
        return round($taller->schedules->sum(function ($h) {
            $inicio = Carbon::createFromFormat('H:i', substr((string) $h->start_time, 0, 5));
            $fin = Carbon::createFromFormat('H:i', substr((string) $h->end_time, 0, 5));

            return max(0, $inicio->diffInMinutes($fin, false)) / 60;
        }), 2);
    }

    /**
     * Porcentaje del reparto que es del docente. Sin regla o sin parte de docente devuelve null,
     * y el cálculo asume que el espacio se queda con todo (se marca en la fila).
     */
    public function porcentajeDocente(Workshop $taller): ?float
    {
        $partes = collect($taller->distributionRule?->parties ?? []);
        $docente = $partes->filter(fn ($p) => preg_match(self::PATRON_DOCENTE, (string) ($p['label'] ?? '')))->sum('percent');

        return $partes->isEmpty() || $docente <= 0 ? null : (float) $docente;
    }

    /** Gastos fijos activos del tipo gasto, mensualizados, en centavos. */
    public function costosFijosMensualesCents(int $restaurantId, Carbon $hoy): int
    {
        return (int) round(FixedExpense::query()
            ->where('restaurant_id', $restaurantId)
            ->where('is_active', true)
            ->where('type', FixedExpense::TYPE_GASTO)
            ->whereDate('start_date', '<=', $hoy)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $hoy))
            ->get()
            ->sum(fn (FixedExpense $g) => $g->getMonthlyEquivalent()) * 100);
    }

    public function stockEspacioBajoMinimo(int $restaurantId): int
    {
        return MarketProduct::query()
            ->where('restaurant_id', $restaurantId)
            ->whereNull('entrepreneur_id')
            ->whereNotNull('min_stock')
            ->whereColumn('stock_quantity', '<=', 'min_stock')
            ->count();
    }

    /** @return array<string, mixed> */
    private function fila(Workshop $taller, float $horas, ?float $reparto, int $fijosAsignados, string $color): array
    {
        $fee = (int) $taller->fee_cents;
        $alumnos = (int) $taller->alumnos;
        $minimo = $taller->min_students;

        $calc = fn (int $n) => $this->netoMes($fee, $n, $reparto, $fijosAsignados);
        $bruto = $fee * $alumnos;
        $docente = $reparto === null ? 0 : (int) round($bruto * $reparto / 100);
        $neto = $calc($alumnos);

        $porAlumnoEspacio = $reparto === null ? $fee : $fee * (100 - $reparto) / 100;
        $equilibrio = $porAlumnoEspacio > 0 ? (int) ceil($fijosAsignados / $porAlumnoEspacio) : null;

        $estado = match (true) {
            $minimo !== null && $alumnos < $minimo => 'bajo_minimo',
            $neto < 0 => 'pierde',
            default => 'ok',
        };

        return [
            'id' => $taller->id,
            'nombre' => $taller->name,
            'color' => $color,
            'categoria' => $taller->category?->name,
            'docente' => $taller->teacher?->name,
            'horas_semana' => $horas,
            'arancel_cents' => $fee,
            'alumnos' => $alumnos,
            'cupo' => $taller->capacity,
            'minimo' => $minimo,
            'sin_reparto' => $reparto === null,
            'porcentaje_docente' => $reparto,
            'bruto_mes_cents' => $bruto,
            'docente_mes_cents' => $docente,
            'fijos_asignados_cents' => $fijosAsignados,
            'neto_mes_cents' => $neto,
            'neto_semana_cents' => (int) round($neto / self::SEMANAS_POR_MES),
            'neto_hora_cents' => $horas > 0 ? (int) round($neto / ($horas * self::SEMANAS_POR_MES)) : null,
            'equilibrio_alumnos' => $equilibrio,
            'neto_en_cupo_cents' => $taller->capacity ? $calc((int) $taller->capacity) : null,
            'estado' => $estado,
        ];
    }

    /** Neto mensual del espacio con N alumnos. */
    private function netoMes(int $fee, int $alumnos, ?float $reparto, int $fijos): int
    {
        $bruto = $fee * $alumnos;
        $docente = $reparto === null ? 0 : (int) round($bruto * $reparto / 100);

        return $bruto - $docente - $fijos;
    }

    /** @param  list<array<string, mixed>>  $filas */
    private function totales(array $filas): array
    {
        return [
            'bruto_mes_cents' => array_sum(array_column($filas, 'bruto_mes_cents')),
            'docente_mes_cents' => array_sum(array_column($filas, 'docente_mes_cents')),
            'fijos_asignados_cents' => array_sum(array_column($filas, 'fijos_asignados_cents')),
            'neto_mes_cents' => array_sum(array_column($filas, 'neto_mes_cents')),
            'neto_semana_cents' => (int) round(array_sum(array_column($filas, 'neto_mes_cents')) / self::SEMANAS_POR_MES),
            'alumnos' => array_sum(array_column($filas, 'alumnos')),
            'talleres' => count($filas),
            'bajo_minimo' => count(array_filter($filas, fn ($f) => $f['estado'] === 'bajo_minimo')),
            'pierden' => count(array_filter($filas, fn ($f) => $f['estado'] === 'pierde')),
        ];
    }
}
