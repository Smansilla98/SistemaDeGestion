<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Models\Workshop;
use App\Models\WorkshopEnrollment;
use Carbon\CarbonImmutable;

/**
 * Qué cuotas le corresponden a cada persona inscripta.
 *
 * - UNICO: un solo pago por todo el taller.
 * - MENSUAL: una cuota por mes desde que se anotó hasta hoy o hasta que termina el taller. Los meses
 *   se cuentan desde la fecha de inicio (sin fecha de inicio, por mes calendario).
 * - Un cambio de arancel vale para las cuotas que empiezan desde ese día: las anteriores no cambian.
 */
final class CuotasTaller
{
    /**
     * Importe de cada cuota que ya corresponde pagar, de la más vieja a la más nueva.
     *
     * @return list<int>
     */
    public static function vencidas(Workshop $taller, WorkshopEnrollment $inscripcion, ?CarbonImmutable $hoy = null): array
    {
        $hoy = ($hoy ?? CarbonImmutable::now())->startOfDay();
        if ((int) $taller->fee_cents <= 0) {
            return [];
        }
        $anotado = CarbonImmutable::parse($inscripcion->enrolled_at ?? $inscripcion->created_at ?? $hoy)->startOfDay();
        if ($taller->fee_type === Workshop::PAGO_UNICO) {
            return [self::arancelEn($taller, $anotado)];
        }

        $inicio = $taller->starts_on !== null ? CarbonImmutable::parse($taller->starts_on)->startOfDay() : $anotado->startOfMonth();
        $desde = $taller->billing_from !== null ? CarbonImmutable::parse($taller->billing_from)->startOfDay() : null;
        $hasta = self::ultimoDia($taller, $inscripcion, $hoy);

        $mes = 0;
        while ($inicio->addMonthsNoOverflow($mes + 1)->lessThanOrEqualTo($anotado)) {
            $mes++;
        }

        // La primera cuota se paga al anotarse, aunque el taller todavía no haya empezado.
        $cuotas = [];
        $primera = $inicio->addMonthsNoOverflow($mes);
        for ($cuota = $primera; $cuota->lessThanOrEqualTo($hasta) || ($cuota->equalTo($primera) && $primera->greaterThan($hoy)); $cuota = $inicio->addMonthsNoOverflow(++$mes)) {
            if ($desde === null || $cuota->greaterThanOrEqualTo($desde)) {
                $cuotas[] = self::arancelEn($taller, $cuota);
            }
        }

        return $cuotas;
    }

    /** Arancel que regía en una fecha. */
    public static function arancelEn(Workshop $taller, CarbonImmutable $fecha): int
    {
        foreach ($taller->fee_history ?? [] as $anterior) {
            if ($fecha->toDateString() < $anterior['until']) {
                return (int) $anterior['fee_cents'];
            }
        }

        return (int) $taller->fee_cents;
    }

    /** Hasta cuándo corren las cuotas: hoy, el fin o cierre del taller, o el día en que la persona terminó. */
    private static function ultimoDia(Workshop $taller, WorkshopEnrollment $inscripcion, CarbonImmutable $hoy): CarbonImmutable
    {
        $topes = [$hoy];
        foreach ([$taller->ends_on, $taller->closed_on] as $fin) {
            if ($fin !== null) {
                $topes[] = CarbonImmutable::parse($fin)->startOfDay();
            }
        }
        if ($inscripcion->status === WorkshopEnrollment::FINALIZADA) {
            $topes[] = CarbonImmutable::parse($inscripcion->cancelled_at ?? $inscripcion->updated_at ?? $hoy)->startOfDay();
        }

        return min($topes);
    }
}
