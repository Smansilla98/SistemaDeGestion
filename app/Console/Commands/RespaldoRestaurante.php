<?php

namespace App\Console\Commands;

use App\Exports\RespaldoRestauranteExport;
use App\Models\Restaurant;
use Illuminate\Console\Command;
use Maatwebsite\Excel\Facades\Excel;

class RespaldoRestaurante extends Command
{
    protected $signature = 'restaurante:respaldo {restaurant : ID del restaurante} {--carpeta=respaldos : Carpeta dentro de storage/app}';

    protected $description = 'Exporta a Excel todos los datos de un restaurante (una hoja por tabla).';

    public function handle(): int
    {
        $restaurant = Restaurant::query()->find($this->argument('restaurant'));
        if (! $restaurant) {
            $this->error('No existe el restaurante '.$this->argument('restaurant'));

            return self::FAILURE;
        }

        $ruta = trim($this->option('carpeta'), '/').'/restaurante-'.$restaurant->id.'-'.now()->format('Y-m-d-His').'.xlsx';

        Excel::store(new RespaldoRestauranteExport($restaurant->id), $ruta, 'local');

        $this->info('Respaldo guardado en storage/app/'.$ruta);

        return self::SUCCESS;
    }
}
