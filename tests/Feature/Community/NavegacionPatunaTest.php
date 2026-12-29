<?php

use App\Support\NavegacionPatuka;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg(true, 'ESPACIO_CULTURAL');
    $this->admin = orgUser($this->org, 'ADMIN');
});

it('la página ¿Dónde está todo? responde y muestra las secciones y las tareas comunes', function () {
    $this->actingAs($this->admin)->get(route('mapa.index'))->assertOk()
        ->assertSee('¿Dónde está todo?')
        ->assertSee('Cómo encontrar lo que necesitás')
        ->assertSee('Productos y stock')
        ->assertSee('Marcar una tarea como hecha');
});

it('cada item del menú tiene su descripción en el sidebar', function () {
    $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
        ->assertSee(NavegacionPatuka::descripcion('tareas.index'), false)
        ->assertSee('Salones y zonas');
});

it('todo item del menú tiene descripción y su ruta existe', function () {
    $vista = file_get_contents(resource_path('views/layouts/app.blade.php'));
    // Sólo el menú lateral: el panel superior tiene sus propias rutas (notificaciones, sedes).
    preg_match('/<nav class="sb-nav">(.*?)<\/nav>/s', $vista, $nav);
    preg_match_all("/route\('([^']+)'\)/", $nav[1] ?? '', $m);
    $rutasMenu = collect($m[1])->unique()->values();

    $sinDescripcion = $rutasMenu->reject(fn ($r) => array_key_exists($r, NavegacionPatuka::ITEMS));

    expect($rutasMenu)->not->toBeEmpty()
        ->and($sinDescripcion->values()->all())->toBe([]);

    foreach (array_keys(NavegacionPatuka::ITEMS) as $ruta) {
        expect(Route::has($ruta))->toBeTrue("La ruta {$ruta} no existe");
    }
    foreach (NavegacionPatuka::TAREAS as $t) {
        expect(Route::has($t['ruta']))->toBeTrue("La ruta {$t['ruta']} de una tarea común no existe");
    }
});
