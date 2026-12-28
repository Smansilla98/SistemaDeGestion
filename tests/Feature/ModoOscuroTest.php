<?php

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('el salón tiene el interruptor de modo oscuro y lo aplica antes de pintar', function () {
    config(['app.demo_entry' => false]);
    $r = Restaurant::factory()->create(['is_active' => true]);
    $admin = User::factory()->create(['restaurant_id' => $r->id, 'role' => 'ADMIN']);

    $this->actingAs($admin)->get(route('tables.index'))->assertOk()
        ->assertSee('data-tema-toggle', false)
        ->assertSee("localStorage.getItem('tema') === 'oscuro'", false);
});

it('la cocina se puede pasar a modo claro', function () {
    config(['app.demo_entry' => false]);
    $r = Restaurant::factory()->create(['is_active' => true]);
    $cocina = User::factory()->create(['restaurant_id' => $r->id, 'role' => 'COCINA']);

    $this->actingAs($cocina)->get(route('kitchen.index'))->assertOk()
        ->assertSee('id="kdTema"', false)
        ->assertSee('data-tema-cocina', false);
});
