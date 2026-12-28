<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/../Community/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg();
    $this->admin = orgUser($this->org, 'ADMIN', ['username' => 'admin_paneles']);
});

it('el dashboard monta la isla de paneles con las rutas de pedidos y mesas', function () {
    $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
        ->assertSee('data-react-island="dashboard-paneles"', false)
        ->assertSee('&quot;pedidos&quot;:&quot;'.str_replace('/', '\/', route('orders.index')).'&quot;', false)
        ->assertSee('&quot;mesas&quot;:&quot;'.str_replace('/', '\/', route('tables.index')).'&quot;', false)
        ->assertSee('&quot;pedidos&quot;:[]', false);
});

it('el dashboard conserva los paneles en HTML del servidor para navegadores sin JavaScript', function () {
    $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
        ->assertSee('<noscript>', false)
        ->assertSee('Pedidos recientes')
        ->assertSee('Top productos hoy')
        ->assertSee('Todavía no hay pedidos hoy');
});
