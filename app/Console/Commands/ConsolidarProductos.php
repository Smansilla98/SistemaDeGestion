<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\ProductoConsolidador;
use Illuminate\Console\Command;

/**
 * Une productos parecidos en uno con variantes (sabores). Sin --ejecutar solo muestra el plan.
 */
class ConsolidarProductos extends Command
{
    protected $signature = 'productos:consolidar
        {restaurant : ID del restaurante}
        {--base= : Nombre del producto único (ej. "Pizza")}
        {--ids=* : IDs de los productos a unir}
        {--sabor=* : Sabor de un producto, formato ID:Nombre (ej. 12:Muzzarella). Repetir para unir dos productos en un sabor}
        {--ejecutar : Aplica el cambio. Sin este flag solo muestra el plan}';

    protected $description = 'Une productos parecidos en un producto con variantes (sabores y precios)';

    public function handle(ProductoConsolidador $consolidador): int
    {
        $ids = array_map('intval', (array) $this->option('ids'));
        $base = (string) $this->option('base');
        if ($base === '' || count($ids) < 2) {
            $this->error('Indicá --base y al menos dos --ids.');

            return self::FAILURE;
        }

        $origenes = Product::query()->withoutGlobalScopes()->whereIn('id', $ids)->get();
        if ($origenes->count() !== count(array_unique($ids))) {
            $this->error('Alguno de los IDs no existe.');

            return self::FAILURE;
        }

        $sabores = [];
        foreach ((array) $this->option('sabor') as $par) {
            [$id, $nombre] = array_pad(explode(':', (string) $par, 2), 2, '');
            if (! ctype_digit((string) $id) || trim($nombre) === '') {
                $this->error("Formato de --sabor inválido: {$par} (usá ID:Nombre)");

                return self::FAILURE;
            }
            $sabores[(int) $id] = trim($nombre);
        }

        try {
            $plan = $consolidador->plan((int) $this->argument('restaurant'), $origenes, $base, $sabores);
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Producto único: {$plan['base']} (precio desde \${$plan['precio_base']})");
        $this->table(
            ['Sabor / variante', 'Precio', 'Producto original (ID)', 'Activa'],
            array_map(fn (array $v) => [$v['nombre'], $v['precio'], implode(', ', $v['origen_ids']), $v['activa'] ? 'sí' : 'no'], $plan['variantes']),
        );

        if (! $this->option('ejecutar')) {
            $this->comment('Simulación: no se cambió nada. Repetí con --ejecutar para aplicar.');

            return self::SUCCESS;
        }

        $producto = $consolidador->aplicar((int) $this->argument('restaurant'), $origenes, $base, $sabores);
        $this->info("Listo: «{$producto->name}» con ".$producto->modifiers()->count().' variantes. Los originales quedaron inactivos.');

        return self::SUCCESS;
    }
}
