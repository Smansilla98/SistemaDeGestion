<?php

use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Las sesiones de caja no tienen alcance global por sucursal: la web tiene que controlar
 * que sean de la sucursal del usuario para verlas, cerrarlas o cobrar con ellas.
 */
beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->a = Restaurant::factory()->create(['is_active' => true]);
    $this->b = Restaurant::factory()->create(['is_active' => true]);
    $this->cajeroA = User::factory()->create(['restaurant_id' => $this->a->id, 'role' => 'CAJERO']);
    $this->cajeroB = User::factory()->create(['restaurant_id' => $this->b->id, 'role' => 'CAJERO']);
    $this->sesionA = CashRegisterSession::create([
        'restaurant_id' => $this->a->id, 'cash_register_id' => CashRegister::factory()->create(['restaurant_id' => $this->a->id])->id,
        'user_id' => $this->cajeroA->id, 'initial_amount' => 1000, 'status' => 'ABIERTA', 'opened_at' => now(),
    ]);
});

it('no deja ver ni cerrar la caja de otra sucursal', function () {
    $this->actingAs($this->cajeroB)->get(route('cash-register.session', $this->sesionA))->assertForbidden();
    $this->actingAs($this->cajeroB)->post(route('cash-register.close-session', $this->sesionA), ['final_amount' => 0])->assertForbidden();

    expect($this->sesionA->fresh()->status)->toBe('ABIERTA');
});

it('la caja propia se sigue viendo y cerrando', function () {
    $this->actingAs($this->cajeroA)->get(route('cash-register.session', $this->sesionA))->assertOk();
    $this->actingAs($this->cajeroA)->post(route('cash-register.close-session', $this->sesionA), ['final_amount' => 1000])
        ->assertRedirect(route('cash-register.session', $this->sesionA));

    expect($this->sesionA->fresh()->status)->toBe('CERRADA');
});
