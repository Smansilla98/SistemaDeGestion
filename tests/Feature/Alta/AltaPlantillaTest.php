<?php

use App\Models\CampoDefinicion;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\InstallationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    Cache::forget('instalacion.ajustes');
});

function datosDeAlta(array $extra = []): array
{
    return $extra + [
        'plantilla' => 'lenceria',
        'nombre' => 'Ana Admin',
        'usuario' => 'ana',
        'email' => 'ana@ejemplo.com',
        'clave' => 'clave-segura-1',
        'clave_confirmation' => 'clave-segura-1',
    ];
}

it('con la base vacía la raíz lleva al alta y el alta lista las plantillas', function () {
    $this->get('/')->assertRedirect(route('alta.index'));

    $this->get(route('alta.index'))
        ->assertOk()
        ->assertSee('Lencería')
        ->assertSee('Al Toque');
});

it('crea la organización, el administrador, los módulos, los campos y la marca de la plantilla', function () {
    $this->post(route('alta.store'), datosDeAlta())->assertRedirect(route('login'));

    $org = Restaurant::query()->sole();
    expect($org->kind)->toBe('OTRO')
        ->and($org->settings['licensed_modules']['catalog'])->toBeTrue()
        ->and($org->settings['licensed_modules']['kitchen'])->toBeFalse();

    $admin = User::query()->sole();
    expect($admin->role)->toBe('ADMIN')
        ->and($admin->restaurant_id)->toBe($org->id);

    expect(CampoDefinicion::query()->where('restaurant_id', $org->id)->pluck('clave')->sort()->values()->all())
        ->toBe(['color', 'cuit', 'talle']);

    expect(InstallationSettings::cargados()['brand.name'])->toBe('Lencería')
        ->and(config('app.brand.palette.primary'))->toBe('#7c3aed');
});

it('una vez que hay datos el alta ya no está disponible', function () {
    $this->post(route('alta.store'), datosDeAlta())->assertRedirect();
    Cache::forget('instalacion.ajustes');

    $this->get(route('alta.index'))->assertNotFound();
    $this->post(route('alta.store'), datosDeAlta(['usuario' => 'otro', 'email' => 'otro@ejemplo.com']))->assertNotFound();
    expect(Restaurant::query()->count())->toBe(1);
});

it('rechaza una plantilla inexistente y claves que no coinciden', function () {
    $this->post(route('alta.store'), datosDeAlta(['plantilla' => 'no-existe']))
        ->assertSessionHasErrors('plantilla');

    $this->post(route('alta.store'), datosDeAlta(['clave_confirmation' => 'otra-clave-2']))
        ->assertSessionHasErrors('clave');

    expect(Restaurant::query()->count())->toBe(0);
});

it('en producción sin INSTALL_TOKEN el alta no está disponible', function () {
    config(['app.env' => 'production']);
    config(['app.install_token' => '']);

    expect(\App\Http\Controllers\Alta\AltaController::disponible())->toBeFalse();

    $this->get(route('alta.index'))->assertNotFound();
    $this->post(route('alta.store'), datosDeAlta())->assertNotFound();
    expect(Restaurant::query()->count())->toBe(0);
});

it('en producción el alta exige el token configurado', function () {
    config(['app.env' => 'production']);
    config(['app.install_token' => 'token-de-prueba-largo']);

    expect(\App\Http\Controllers\Alta\AltaController::disponible())->toBeTrue();

    $this->get(route('alta.index'))->assertOk()->assertSee('Token de instalación');

    $this->post(route('alta.store'), datosDeAlta(['token' => 'incorrecto']))
        ->assertSessionHasErrors('token');
    expect(Restaurant::query()->count())->toBe(0);

    $this->post(route('alta.store'), datosDeAlta(['token' => 'token-de-prueba-largo']))
        ->assertRedirect(route('login'));
    expect(Restaurant::query()->count())->toBe(1);
});
