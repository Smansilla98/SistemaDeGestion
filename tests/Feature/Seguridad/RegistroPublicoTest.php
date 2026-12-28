<?php

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * El alta pública de cuentas está cerrada por defecto: las cuentas las crea la administración.
 * Antes, /register creaba un MOZO activo en la primera sucursal, sin control.
 */
beforeEach(function () {
    config(['app.demo_entry' => false]);
    Restaurant::factory()->create(['is_active' => true]);
});

it('no permite crear cuentas desde la web si el registro está cerrado', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', [
        'name' => 'Intruso', 'username' => 'intruso', 'password' => 'clave-larga-1', 'password_confirmation' => 'clave-larga-1',
    ])->assertNotFound();

    expect(User::query()->where('username', 'intruso')->exists())->toBeFalse();
    $this->get('/login')->assertOk()->assertDontSee(url('/register'));
});

it('con el registro habilitado, funciona como antes', function () {
    config(['auth.registro_publico' => true]);

    $this->get('/register')->assertOk();
    $this->post('/register', [
        'name' => 'Nueva', 'username' => 'nueva_cuenta', 'password' => 'clave-larga-1', 'password_confirmation' => 'clave-larga-1',
    ])->assertRedirect(route('login'));
    expect(User::query()->where('username', 'nueva_cuenta')->exists())->toBeTrue();
});
