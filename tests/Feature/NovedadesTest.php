<?php

use App\Models\Restaurant;
use App\Models\User;
use App\Support\Novedades;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->r = Restaurant::factory()->create(['is_active' => true]);
});

it('muestra el cartel de novedades con la versión actual', function () {
    $admin = User::factory()->create(['restaurant_id' => $this->r->id, 'role' => 'ADMIN']);

    $this->actingAs($admin)->get(route('dashboard'))->assertOk()
        ->assertSee('id="novedadesModal"', false)
        ->assertSee('data-novedades="'.config('novedades.0.id').'"', false)
        ->assertSee('data-abrir-novedades', false)
        ->assertSee('Sabores agrupados');
});

it('cada rol ve sólo lo que le sirve', function () {
    $mozo = User::factory()->create(['restaurant_id' => $this->r->id, 'role' => 'MOZO']);
    $titulos = collect(Novedades::ultima($mozo)['items'])->pluck('titulo');

    expect($titulos)->toContain('Modo oscuro')
        ->not->toContain('Sabores agrupados')
        ->not->toContain('Cierre de caja en 3 pasos');
});
