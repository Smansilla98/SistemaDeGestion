<?php

use App\Http\Middleware\ResolveActiveRestaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/../Community/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg();
    // Local sin módulos de Conur TV, talleres ni contactos licenciados: el superadmin igual entra.
    $this->org->update(['settings' => ['licensed_modules' => ['radio' => false, 'workshops' => false, 'contacts' => false]]]);
    $this->sa = User::factory()->create(['role' => User::ROLE_SUPERADMIN, 'restaurant_id' => $this->org->id, 'is_active' => true]);
});

it('el superadmin entra a descuentos (antes lo bloqueaba el controlador)', function () {
    $this->actingAs($this->sa)->withSession([ResolveActiveRestaurant::SESSION_KEY => $this->org->id])
        ->get(route('discount-types.index'))->assertOk();
});

it('el superadmin entra a Conur TV y a su panel aun con el módulo sin licencia', function () {
    $this->actingAs($this->sa)->withSession([ResolveActiveRestaurant::SESSION_KEY => $this->org->id])
        ->get(route('radio.index'))->assertOk();
    $this->actingAs($this->sa)->withSession([ResolveActiveRestaurant::SESSION_KEY => $this->org->id])
        ->get(route('radio.panel'))->assertOk();
});

it('un ADMIN sigue entrando a descuentos y un MOZO no', function () {
    $admin = User::factory()->create(['role' => 'ADMIN', 'restaurant_id' => $this->org->id, 'is_active' => true]);
    $mozo = User::factory()->create(['role' => 'MOZO', 'restaurant_id' => $this->org->id, 'is_active' => true]);

    $this->actingAs($admin)->get(route('discount-types.index'))->assertOk();
    $this->actingAs($mozo)->get(route('discount-types.index'))->assertForbidden();
});
