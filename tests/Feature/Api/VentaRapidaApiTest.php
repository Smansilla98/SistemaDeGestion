<?php

use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
    $this->cajero = User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'MOZO',
        'username' => 'mozo_vr', 'password' => Hash::make('password123')]);
    $this->token = $this->postJson('/api/auth/login', ['username' => 'mozo_vr', 'password' => 'password123'])->json('data.access_token');
    $this->sesion = CashRegisterSession::create([
        'restaurant_id' => $this->restaurant->id, 'cash_register_id' => CashRegister::factory()->create(['restaurant_id' => $this->restaurant->id])->id,
        'user_id' => $this->cajero->id, 'initial_amount' => 0, 'status' => 'ABIERTA', 'opened_at' => now(),
    ]);
    $this->producto = Product::factory()->create(['restaurant_id' => $this->restaurant->id, 'price' => 500, 'has_stock' => false]);
});

function venta(object $test, array $body, ?string $key = null)
{
    $headers = ['Authorization' => 'Bearer '.$test->token];
    if ($key) {
        $headers['Idempotency-Key'] = $key;
    }

    return $test->withHeaders($headers)->postJson('/api/quick-orders', $body);
}

function cuerpoVenta(object $test, array $pagos = [['payment_method' => 'EFECTIVO', 'amount' => 1000]]): array
{
    return [
        'customer_name' => 'Juan Pérez',
        'items' => [['product_id' => $test->producto->id, 'quantity' => 2]],
        'payments' => $pagos,
    ];
}

it('registra una venta rápida: pedido cerrado, pagos y cambio', function () {
    venta($this, cuerpoVenta($this, [['payment_method' => 'EFECTIVO', 'amount' => 1200]]))
        ->assertStatus(201)
        ->assertJsonPath('data.total', 1000)
        ->assertJsonPath('data.change', 200);

    $pedido = Order::query()->where('restaurant_id', $this->restaurant->id)->first();
    expect($pedido->status)->toBe('CERRADO')
        ->and($pedido->table_id)->toBeNull()
        ->and(Payment::where('order_id', $pedido->id)->where('cash_register_session_id', $this->sesion->id)->count())->toBe(1);
});

it('no registra una venta si el pago no cubre el total, y no deja pedido colgado', function () {
    venta($this, cuerpoVenta($this, [['payment_method' => 'EFECTIVO', 'amount' => 900]]))
        ->assertStatus(422)
        ->assertJsonPath('code', 'QUICK_SALE_ERROR');

    expect(Order::count())->toBe(0)->and(Payment::count())->toBe(0);
});

it('no registra una venta sin caja abierta', function () {
    $this->sesion->update(['status' => 'CERRADA', 'closed_at' => now()]);
    venta($this, cuerpoVenta($this))->assertStatus(422)->assertJsonPath('code', 'NO_OPEN_CASH');
    expect(Order::count())->toBe(0);
});

it('no vende un producto de otro restaurante', function () {
    $ajeno = Product::factory()->create(['restaurant_id' => Restaurant::factory()->create()->id, 'has_stock' => false]);
    $body = cuerpoVenta($this);
    $body['items'][0]['product_id'] = $ajeno->id;

    venta($this, $body)->assertStatus(422);
    expect(Order::count())->toBe(0);
});

it('con la misma Idempotency-Key no vende dos veces', function () {
    venta($this, cuerpoVenta($this), 'venta-1')->assertStatus(201);
    venta($this, cuerpoVenta($this), 'venta-1');

    expect(Order::count())->toBe(1)->and(Payment::count())->toBe(1);
});

it('lista los pedidos rápidos activos sin mesa y sin cerrar', function () {
    venta($this, cuerpoVenta($this))->assertStatus(201);
    Order::factory()->create(['restaurant_id' => $this->restaurant->id, 'table_id' => null, 'status' => 'ABIERTO', 'customer_name' => 'Barra']);

    $this->withHeaders(['Authorization' => 'Bearer '.$this->token])->getJson('/api/quick-orders')
        ->assertOk()
        ->assertJsonPath('data.caja_abierta.id', $this->sesion->id)
        ->assertJsonCount(1, 'data.pedidos')
        ->assertJsonPath('data.pedidos.0.customer_name', 'Barra');
});
