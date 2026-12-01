<?php

namespace App\Console\Commands;

use App\Models\Restaurant;
use App\Services\Respaldo\PuestaACeroRestaurante as Servicio;
use Illuminate\Console\Command;

class PuestaACeroRestaurante extends Command
{
    protected $signature = 'restaurante:puesta-a-cero
        {restaurant : ID del restaurante}
        {--ejecutar : Borra y pone en cero. Sin este flag solo muestra el alcance}
        {--sin-respaldo : No generar el respaldo Excel antes (no recomendado)}
        {--force : No pedir confirmación interactiva}';

    protected $description = 'Puesta a cero general de un restaurante (ventas, caja, mesas, distribución y stock). Hace respaldo antes.';

    public function handle(Servicio $servicio): int
    {
        $restaurant = Restaurant::query()->find($this->argument('restaurant'));
        if (! $restaurant) {
            $this->error('No existe el restaurante '.$this->argument('restaurant'));

            return self::FAILURE;
        }

        $plan = $servicio->plan($restaurant->id);
        $this->info("Restaurante {$restaurant->id}: {$restaurant->name}");
        $this->table(['Tabla', 'Filas a borrar'], collect($plan['borrar'])->map(fn ($n, $t) => [$t, $n])->values()->all());
        $this->table(['Tabla', 'Filas a poner en 0'], collect($plan['cero'])->map(fn ($n, $t) => [$t, $n])->values()->all());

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

        $servicio->ejecutar($restaurant->id);
        $this->info('Puesta a cero terminada.');

        return self::SUCCESS;
    }
}
