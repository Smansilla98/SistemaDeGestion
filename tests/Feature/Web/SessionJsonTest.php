<?php

use App\Services\JwtAuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/../Community/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg();
    $this->admin = orgUser($this->org, 'ADMIN', ['username' => 'admin_sesion_json']);
});

it('sin sesión responde 401 en JSON (no redirige a la pantalla de login)', function () {
    $this->getJson('/json/sesion')->assertUnauthorized();
});

it('con sesión devuelve el mismo payload que la API de la app móvil', function () {
    $respuesta = $this->actingAs($this->admin)->getJson('/json/sesion')->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.id', $this->admin->id)
        ->assertJsonPath('data.role', 'ADMIN')
        ->assertJsonStructure(['data' => ['id', 'name', 'role', 'restaurant_id', 'permissions', 'modules', 'requires_branch_selection']]);

    // Mismo origen de datos que /api/auth/me: no hay una segunda fuente de permisos.
    $api = app(JwtAuthService::class)->me($this->admin->fresh(), false);
    expect($respuesta->json('data.permissions'))->toEqualCanonicalizing($api['permissions']);
    expect($respuesta->json('data.modules'))->toEqual(json_decode(json_encode($api['modules']), true));
});

it('la respuesta no incluye datos sensibles', function () {
    $data = $this->actingAs($this->admin)->getJson('/json/sesion')->json('data');
    expect($data)->not->toHaveKeys(['password', 'remember_token', 'token_hash']);
});
