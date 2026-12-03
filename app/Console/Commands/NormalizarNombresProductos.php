<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Support\NombreProducto;
use Illuminate\Console\Command;

/**
 * Pasa a formato prolijo los nombres de productos e insumos que ya existen.
 * Sin --ejecutar solo muestra los cambios. No fusiona duplicados: los lista para revisarlos.
 */
class NormalizarNombresProductos extends Command
{
    protected $signature = 'productos:normalizar-nombres {--restaurant= : ID de restaurante (por defecto, todos)} {--ejecutar : Aplicar los cambios}';

    protected $description = 'Normaliza el formato de nombres de productos (Title Case, conectores en minúscula)';

    public function handle(): int
    {
        $consulta = Product::query()->withoutGlobalScopes()->orderBy('id');
        if ($this->option('restaurant')) {
            $consulta->where('restaurant_id', (int) $this->option('restaurant'));
        }

        $cambios = [];
        $productos = $consulta->get(['id', 'restaurant_id', 'type', 'name']);

        foreach ($productos as $producto) {
            $nuevo = NombreProducto::normalizar($producto->name);
            if ($nuevo !== $producto->name) {
                $cambios[] = [$producto, $nuevo];
            }
        }

        $this->info(count($cambios).' de '.$productos->count().' nombres cambian.');
        $this->table(
            ['ID', 'Restaurante', 'Tipo', 'Actual', 'Nuevo'],
            array_map(fn (array $c) => [$c[0]->id, $c[0]->restaurant_id, $c[0]->type, $c[0]->name, $c[1]], $cambios),
        );

        // Dos productos que quedarían con el mismo nombre: se avisa, no se tocan.
        $nuevos = collect($cambios)->mapWithKeys(fn (array $c) => [$c[0]->id => $c[1]]);
        $duplicados = $productos
            ->groupBy(fn (Product $p) => $p->restaurant_id.'|'.$p->type.'|'.NombreProducto::clave($nuevos[$p->id] ?? $p->name))
            ->filter(fn ($grupo) => $grupo->count() > 1);

        foreach ($duplicados as $grupo) {
            $this->warn('Posible duplicado (revisar a mano): '.$grupo->pluck('name')->implode(' | ').' (IDs '.$grupo->pluck('id')->implode(', ').')');
        }

        if (! $this->option('ejecutar')) {
            $this->comment('Simulación: no se cambió nada. Repetí con --ejecutar para aplicar.');

            return self::SUCCESS;
        }

        foreach ($cambios as [$producto, $nuevo]) {
            // El mutator vuelve a normalizar al guardar: el resultado es el mismo.
            $producto->name = $nuevo;
            $producto->save();
        }

        $this->info('Listo: '.count($cambios).' nombres actualizados.');

        return self::SUCCESS;
    }
}
