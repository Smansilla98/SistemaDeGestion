<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/../Community/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg();
    $this->admin = orgUser($this->org, 'ADMIN', ['username' => 'admin_layout']);
});

/** Notificación de base de datos sin leer (el layout cuenta unreadNotifications). */
function avisoSinLeer(object $usuario): void
{
    DB::table('notifications')->insert([
        'id' => (string) Str::uuid(),
        'type' => 'App\\Notifications\\Prueba',
        'notifiable_type' => $usuario::class,
        'notifiable_id' => $usuario->id,
        'data' => json_encode(['title' => 'Aviso']),
        'read_at' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('las migas de pan muestran la sección actual sin enlace y con aria-current', function () {
    $this->actingAs($this->admin)->get(route('products.index'))->assertOk()
        ->assertSee('aria-label="Migas de pan"', false)
        ->assertSee('ds-breadcrumbs__current', false)
        ->assertSee('aria-current="page"', false)
        ->assertSee(route('dashboard'), false);
});

it('las páginas sin migas no renderizan la barra de migas', function () {
    $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
        ->assertDontSee('aria-label="Migas de pan"', false);
});

it('la campana aparece siempre y sin contador cuando no hay avisos', function () {
    $this->actingAs($this->admin)->get(route('stock.index'))->assertOk()
        ->assertSee('class="btn btn-g btn-sm ds-bell"', false)
        ->assertSee('aria-label="Notificaciones"', false)
        ->assertDontSee('ds-bell__count', false);
});

it('la campana cuenta las notificaciones sin leer en el nombre accesible y en el contador', function () {
    avisoSinLeer($this->admin);
    avisoSinLeer($this->admin);

    $this->actingAs($this->admin)->get(route('stock.index'))->assertOk()
        ->assertSee('aria-label="Notificaciones, 2 sin leer"', false)
        ->assertSee('<span class="ds-bell__count" aria-hidden="true">2</span>', false);
});

it('el layout incluye la marcación de aria-current y el cierre con Escape del menú', function () {
    $this->actingAs($this->admin)->get(route('stock.index'))->assertOk()
        ->assertSee("querySelectorAll('.sb-link.active')", false)
        ->assertSee("event.key === 'Escape'", false);
});

it('el layout no usa clases nova-* eliminadas y cierra el menú móvil desde los enlaces reales', function () {
    $this->actingAs($this->admin)->get(route('stock.index'))->assertOk()
        ->assertDontSee('nova-sidebar', false)
        ->assertDontSee('nova-header', false)
        ->assertDontSee('nova-nav-item', false);

    $layout = file_get_contents(resource_path('views/layouts/app.blade.php'));
    expect($layout)->toContain("querySelectorAll('#novaSidebar .sb-link')")
        ->and($layout)->not->toContain('nova-nav-item');
});

it('la impresión del recibo oculta el menú y la barra superior con las clases vigentes', function () {
    $receipt = file_get_contents(resource_path('views/tables/consolidated-receipt.blade.php'));
    expect($receipt)->toContain('.sidebar,')
        ->and($receipt)->toContain('.topbar,')
        ->and($receipt)->not->toContain('.nova-sidebar');
});

it('el buscador Ctrl+K aparece en la barra y sus accesos directos respetan los permisos', function () {
    $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
        ->assertSee('data-cmd-search', false)
        ->assertSee('Ctrl K')
        ->assertSee('Planilla semanal de eventos')
        ->assertSee('Banco de horas (Conur TV)');

    $operador = orgUser($this->org, 'OPERADOR_RADIO', ['username' => 'op_buscador']);
    $this->actingAs($operador)->get(route('radio.panel'))->assertOk()
        ->assertSee('data-cmd-search', false)
        ->assertDontSee('Planilla semanal de eventos')
        ->assertDontSee('Banco de horas (Conur TV)');
});
