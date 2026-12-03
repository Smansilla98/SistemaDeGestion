<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\User;
use App\Services\RecipeService;
use App\Services\Stock\ConteoStockService;
use App\Support\NombreProducto;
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
        {--ejecutar : Aplica los cambios. Sin este flag solo muestra el plan}
        {--una-vez : No aplicar si este restaurante ya tuvo el conteo inicial (para el arranque automático)}';

    protected $description = 'Carga un conteo inicial de stock desde una planilla JSON';

    public function handle(ConteoStockService $conteo, RecipeService $recetas): int
    {
        $archivo = (string) $this->option('archivo');
        if ($this->option('una-vez') && DB::table('ejecuciones_unicas')->where(['clave' => 'conteo-inicial', 'restaurant_id' => (int) $this->argument('restaurant')])->exists()) {
            $this->warn('El conteo inicial ya se aplicó a este restaurante (--una-vez). No se vuelve a aplicar.');

            return self::SUCCESS;
        }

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
        $this->line('Desactivar control de stock: '.count($planilla['desactivar_control'] ?? []).' productos');
        $this->line('Crear: '.count($planilla['crear'] ?? []).' productos');
        $this->line('Recetas (producto → insumo): '.array_sum(array_map('count', $planilla['recetas'] ?? [])));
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

        DB::transaction(function () use ($restaurante, $planilla, $conteo, $recetas, $usuario) {
            Product::query()->withoutGlobalScopes()
                ->where('restaurant_id', $restaurante->id)
                ->whereIn('id', $planilla['activar_control'] ?? [])
                ->update(['has_stock' => true]);

            Product::query()->withoutGlobalScopes()
                ->where('restaurant_id', $restaurante->id)
                ->whereIn('id', $planilla['desactivar_control'] ?? [])
                ->update(['has_stock' => false]);

            $idsPorClave = [];
            foreach ($planilla['crear'] ?? [] as $fila) {
                // Idempotente: si ya existe (por una corrida anterior), se reutiliza y no se duplica.
                $existente = Product::query()->withoutGlobalScopes()
                    ->where('restaurant_id', $restaurante->id)
                    ->where('name', NombreProducto::normalizar($fila['nombre']))
                    ->where('type', $fila['tipo'])
                    ->first();
                if ($existente) {
                    $idsPorClave[$fila['clave']] = $existente->id;

                    continue;
                }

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

            // Todo lo que no está en la planilla queda en 0 (solo genera movimiento si tenía stock).
            $noContados = Product::query()->withoutGlobalScopes()
                ->where('restaurant_id', $restaurante->id)
                ->whereNotIn('id', array_keys($contados))
                ->pluck('id');
            foreach ($noContados as $id) {
                $contados[$id] = 0;
            }

            $conteo->aplicar($restaurante->id, $usuario, $contados, 'Conteo inicial');

            // Recetas: cada venta del producto descuenta el insumo (cantidad 1 por unidad vendida).
            foreach ($planilla['recetas'] ?? [] as $productoId => $insumos) {
                $producto = Product::query()->withoutGlobalScopes()->findOrFail((int) $productoId);
                foreach ($insumos as $clave) {
                    $insumoId = ctype_digit((string) $clave) ? (int) $clave : ($idsPorClave[$clave] ?? null);
                    $insumo = Product::query()->withoutGlobalScopes()->findOrFail($insumoId);
                    try {
                        $recetas->addIngredient($producto, $insumo, 1);
                    } catch (InvalidArgumentException $e) {
                        if (! str_contains($e->getMessage(), 'ya está en la receta')) {
                            throw $e;
                        }
                    }
                }
            }
        });

        if ($this->option('una-vez')) {
            DB::table('ejecuciones_unicas')->insert(['clave' => 'conteo-inicial', 'restaurant_id' => $restaurante->id, 'ejecutada_at' => now()]);
        }

        $this->info('Listo: conteo inicial registrado.');

        return self::SUCCESS;
    }

    /** Verifica IDs, categorías y claves antes de tocar nada. */
    private function validar(int $restaurantId, array $planilla): void
    {
        $ids = array_merge(
            $planilla['activar_control'] ?? [],
            $planilla['desactivar_control'] ?? [],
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

        $idsReceta = array_map('intval', array_keys($planilla['recetas'] ?? []));
        if ($idsReceta !== []) {
            $ok = Product::query()->withoutGlobalScopes()->where('restaurant_id', $restaurantId)->whereIn('id', $idsReceta)->count();
            if ($ok !== count($idsReceta)) {
                throw new InvalidArgumentException('Hay productos de recetas que no pertenecen a este restaurante.');
            }
        }

        $claves = [];
        foreach ($planilla['crear'] ?? [] as $fila) {
            $claves[$fila['clave']] = true;
            if (isset($fila['categoria']) && $this->categoriaId($restaurantId, $fila['categoria']) === null) {
                throw new InvalidArgumentException("No existe la categoría «{$fila['categoria']}».");
            }
        }
        foreach (array_merge([], ...array_values($planilla['recetas'] ?? [])) as $clave) {
            if (! ctype_digit((string) $clave) && ! isset($claves[$clave])) {
                throw new InvalidArgumentException("La receta usa «{$clave}», que no es un ID ni un insumo a crear.");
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
