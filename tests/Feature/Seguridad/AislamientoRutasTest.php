<?php

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Eloquent\Model;

uses(RefreshDatabase::class);

/**
 * Barrido de aislamiento: cada GET de la aplicación que recibe un modelo por ruta, con un registro de otro
 * restaurante, tiene que responder 403 o 404 a un admin de este restaurante. Si devuelve 200 o redirige, es una fuga.
 */
it('ningún GET recibe un recurso de otro restaurante', function () {
    config(['app.demo_entry' => false]);

    $duenio = Restaurant::factory()->create(['is_active' => true]);
    $intruso = Restaurant::factory()->create(['is_active' => true]);
    $admin = User::factory()->create(['restaurant_id' => $intruso->id, 'role' => 'ADMIN', 'is_active' => true]);

    $fugas = [];
    $probados = [];

    foreach (app('router')->getRoutes() as $ruta) {
        /** @var Route $ruta */
        if (! in_array('GET', $ruta->methods(), true) || $ruta->parameterNames() === [] || str_starts_with($ruta->uri(), 'api/')) {
            continue;
        }
        $clase = $ruta->getControllerClass();
        $metodo = $ruta->getActionMethod();
        if ($clase === null || ! method_exists($clase, $metodo)) {
            continue;
        }

        $parametros = (new ReflectionMethod($clase, $metodo))->getParameters();
        $url = $ruta->uri();
        $ok = true;
        $creados = [];

        foreach ($ruta->parameterNames() as $nombre) {
            $tipo = null;
            foreach ($parametros as $p) {
                if ($p->getName() === $nombre && $p->getType() instanceof ReflectionNamedType && ! $p->getType()->isBuiltin()) {
                    $tipo = $p->getType()->getName();
                }
            }
            if ($tipo === null || ! is_subclass_of($tipo, Illuminate\Database\Eloquent\Model::class) || ! Schema::hasTable((new $tipo)->getTable())) {
                $ok = false;
                break;
            }
            $registro = fabricaParaModelo($tipo, $duenio);
            if ($registro === null) {
                $ok = false;
                break;
            }
            $creados[$nombre] = $registro;
            $url = str_replace('{'.$nombre.'}', (string) $registro->getKey(), $url);
        }
        if (! $ok) {
            continue;
        }

        $probados[] = $ruta->uri();
        $respuesta = test()->actingAs($admin)->get('/'.ltrim($url, '/'));
        $codigo = $respuesta->getStatusCode();
        if (! in_array($codigo, [403, 404], true)) {
            $fugas[] = $codigo.' '.$ruta->uri();
        }
    }

    // Cobertura mínima para que el barrido no quede vacío en silencio.
    expect(count($probados))->toBeGreaterThan(20, 'el barrido probó muy pocas rutas: '.count($probados))
        ->and($fugas)->toBe([], 'Rutas que muestran recursos de otro restaurante');
});

/** Crea un registro del modelo para el restaurante dado, si hay factory para ese modelo. */
function fabricaParaModelo(string $modelo, Restaurant $restaurante): ?Illuminate\Database\Eloquent\Model
{
    if ($modelo === Restaurant::class) {
        return $restaurante;
    }

    $factoryNombre = 'Database\\Factories\\'.class_basename($modelo).'Factory';
    if (class_exists($factoryNombre)) {
        return $factoryNombre::new()->create(['restaurant_id' => $restaurante->id]);
    }

    return creacionGenerica($modelo, $restaurante);
}

/**
 * Sin factory: arma los campos obligatorios de la tabla con valores de prueba. Si la tabla tiene claves
 * foráneas obligatorias (que no sabemos llenar), el modelo queda fuera del barrido.
 */
function creacionGenerica(string $modelo, Restaurant $restaurante): ?Illuminate\Database\Eloquent\Model
{
    $instancia = new $modelo;
    $tabla = $instancia->getTable();
    if (! Schema::hasTable($tabla)) {
        return null;
    }

    $atributos = ['restaurant_id' => $restaurante->id];
    foreach (Schema::getColumns($tabla) as $columna) {
        $nombre = $columna['name'];
        if ($columna['auto_increment'] || $columna['nullable'] || $columna['default'] !== null || $nombre === 'restaurant_id' || $nombre === 'id') {
            continue;
        }
        if (str_ends_with($nombre, '_id')) {
            return null;
        }
        $tipo = strtolower($columna['type_name']);
        $atributos[$nombre] = match (true) {
            str_contains($tipo, 'int') => 1,
            str_contains($tipo, 'decimal') || str_contains($tipo, 'float') || str_contains($tipo, 'double') => 0,
            str_contains($tipo, 'bool') => false,
            str_contains($tipo, 'date') || str_contains($tipo, 'timestamp') => now()->toDateTimeString(),
            str_contains($tipo, 'json') => '[]',
            default => 'prueba',
        };
    }

    try {
        return $modelo::unguarded(fn () => $modelo::query()->create($atributos));
    } catch (Throwable) {
        return null;
    }
}

/**
 * Barrido de escritura: cada POST/PUT/PATCH/DELETE web con modelo por ruta, ejecutado por un admin de OTRO
 * restaurante con datos vacíos, no puede cambiar nada del restaurante dueño. Se compara una foto de sus tablas
 * antes y después de la petición (la validación puede rechazarla; lo que importa es que no se modifique).
 */
it('ninguna escritura de otro restaurante modifica datos del dueño', function () {
    config(['app.demo_entry' => false]);

    $duenio = Restaurant::factory()->create(['is_active' => true]);
    $intruso = Restaurant::factory()->create(['is_active' => true]);
    $admin = User::factory()->create(['restaurant_id' => $intruso->id, 'role' => 'ADMIN', 'is_active' => true]);

    $cambios = [];
    $probadas = 0;

    foreach (app('router')->getRoutes() as $ruta) {
        /** @var Route $ruta */
        $metodos = array_diff($ruta->methods(), ['GET', 'HEAD']);
        if ($metodos === [] || $ruta->parameterNames() === [] || str_starts_with($ruta->uri(), 'api/')) {
            continue;
        }
        $clase = $ruta->getControllerClass();
        $metodo = $ruta->getActionMethod();
        if ($clase === null || ! method_exists($clase, $metodo)) {
            continue;
        }

        $parametros = (new ReflectionMethod($clase, $metodo))->getParameters();
        $url = $ruta->uri();
        $ok = true;
        foreach ($ruta->parameterNames() as $nombre) {
            $tipo = null;
            foreach ($parametros as $p) {
                if ($p->getName() === $nombre && $p->getType() instanceof ReflectionNamedType && ! $p->getType()->isBuiltin()) {
                    $tipo = $p->getType()->getName();
                }
            }
            if ($tipo === null || ! is_subclass_of($tipo, Model::class)) {
                $ok = false;
                break;
            }
            $registro = fabricaParaModelo($tipo, $duenio);
            if ($registro === null) {
                $ok = false;
                break;
            }
            $url = str_replace('{'.$nombre.'}', (string) $registro->getKey(), $url);
        }
        if (! $ok) {
            continue;
        }

        foreach ($metodos as $verbo) {
            $antes = fotoDelRestaurante($duenio->id);
            $respuesta = test()->actingAs($admin)->call($verbo, '/'.ltrim($url, '/'), []);
            $probadas++;
            if ($antes !== fotoDelRestaurante($duenio->id)) {
                $cambios[] = $verbo.' '.$ruta->uri().' → '.$respuesta->getStatusCode();
            }
        }
    }

    expect($probadas)->toBeGreaterThan(10, 'el barrido de escritura probó muy pocas rutas: '.$probadas)
        ->and($cambios)->toBe([], 'Escrituras de otro restaurante que modificaron datos del dueño');
});

/** Huella de todos los datos de un restaurante: cambia si cambia cualquier fila suya. */
function fotoDelRestaurante(int $restauranteId): string
{
    $partes = [];
    foreach (Schema::getTableListing() as $tabla) {
        if ($tabla === 'migrations' || ! Schema::hasColumn($tabla, 'restaurant_id')) {
            continue;
        }
        $filas = DB::table($tabla)->where('restaurant_id', $restauranteId)->get()
            ->map(fn ($fila) => json_encode($fila))->sort()->values()->all();
        $partes[] = $tabla.':'.json_encode($filas);
    }
    $partes[] = 'restaurant:'.json_encode(DB::table('restaurants')->where('id', $restauranteId)->first());

    return md5(implode('|', $partes));
}
