<?php

use App\Models\CashRegister;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Sector;
use App\Models\Table;
use App\Models\User;
use App\Support\GuiaInicial;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->r = Restaurant::factory()->create(['is_active' => true]);
    $this->admin = User::factory()->create(['restaurant_id' => $this->r->id, 'role' => 'ADMIN']);
});

it('un local nuevo ve la guía con el primer paso como siguiente', function () {
    $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
        ->assertSee('Configurá tu local en 5 pasos')
        ->assertSee('0 de 5 listos')
        ->assertSee('Crear sector');
});

it('los pasos se marcan solos con los datos de la sucursal y no cuentan otras', function () {
    $otra = Restaurant::factory()->create();
    Sector::factory()->create(['restaurant_id' => $otra->id]);
    Sector::factory()->create(['restaurant_id' => $this->r->id]);
    Product::factory()->create(['restaurant_id' => $this->r->id]);

    $hechos = collect(GuiaInicial::pasos($this->admin))->pluck('hecho', 'clave')->all();

    expect($hechos)->toBe(['sectores' => true, 'mesas' => false, 'carta' => true, 'caja' => false, 'equipo' => false]);
});

it('con todo configurado la guía desaparece', function () {
    Sector::factory()->create(['restaurant_id' => $this->r->id]);
    Table::factory()->create(['restaurant_id' => $this->r->id]);
    Product::factory()->create(['restaurant_id' => $this->r->id]);
    CashRegister::factory()->create(['restaurant_id' => $this->r->id]);
    User::factory()->create(['restaurant_id' => $this->r->id, 'role' => 'MOZO']);

    $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
        ->assertDontSee('data-guia-inicial', false);
});

it('el mozo no ve la guía', function () {
    $mozo = User::factory()->create(['restaurant_id' => $this->r->id, 'role' => 'MOZO']);

    expect(GuiaInicial::pasos($mozo))->toBeNull();
    $this->actingAs($mozo)->get(route('dashboard'))->assertOk()->assertDontSee('data-guia-inicial', false);
});
