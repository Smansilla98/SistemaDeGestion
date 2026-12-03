<?php

use App\Http\Middleware\ResolveActiveRestaurant;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create();
    $this->cajero = User::factory()->create(['role' => 'CAJERO', 'restaurant_id' => $this->restaurant->id]);
    $caja = CashRegister::factory()->create(['restaurant_id' => $this->restaurant->id]);
    $this->sesion = CashRegisterSession::create([
        'restaurant_id' => $this->restaurant->id,
        'cash_register_id' => $caja->id,
        'user_id' => $this->cajero->id,
        'initial_amount' => 1000,
        'status' => 'ABIERTA',
        'opened_at' => now(),
    ]);
});

function sesionComoCajero(object $test, string $ruta)
{
    return $test->actingAs($test->cajero)
        ->withSession(['entry_mode' => 'demo', ResolveActiveRestaurant::SESSION_KEY => $test->restaurant->id])
        ->get($ruta);
}

it('la pantalla de la sesión abierta ofrece registrar salida/ingreso', function () {
    sesionComoCajero($this, route('cash-register.session', $this->sesion))
        ->assertOk()
        ->assertSee('Registrar salida / ingreso')
        ->assertSee('id="movementModal"', false)
        ->assertSee(route('cash-register.session.store-movement', $this->sesion), false);
});

it('se puede registrar un egreso en efectivo desde la sesión', function () {
    $this->actingAs($this->cajero)
        ->withSession(['entry_mode' => 'demo', ResolveActiveRestaurant::SESSION_KEY => $this->restaurant->id])
        ->post(route('cash-register.session.store-movement', $this->sesion), [
            'type' => 'EGRESO',
            'payment_method' => 'EFECTIVO',
            'amount' => 250,
            'description' => 'Pago proveedor',
        ])
        ->assertSessionHas('success');

    expect(CashMovement::where('cash_register_session_id', $this->sesion->id)->where('type', 'EGRESO')->value('amount'))->toBe('250.00');
});
