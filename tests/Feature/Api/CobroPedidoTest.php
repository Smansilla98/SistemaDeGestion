<?php

use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
    $this->cajero = User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'CAJERO',
        'username' => 'cajero_api', 'password' => Hash::make('password123')]);
    $this->token = $this->postJson('/api/auth/login', ['username' => 'cajero_api', 'password' => 'password123'])->json('data.access_token');
    $this->pedido = Order::factory()->create(['restaurant_id' => $this->restaurant->id, 'table_id' => null, 'total' => 1000, 'status' => 'ENTREGADO']);
    $this->sesion = CashRegisterSession::create([
        'restaurant_id' => $this->restaurant->id, 'cash_register_id' => CashRegister::factory()->create(['restaurant_id' => $this->restaurant->id])->id,
        'user_id' => $this->cajero->id, 'initial_amount' => 0, 'status' => 'ABIERTA', 'opened_at' => now(),
    ]);
});

function cobro(object $test, array $body, ?string $key = null)
{
    $headers = ['Authorization' => 'Bearer '.$test->token];
    if ($key) {
        $headers['Idempotency-Key'] = $key;
    }

    return $test->withHeaders($headers)->postJson("/api/orders/{$test->pedido->id}/payments", $body);
}

it('cobra un pedido suelto y lo cierra cuando queda saldado', function () {
    cobro($this, ['payment_method' => 'EFECTIVO', 'amount' => 400])->assertStatus(200);
    expect($this->pedido->fresh()->status)->toBe('ENTREGADO');

    cobro($this, ['payment_method' => 'DEBITO', 'amount' => 600])->assertStatus(200)
        ->assertJsonPath('data.paid', 1000);

    expect($this->pedido->fresh()->status)->toBe('CERRADO')
        ->and(Payment::where('order_id', $this->pedido->id)->count())->toBe(2);
});

it('no permite cobrar más que el saldo', function () {
    cobro($this, ['payment_method' => 'EFECTIVO', 'amount' => 1500])->assertStatus(422);
    expect(Payment::count())->toBe(0);
});

it('no cobra si no hay caja abierta', function () {
    $this->sesion->update(['status' => 'CERRADA', 'closed_at' => now()]);
    cobro($this, ['payment_method' => 'EFECTIVO', 'amount' => 100])->assertStatus(422);
    expect(Payment::count())->toBe(0);
});

it('con la misma Idempotency-Key no cobra dos veces', function () {
    cobro($this, ['payment_method' => 'EFECTIVO', 'amount' => 300], 'pago-1')->assertStatus(200);
    cobro($this, ['payment_method' => 'EFECTIVO', 'amount' => 300], 'pago-1');
    expect(Payment::count())->toBe(1);
});

it('rechaza un medio de pago que no está configurado', function () {
    cobro($this, ['payment_method' => 'BITCOIN', 'amount' => 100])->assertStatus(422);
});
