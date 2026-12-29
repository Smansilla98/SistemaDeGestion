<?php

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function temaUsuario(): User
{
    $org = Restaurant::factory()->create();

    return User::factory()->create(['restaurant_id' => $org->id, 'role' => 'MOZO']);
}

it('guarda el modo noche del usuario y lo aplica al cargar el panel', function () {
    $user = temaUsuario();

    $this->actingAs($user)
        ->postJson(route('preferences.theme'), ['theme' => 'noche'])
        ->assertOk()
        ->assertJson(['theme' => 'noche']);

    expect($user->fresh()->theme)->toBe('noche');

    $this->actingAs($user->fresh())
        ->get(route('notifications.index'))
        ->assertOk()
        ->assertSee('var d = document.documentElement, t = "noche"', false)
        ->assertSee('onclick="patukaTema()"', false);
});

it('cada usuario tiene su propio modo y por defecto es día', function () {
    $noche = temaUsuario();
    $noche->forceFill(['theme' => 'noche'])->save();
    $otro = temaUsuario();

    $this->actingAs($otro)
        ->get(route('notifications.index'))
        ->assertOk()
        ->assertSee('t = "dia"', false);
});

it('rechaza modos que no existen y exige sesión', function () {
    $user = temaUsuario();

    $this->actingAs($user)
        ->postJson(route('preferences.theme'), ['theme' => 'rosa'])
        ->assertStatus(422);

    expect($user->fresh()->theme)->toBeNull();

    auth()->logout();
    $this->post(route('preferences.theme'), ['theme' => 'noche'])->assertRedirect();
});
