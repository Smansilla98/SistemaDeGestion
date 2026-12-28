<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/../Community/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg();
    $this->admin = orgUser($this->org, 'ADMIN', ['username' => 'admin_kpis']);
});

it('el dashboard monta la isla de KPI con las cifras formateadas por el servidor', function () {
    $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
        ->assertSee('data-react-island="dashboard-kpis"', false)
        ->assertSee('&quot;ventasSesionTexto&quot;:&quot;0&quot;', false)
        ->assertSee('&quot;mesasLibres&quot;:', false)
        ->assertSee('&quot;urls&quot;:', false)
        ->assertSee(route('cash-register.index'), false);
});

it('el dashboard incluye el HTML de respaldo sin JavaScript', function () {
    $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
        ->assertSee('<noscript>', false)
        ->assertSee('Ventas de sesión')
        ->assertSee('Pedidos pendientes');
});

it('el dashboard ya no tiene el script propio del toggle de ventas', function () {
    $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
        ->assertDontSee('dashboard_ventas_sesion_oculto', false)
        ->assertDontSee('toggleVentasSesion', false);
});
