<?php

use App\Models\AuditLog;
use App\Models\Restaurant;
use App\Support\InstallationSettings;

require_once __DIR__.'/Community/helpers.php';

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
});

afterEach(function () {
    putenv('APP_BRAND_NAME');
    putenv('APP_BRAND_PRIMARY');
});

function formularioBase(): array
{
    return [
        'brand__name' => 'Centro Cultural Norte',
        'brand__tagline' => 'Talleres y comunidad',
        'brand__modules' => 'Talleres · Agenda',
        'brand__palette__primary' => '#112233',
        'brand__palette__secondary' => '#223344',
        'brand__palette__accent' => '#334455',
        'legal__developer' => 'Equipo del centro',
        'legal__contact_email' => 'contacto@centro.ejemplo',
        'legal__package_name' => 'ar.org.centro.app',
        'quote__from' => 'Coordinación',
        'modules__enabled' => ['workshops', 'contacts'],
    ];
}

it('el superadmin cambia la marca desde el panel y el cambio queda aplicado y auditado', function () {
    $org = Restaurant::factory()->create();
    $super = orgUser($org, 'SUPERADMIN');

    $this->actingAs($super)->put(route('instalacion.update'), formularioBase())
        ->assertRedirect(route('instalacion.index'));

    expect(config('app.brand.name'))->toBe('Centro Cultural Norte')
        ->and(config('app.brand.palette.primary'))->toBe('#112233')
        ->and(config('install.modules.enabled'))->toBe(['workshops', 'contacts'])
        ->and(InstallationSettings::cargados()['brand.name'])->toBe('Centro Cultural Norte');

    $registro = AuditLog::query()->where('event', InstallationSettings::EVENTO_AUDITORIA)->first();
    expect($registro)->not->toBeNull()
        ->and($registro->new_values)->toHaveKey('brand.name');
});

it('un campo fijado por variable de entorno no se cambia desde el panel', function () {
    putenv('APP_BRAND_NAME=Fijado por entorno');
    $org = Restaurant::factory()->create();
    $super = orgUser($org, 'SUPERADMIN');

    $datos = formularioBase();
    unset($datos['brand__name']);

    $this->actingAs($super)->put(route('instalacion.update'), $datos)->assertRedirect();

    expect(InstallationSettings::bloqueados())->toHaveKey('brand.name')
        ->and(InstallationSettings::cargados())->not->toHaveKey('brand.name');
});

it('rechaza un color que no es hexadecimal', function () {
    $org = Restaurant::factory()->create();
    $super = orgUser($org, 'SUPERADMIN');

    $datos = formularioBase();
    $datos['brand__palette__primary'] = 'rojo';

    $this->actingAs($super)->put(route('instalacion.update'), $datos)
        ->assertSessionHasErrors('brand__palette__primary');
});

it('rechaza módulos que no existen en el catálogo', function () {
    $org = Restaurant::factory()->create();
    $super = orgUser($org, 'SUPERADMIN');

    $datos = formularioBase();
    $datos['modules__enabled'] = ['no-existe'];

    $this->actingAs($super)->put(route('instalacion.update'), $datos)
        ->assertSessionHasErrors('modules__enabled.0');
});

it('un admin de organización no entra al panel de instalación', function () {
    $org = Restaurant::factory()->create();
    $admin = orgUser($org, 'ADMIN');

    $this->actingAs($admin)->get(route('instalacion.index'))->assertForbidden();
});

it('el superadmin ve la pantalla de instalación con todos sus campos', function () {
    $org = Restaurant::factory()->create();
    $super = orgUser($org, 'SUPERADMIN');

    $this->actingAs($super)->get(route('instalacion.index'))
        ->assertOk()
        ->assertSee('name="brand__name"', false)
        ->assertSee('name="modules__enabled[]"', false);
});
