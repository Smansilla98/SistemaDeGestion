<?php

use App\Http\Middleware\ResolveActiveRestaurant;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;
use App\Services\CashRegisterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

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

    // Ventas: 500 en efectivo y 300 por transferencia.
    $mesa = Table::factory()->create(['restaurant_id' => $this->restaurant->id]);
    $pedido = Order::factory()->create(['restaurant_id' => $this->restaurant->id, 'table_id' => $mesa->id]);
    foreach ([['EFECTIVO', 500], ['TRANSFERENCIA', 300]] as [$medio, $monto]) {
        Payment::create([
            'restaurant_id' => $this->restaurant->id,
            'order_id' => $pedido->id,
            'cash_register_session_id' => $this->sesion->id,
            'user_id' => $this->cajero->id,
            'payment_method' => $medio,
            'amount' => $monto,
        ]);
    }
    $this->servicio = app(CashRegisterService::class);
});

it('calcula lo esperado por medio: efectivo con fondo inicial, transferencia sin fondo', function () {
    $esperados = $this->servicio->esperadosPorMedio($this->sesion);

    expect($esperados['EFECTIVO'])->toBe(1500.0)
        ->and($esperados['TRANSFERENCIA'])->toBe(300.0)
        ->and($this->servicio->calculateExpectedAmount($this->sesion))->toBe(1500.0);
});

it('cierra con arqueo por medio cuando todo cuadra, sin motivo', function () {
    $this->servicio->closeSession($this->sesion, [
        'counts' => ['EFECTIVO' => 1500, 'TRANSFERENCIA' => 300],
    ]);

    $sesion = $this->sesion->fresh();
    expect($sesion->status)->toBe('CERRADA')
        ->and($sesion->final_amount)->toEqualCanonicalizing(1500.0)
        ->and($sesion->conteos()->count())->toBe(2)
        ->and($sesion->conteos()->where('payment_method', 'TRANSFERENCIA')->first()->difference)->toEqualCanonicalizing(0.0)
        ->and($sesion->conteos()->where('payment_method', 'TRANSFERENCIA')->first()->reason)->toBeNull();
});

it('una diferencia en transferencia exige motivo y no cierra la caja', function () {
    expect(fn () => $this->servicio->closeSession($this->sesion, [
        'counts' => ['EFECTIVO' => 1500, 'TRANSFERENCIA' => 280],
    ]))->toThrow(ValidationException::class);

    expect($this->sesion->fresh()->status)->toBe('ABIERTA');
});

it('con motivo guarda la diferencia por medio y cierra', function () {
    $this->servicio->closeSession($this->sesion, [
        'counts' => ['EFECTIVO' => 1500, 'TRANSFERENCIA' => 280],
        'reasons' => ['TRANSFERENCIA' => 'Cliente pagó 20 de menos por error'],
    ]);

    $fila = $this->sesion->fresh()->conteos()->where('payment_method', 'TRANSFERENCIA')->first();
    expect((float) $fila->expected_amount)->toBe(300.0)
        ->and((float) $fila->counted_amount)->toBe(280.0)
        ->and((float) $fila->difference)->toBe(-20.0)
        ->and($fila->reason)->toBe('Cliente pagó 20 de menos por error');
});

it('sin arqueo, cierra solo con el efectivo como antes', function () {
    $this->servicio->closeSession($this->sesion, ['final_amount' => 1500]);

    expect($this->sesion->fresh()->status)->toBe('CERRADA')
        ->and($this->sesion->fresh()->conteos()->count())->toBe(0);
});

it('la pantalla de la sesión muestra el arqueo abierto y el resultado al cerrar', function () {
    $this->actingAs($this->cajero)->withSession(['entry_mode' => 'demo', ResolveActiveRestaurant::SESSION_KEY => $this->restaurant->id])
        ->get(route('cash-register.session', $this->sesion))
        ->assertOk()
        ->assertSee('Cerrar la caja')
        ->assertSee('Revisar diferencias')
        ->assertSee('name="counts[TRANSFERENCIA]"', false);

    $this->servicio->closeSession($this->sesion, [
        'counts' => ['EFECTIVO' => 1500, 'TRANSFERENCIA' => 280],
        'reasons' => ['TRANSFERENCIA' => 'Diferencia de prueba'],
    ]);

    $this->actingAs($this->cajero)->withSession(['entry_mode' => 'demo', ResolveActiveRestaurant::SESSION_KEY => $this->restaurant->id])
        ->get(route('cash-register.session', $this->sesion->fresh()))
        ->assertOk()
        ->assertSee('Cierre de caja')
        ->assertSee('Imprimir cierre')
        ->assertSee('Diferencia de prueba');
});
