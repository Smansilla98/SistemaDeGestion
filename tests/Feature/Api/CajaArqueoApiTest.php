<?php

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

/*
 * Arqueo por medio de pago desde la app (paridad con el cierre de caja web).
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
    $this->admin = User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'ADMIN',
        'username' => 'admin_arqueo', 'password' => Hash::make('password123')]);
    $this->sesion = CashRegisterSession::create([
        'restaurant_id' => $this->restaurant->id,
        'cash_register_id' => CashRegister::factory()->create(['restaurant_id' => $this->restaurant->id])->id,
        'user_id' => $this->admin->id, 'initial_amount' => 1000, 'status' => 'ABIERTA', 'opened_at' => now(),
    ]);
    CashMovement::create([
        'restaurant_id' => $this->restaurant->id, 'cash_register_session_id' => $this->sesion->id, 'user_id' => $this->admin->id,
        'type' => 'EGRESO', 'amount' => 200, 'description' => 'Hielo', 'payment_method' => 'EFECTIVO',
    ]);
    $this->token = $this->postJson('/api/auth/login', ['username' => 'admin_arqueo', 'password' => 'password123'])->json('data.access_token');
});

it('el resumen y el detalle informan lo esperado por medio de pago', function () {
    $this->withToken($this->token)->getJson('/api/cash/summary')
        ->assertOk()
        ->assertJsonPath('data.expected_by_method.EFECTIVO', 800);

    $this->withToken($this->token)->getJson('/api/cash/sessions/'.$this->sesion->id)
        ->assertOk()
        ->assertJsonPath('data.expected_by_method.EFECTIVO', 800)
        ->assertJsonPath('data.counts', []);
});

it('cierra con arqueo por medio y exige motivo para cada diferencia', function () {
    $this->withToken($this->token)->postJson('/api/cash/session/close', ['counts' => ['EFECTIVO' => 750]])
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_ERROR');
    expect($this->sesion->fresh()->status)->toBe('ABIERTA');

    $this->withToken($this->token)->postJson('/api/cash/session/close', [
        'counts' => ['EFECTIVO' => 750], 'reasons' => ['EFECTIVO' => 'Faltante de cambio'],
    ])->assertOk()->assertJsonPath('data.status', 'CERRADA');

    $s = $this->sesion->fresh();
    expect((float) $s->final_amount)->toBe(750.0)
        ->and((float) $s->difference)->toBe(-50.0)
        ->and($s->conteos()->first()->reason)->toBe('Faltante de cambio');
});

it('el cierre sin arqueo sigue funcionando como antes (app vieja)', function () {
    $this->withToken($this->token)->postJson('/api/cash/session/close', ['final_amount' => 800])
        ->assertOk()->assertJsonPath('data.status', 'CERRADA');
    $this->withToken($this->token)->postJson('/api/cash/session/close', [])->assertStatus(422);
});
