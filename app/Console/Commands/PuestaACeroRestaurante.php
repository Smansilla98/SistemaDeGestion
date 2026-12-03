<?php

namespace App\Console\Commands;

use App\Models\Restaurant;
use App\Services\Respaldo\PuestaACeroRestaurante as Servicio;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PuestaACeroRestaurante extends Command
{
    protected $signature = 'restaurante:puesta-a-cero
        {restaurant : ID del restaurante}
        {--ejecutar : Borra y pone en cero. Sin este flag solo muestra el alcance}
        {--conservar-abm : Punto de partida intermedio: conserva mesas, sectores y barras (solo las libera)}
        {--sin-respaldo : No generar el respaldo Excel antes (no recomendado)}
        {--force : No pedir confirmación interactiva}
        {--una-vez : No ejecutar si este restaurante ya tuvo una puesta a cero (para el arranque automático)}';

    protected $description = 'Puesta a cero de un restaurante (ventas, caja, compras y stock). Con --conservar-abm conserva mesas y sectores. Hace respaldo antes.';

    public function handle(Servicio $servicio): int
    {
        $restaurant = Restaurant::query()->find($this->argument('restaurant'));
        if (! $restaurant) {
            $this->error('No existe el restaurante '.$this->argument('restaurant'));

            return self::FAILURE;
        }

        if ($this->option('una-vez') && DB::table('puesta_a_cero_ejecuciones')->where('restaurant_id', $restaurant->id)->exists()) {
            $this->warn("El restaurante {$restaurant->id} ya tuvo una puesta a cero. No se ejecuta de nuevo (--una-vez).");

            return self::SUCCESS;
        }

        $conservarAbm = (bool) $this->option('conservar-abm');
        $plan = $servicio->plan($restaurant->id, $conservarAbm);
        $this->info("Restaurante {$restaurant->id}: {$restaurant->name}".($conservarAbm ? ' (punto de partida intermedio: ABM conservados)' : ''));
        $this->table(['Tabla', 'Filas a borrar'], collect($plan['borrar'])->map(fn ($n, $t) => [$t, $n])->values()->all());
        $this->table(['Tabla', 'Filas a poner en 0'], collect($plan['cero'])->map(fn ($n, $t) => [$t, $n])->values()->all());
        if ($plan['liberar'] !== []) {
            $this->table(['Tabla', 'Filas a liberar (estado libre)'], collect($plan['liberar'])->map(fn ($n, $t) => [$t, $n])->values()->all());
        }

        if (! $this->option('ejecutar')) {
            $this->warn('Simulación: no se borró nada. Para ejecutar: --ejecutar');

            return self::SUCCESS;
        }

        if (! $this->option('sin-respaldo')) {
            // El respaldo se guarda antes de borrar: si no se pudo generar, no se borra nada.
            if ($this->call('restaurante:respaldo', ['restaurant' => $restaurant->id]) !== self::SUCCESS) {
                $this->error('No se pudo generar el respaldo. No se borró nada.');

                return self::FAILURE;
            }
        }

        if (! $this->option('force') && ! $this->confirm('¿Borrar estos datos de forma definitiva?', false)) {
            $this->warn('Cancelado.');

            return self::SUCCESS;
        }

        $servicio->ejecutar($restaurant->id, $conservarAbm);
        DB::table('puesta_a_cero_ejecuciones')->insert([
            'restaurant_id' => $restaurant->id,
            'plan' => json_encode($plan),
            'ejecutada_at' => now(),
        ]);
        $this->info('Puesta a cero terminada.');

        return self::SUCCESS;
    }
}
