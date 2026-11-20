<?php

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\User;
use App\Services\CashRegisterService;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
    $this->cajero = User::factory()->create([
        'restaurant_id' => $this->restaurant->id,
        'role' => 'CAJERO',
        'is_active' => true,
    ]);
    $this->caja = CashRegister::factory()->create([
        'restaurant_id' => $this->restaurant->id,
        'is_active' => true,
        'name' => 'Caja 1',
    ]);
});

/** Pago de un pedido dentro de la sesión, como lo registra el cajero. */
function cobrar(CashRegisterSession $sesion, string $metodo, float $monto): Payment
{
    $pedido = Order::factory()->create(['restaurant_id' => $sesion->restaurant_id]);

    return app(CashRegisterService::class)->recordPayment([
        'restaurant_id' => $sesion->restaurant_id,
        'order_id' => $pedido->id,
        'cash_register_session_id' => $sesion->id,
        'user_id' => $sesion->user_id,
        'payment_method' => $metodo,
        'amount' => $monto,
    ]);
}

it('el arqueo cuadra: monto esperado = inicial + efectivo + ingresos - egresos, sin contar tarjeta ni transferencia', function () {
    $this->actingAs($this->cajero)
        ->post(route('cash-register.open-session'), [
            'cash_register_id' => $this->caja->id,
            'initial_amount' => 1000,
        ])->assertRedirect();

    $sesion = CashRegisterSession::query()->sole();
    expect($sesion->status)->toBe('ABIERTA');

    cobrar($sesion, 'EFECTIVO', 500);
    cobrar($sesion, 'EFECTIVO', 250.5);
    cobrar($sesion, 'DEBITO', 9999); // no entra al efectivo físico

    $this->actingAs($this->cajero)
        ->post(route('cash-register.session.store-movement', $sesion), [
            'type' => 'INGRESO', 'amount' => 100, 'description' => 'Cambio recibido',
        ])->assertRedirect();
    $this->actingAs($this->cajero)
        ->post(route('cash-register.session.store-movement', $sesion), [
            'type' => 'EGRESO', 'amount' => 300, 'description' => 'Compra de hielo',
        ])->assertRedirect();

    $esperado = 1000 + 500 + 250.5 + 100 - 300;
    $this->actingAs($this->cajero)
        ->post(route('cash-register.close-session', $sesion), ['final_amount' => $esperado])
        ->assertRedirect(route('cash-register.index'));

    $cerrada = $sesion->fresh();
    expect($cerrada->status)->toBe('CERRADA')
        ->and((float) $cerrada->expected_amount)->toBe(1550.5)
        ->and((float) $cerrada->difference)->toBe(0.0)
        ->and(CashMovement::query()->where('cash_register_session_id', $sesion->id)->count())->toBe(2);
});

it('un faltante de caja queda registrado como diferencia negativa', function () {
    $sesion = CashRegisterSession::factory()->create([
        'restaurant_id' => $this->restaurant->id,
        'cash_register_id' => $this->caja->id,
        'user_id' => $this->cajero->id,
        'initial_amount' => 200,
        'status' => 'ABIERTA',
    ]);
    cobrar($sesion, 'EFECTIVO', 800);

    app(CashRegisterService::class)->closeSession($sesion, ['final_amount' => 950]);

    $cerrada = $sesion->fresh();
    expect((float) $cerrada->expected_amount)->toBe(1000.0)
        ->and((float) $cerrada->difference)->toBe(-50.0);
});

it('no se puede abrir una segunda sesión en la misma caja mientras hay una abierta', function () {
    CashRegisterSession::factory()->create([
        'restaurant_id' => $this->restaurant->id,
        'cash_register_id' => $this->caja->id,
        'user_id' => $this->cajero->id,
        'status' => 'ABIERTA',
    ]);

    expect(fn () => app(CashRegisterService::class)->openSession([
        'restaurant_id' => $this->restaurant->id,
        'cash_register_id' => $this->caja->id,
        'user_id' => $this->cajero->id,
        'initial_amount' => 0,
    ]))->toThrow(Exception::class, 'Ya existe una sesión de caja abierta');
});

it('no se registran pagos ni movimientos en una sesión cerrada', function () {
    $sesion = CashRegisterSession::factory()->create([
        'restaurant_id' => $this->restaurant->id,
        'cash_register_id' => $this->caja->id,
        'user_id' => $this->cajero->id,
        'status' => 'CERRADA',
    ]);

    expect(fn () => cobrar($sesion, 'EFECTIVO', 10))->toThrow(Exception::class);
    expect(fn () => app(CashRegisterService::class)->recordMovement([
        'restaurant_id' => $this->restaurant->id,
        'cash_register_session_id' => $sesion->id,
        'user_id' => $this->cajero->id,
        'type' => 'INGRESO',
        'amount' => 10,
        'description' => 'fuera de hora',
    ]))->toThrow(Exception::class);
});

it('un cajero de otro restaurante no puede cerrar ni tocar la caja de este restaurante', function () {
    $sesion = CashRegisterSession::factory()->create([
        'restaurant_id' => $this->restaurant->id,
        'cash_register_id' => $this->caja->id,
        'user_id' => $this->cajero->id,
        'status' => 'ABIERTA',
    ]);

    $otro = Restaurant::factory()->create(['is_active' => true]);
    $intruso = User::factory()->create(['restaurant_id' => $otro->id, 'role' => 'CAJERO', 'is_active' => true]);

    $this->actingAs($intruso)
        ->post(route('cash-register.close-session', $sesion), ['final_amount' => 0])
        ->assertForbidden();

    $this->actingAs($intruso)
        ->post(route('cash-register.session.store-movement', $sesion), [
            'type' => 'EGRESO', 'amount' => 5, 'description' => 'intruso',
        ])->assertForbidden();

    expect($sesion->fresh()->status)->toBe('ABIERTA')
        ->and(CashMovement::query()->where('cash_register_session_id', $sesion->id)->count())->toBe(0);
});
