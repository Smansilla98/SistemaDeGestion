<?php

use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethodConfiguration;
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
        'initial_amount' => 0,
        'status' => 'ABIERTA',
        'opened_at' => now(),
    ]);

    $mesa = Table::factory()->create(['restaurant_id' => $this->restaurant->id]);
    $this->pedido = Order::factory()->create(['restaurant_id' => $this->restaurant->id, 'table_id' => $mesa->id]);
});

function cobrar(object $contexto, string $medio, float $monto): void
{
    Payment::create([
        'restaurant_id' => $contexto->restaurant->id,
        'order_id' => $contexto->pedido->id,
        'cash_register_session_id' => $contexto->sesion->id,
        'user_id' => $contexto->cajero->id,
        'payment_method' => $medio,
        'amount' => $monto,
    ]);
}

it('Mercado Pago es un medio configurable con su propia etiqueta', function () {
    expect(PaymentMethodConfiguration::types())->toContain('MERCADOPAGO')
        ->and(PaymentMethodConfiguration::defaultLabels()['MERCADOPAGO'])->toBe('Mercado Pago');
});

it('el arqueo separa Mercado Pago de transferencia y tarjeta', function () {
    cobrar($this, 'EFECTIVO', 500);
    cobrar($this, 'MERCADOPAGO', 200);
    cobrar($this, 'TRANSFERENCIA', 300);
    cobrar($this, 'DEBITO', 150);

    $esperados = app(CashRegisterService::class)->esperadosPorMedio($this->sesion);

    expect($esperados['MERCADOPAGO'])->toBe(200.0)
        ->and($esperados['TRANSFERENCIA'])->toBe(300.0)
        ->and($esperados['DEBITO'])->toBe(150.0)
        ->and($esperados['EFECTIVO'])->toBe(500.0);
});

it('el cierre pide motivo si Mercado Pago no cuadra', function () {
    cobrar($this, 'MERCADOPAGO', 200);

    expect(fn () => app(CashRegisterService::class)->closeSession($this->sesion, [
        'counts' => ['EFECTIVO' => 0, 'MERCADOPAGO' => 180],
    ]))->toThrow(ValidationException::class);

    app(CashRegisterService::class)->closeSession($this->sesion, [
        'counts' => ['EFECTIVO' => 0, 'MERCADOPAGO' => 180],
        'reasons' => ['MERCADOPAGO' => 'Cobro de 20 no acreditado todavía'],
    ]);

    $fila = $this->sesion->fresh()->conteos()->where('payment_method', 'MERCADOPAGO')->first();
    expect((float) $fila->difference)->toBe(-20.0)
        ->and($fila->reason)->toBe('Cobro de 20 no acreditado todavía');
});
