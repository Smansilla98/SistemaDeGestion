<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\User;
use App\Services\Stock\ConteoStockService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Carga un conteo inicial desde una planilla JSON: activa el control de stock, crea productos
 * que faltan y registra las cantidades contadas (ajuste al número contado). Sin --ejecutar
 * solo muestra el plan.
 */
class StockConteoInicial extends Command
{
    protected $signature = 'stock:conteo-inicial
        {restaurant : ID del restaurante}
        {--archivo= : Ruta de la planilla JSON (ej. database/data/conteo-inicial-conurbania.json)}
        {--ejecutar : Aplica los cambios. Sin este flag solo muestra el plan}';

    protected $description = 'Carga un conteo inicial de stock desde una planilla JSON';

    public function handle(ConteoStockService $conteo): int
    {
        $archivo = (string) $this->option('archivo');
        $ruta = str_starts_with($archivo, '/') ? $archivo : base_path($archivo);
        if (! is_file($ruta)) {
            $this->error("No existe la planilla: {$ruta}");

            return self::FAILURE;
        }

        $planilla = json_decode((string) file_get_contents($ruta), true);
        if (! is_array($planilla)) {
            $this->error('La planilla no es un JSON válido.');

            return self::FAILURE;
        }

        $restaurante = Restaurant::query()->find($this->argument('restaurant'));
        if (! $restaurante) {
            $this->error('No existe el restaurante '.$this->argument('restaurant'));

            return self::FAILURE;
        }

        try {
            $this->validar($restaurante->id, $planilla);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Restaurante {$restaurante->id}: {$restaurante->name}");
        $this->line('Activar control de stock: '.count($planilla['activar_control'] ?? []).' productos');
        $this->line('Crear: '.count($planilla['crear'] ?? []).' productos');
        $this->line('Conteos a registrar: '.count($planilla['conteo'] ?? []));

        if (! $this->option('ejecutar')) {
            $this->comment('Simulación: no se cambió nada. Repetí con --ejecutar para aplicar.');

            return self::SUCCESS;
        }

        $usuario = User::where('restaurant_id', $restaurante->id)->whereIn('role', ['SUPERADMIN', 'ADMIN'])->orderBy('id')->first();
        if (! $usuario) {
            $this->error('No hay un ADMIN para registrar los movimientos.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($restaurante, $planilla, $conteo, $usuario) {
            Product::query()->withoutGlobalScopes()
                ->where('restaurant_id', $restaurante->id)
                ->whereIn('id', $planilla['activar_control'] ?? [])
                ->update(['has_stock' => true]);

            $idsPorClave = [];
            foreach ($planilla['crear'] ?? [] as $fila) {
                $producto = Product::create([
                    'restaurant_id' => $restaurante->id,
                    'category_id' => isset($fila['categoria']) ? $this->categoriaId($restaurante->id, $fila['categoria']) : null,
                    'name' => $fila['nombre'],
                    'type' => $fila['tipo'],
                    'unit' => $fila['unidad'] ?? null,
                    'price' => $fila['precio'] ?? 0,
                    'has_stock' => (bool) ($fila['controla_stock'] ?? false),
                    'is_active' => (bool) ($fila['activo'] ?? true),
                ]);
                $idsPorClave[$fila['clave']] = $producto->id;
            }

            $contados = [];
            foreach ($planilla['conteo'] ?? [] as $clave => $cantidad) {
                $id = ctype_digit((string) $clave) ? (int) $clave : ($idsPorClave[$clave] ?? null);
                $contados[$id] = (int) $cantidad;
            }

            $conteo->aplicar($restaurante->id, $usuario, $contados, 'Conteo inicial');
        });

        $this->info('Listo: conteo inicial registrado.');

        return self::SUCCESS;
    }

    /** Verifica IDs, categorías y claves antes de tocar nada. */
    private function validar(int $restaurantId, array $planilla): void
    {
        $ids = array_merge(
            $planilla['activar_control'] ?? [],
            array_filter(array_keys($planilla['conteo'] ?? []), fn ($k) => ctype_digit((string) $k)),
        );
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if ($ids !== []) {
            $encontrados = Product::query()->withoutGlobalScopes()
                ->where('restaurant_id', $restaurantId)->whereIn('id', $ids)->pluck('id')->all();
            $faltan = array_diff($ids, $encontrados);
            if ($faltan !== []) {
                throw new InvalidArgumentException('No pertenecen a este restaurante (o no existen): '.implode(', ', $faltan));
            }
        }

        $claves = [];
        foreach ($planilla['crear'] ?? [] as $fila) {
            $claves[$fila['clave']] = true;
            if (isset($fila['categoria']) && $this->categoriaId($restaurantId, $fila['categoria']) === null) {
                throw new InvalidArgumentException("No existe la categoría «{$fila['categoria']}».");
            }
        }
        foreach (array_keys($planilla['conteo'] ?? []) as $clave) {
            if (! ctype_digit((string) $clave) && ! isset($claves[$clave])) {
                throw new InvalidArgumentException("El conteo «{$clave}» no es un ID ni un producto a crear.");
            }
        }
    }

    private function categoriaId(int $restaurantId, string $nombre): ?int
    {
        return Category::query()->withoutGlobalScopes()
            ->where('restaurant_id', $restaurantId)->where('name', $nombre)->value('id');
    }
}
