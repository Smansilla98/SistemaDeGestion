<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Antes de arrancar la cola: un aviso de hace horas o meses ya no sirve y molesta a personas reales.
 * No borra nada: lo viejo pasa a failed_jobs y se puede reenviar con `queue:retry`.
 */
class ApartarColaVieja extends Command
{
    public const MOTIVO = 'Apartado por viejo: no se envió.';

    protected $signature = 'cola:apartar-viejos {--minutos=60 : Desde qué antigüedad se aparta} {--cola=default : Cola a revisar} {--simular : Sólo mostrar}';

    protected $description = 'Muestra lo pendiente de la cola y aparta lo viejo sin enviarlo ni borrarlo';

    public function handle(): int
    {
        $corte = now()->subMinutes(max(1, (int) $this->option('minutos')))->getTimestamp();
        $cola = (string) $this->option('cola');

        $resumen = [];
        foreach (DB::table('jobs')->select(['id', 'queue', 'payload', 'available_at'])->orderBy('id')->lazy(200) as $job) {
            $tipo = $job->queue.' · '.class_basename((string) (json_decode($job->payload, true)['displayName'] ?? 'desconocido'));
            $r = $resumen[$tipo] ?? ['total' => 0, 'viejos' => 0, 'desde' => $job->available_at];
            $resumen[$tipo] = [
                'total' => $r['total'] + 1,
                'viejos' => $r['viejos'] + ($job->available_at < $corte ? 1 : 0),
                'desde' => min($r['desde'], $job->available_at),
            ];
        }
        if ($resumen === []) {
            $this->info('Cola vacía: no había nada pendiente.');

            return self::SUCCESS;
        }
        foreach ($resumen as $tipo => $r) {
            $this->line(sprintf('Pendientes %s: %d (%d viejos), el más antiguo del %s', $tipo, $r['total'], $r['viejos'],
                now()->setTimestamp((int) $r['desde'])->format('d/m/Y H:i')));
        }
        if ($this->option('simular')) {
            return self::SUCCESS;
        }

        $apartados = 0;
        do {
            $n = DB::transaction(function () use ($corte, $cola) {
                $jobs = DB::table('jobs')->where('queue', $cola)->where('available_at', '<', $corte)
                    ->orderBy('id')->limit(200)->lockForUpdate()->get();
                DB::table('failed_jobs')->insert($jobs->map(fn ($j) => [
                    'uuid' => (string) Str::uuid(), 'connection' => (string) config('queue.default'), 'queue' => $j->queue,
                    'payload' => $j->payload, 'exception' => self::MOTIVO, 'failed_at' => now(),
                ])->all());

                return DB::table('jobs')->whereIn('id', $jobs->pluck('id'))->delete();
            });
            $apartados += $n;
        } while ($n > 0);
        $this->info("Apartados sin enviar en «{$cola}»: {$apartados} (quedan en failed_jobs).");

        return self::SUCCESS;
    }
}
