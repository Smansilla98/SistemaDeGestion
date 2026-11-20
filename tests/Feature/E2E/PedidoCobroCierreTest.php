<?php

use App\Models\Category;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Stock;
use App\Models\Table;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = Restaurant::factory()->create(['is_active' => true]);
    $this->cajero = User::factory()->create(['restaurant_id' => $this->org->id, 'role' => 'CAJERO', 'is_active' => true]);
    $this->mozo = User::factory()->create(['restaurant_id' => $this->org->id, 'role' => 'MOZO', 'is_active' => true]);
    $this->caja = CashRegister::factory()->create(['restaurant_id' => $this->org->id, 'is_active' => true]);
    $this->mesa = Table::factory()->create(['restaurant_id' => $this->org->id]);
    $categoria = Category::factory()->create(['restaurant_id' => $this->org->id]);

    $this->cerveza = Product::factory()->withStock(2)->create([
        'restaurant_id' => $this->org->id, 'category_id' => $categoria->id, 'name' => 'Cerveza', 'price' => 100,
    ]);
    Stock::create(['restaurant_id' => $this->org->id, 'product_id' => $this->cerveza->id, 'quantity' => 10, 'minimum_stock' => 2]);

    $this->papas = Product::factory()->create([
        'restaurant_id' => $this->org->id, 'category_id' => $categoria->id, 'name' => 'Papas', 'price' => 50,
    ]);
});

it('venta completa: pedido, stock, cobro en dos partes, rechazo de excedente y cierre de caja que cuadra', function () {
    // 1) Abrir caja con fondo inicial.
    $this->actingAs($this->cajero)
        ->post(route('cash-register.open-session'), ['cash_register_id' => $this->caja->id, 'initial_amount' => 1000])
        ->assertRedirect();
    $sesion = CashRegisterSession::query()->sole();

    // 2) El mozo carga el pedido: 2 cervezas + 1 papas = 250.
    $pedido = app(OrderService::class)->createOrder([
        'restaurant_id' => $this->org->id,
        'table_id' => $this->mesa->id,
        'user_id' => $this->mozo->id,
        'items' => [
            ['product_id' => $this->cerveza->id, 'quantity' => 2],
            ['product_id' => $this->papas->id, 'quantity' => 1],
        ],
    ])->refresh();
    expect((float) $pedido->total)->toBe(250.0)
        ->and($pedido->status)->toBe(Order::STATUS_ABIERTO);

    // 3) Se envía a cocina: descuenta stock de la cerveza.
    app(OrderService::class)->sendToKitchen($pedido);
    expect((int) Stock::query()->where('product_id', $this->cerveza->id)->value('quantity'))->toBe(8);

    // 4) Cobro parcial en efectivo y después el resto: el pedido se cierra al cubrir el total.
    $this->actingAs($this->cajero)
        ->post(route('cash-register.process-payment', $pedido), [
            'cash_register_session_id' => $sesion->id, 'payment_method' => 'EFECTIVO', 'amount' => 150,
        ])->assertRedirect();
    expect($pedido->fresh()->status)->not->toBe(Order::STATUS_CERRADO);

    // 5) Un cobro que supera lo pendiente se rechaza y no crea pago.
    $this->actingAs($this->cajero)
        ->post(route('cash-register.process-payment', $pedido), [
            'cash_register_session_id' => $sesion->id, 'payment_method' => 'EFECTIVO', 'amount' => 999,
        ])->assertRedirect()->assertSessionHas('error');
    expect(Payment::query()->where('order_id', $pedido->id)->count())->toBe(1);

    $this->actingAs($this->cajero)
        ->post(route('cash-register.process-payment', $pedido), [
            'cash_register_session_id' => $sesion->id, 'payment_method' => 'EFECTIVO', 'amount' => 100,
        ])->assertRedirect();
    expect($pedido->fresh()->status)->toBe(Order::STATUS_CERRADO);

    // 6) Cobro con tarjeta de otro pedido: no entra al efectivo que se cuenta en la caja.
    $otro = app(OrderService::class)->createOrder([
        'restaurant_id' => $this->org->id, 'table_id' => $this->mesa->id, 'user_id' => $this->mozo->id,
        'items' => [['product_id' => $this->papas->id, 'quantity' => 1]],
    ])->refresh();
    $this->actingAs($this->cajero)
        ->post(route('cash-register.process-payment', $otro), [
            'cash_register_session_id' => $sesion->id, 'payment_method' => 'DEBITO', 'amount' => 50,
        ])->assertRedirect();

    // 7) Cierre de caja: el efectivo esperado es fondo + 250 cobrados en efectivo.
    $this->actingAs($this->cajero)
        ->post(route('cash-register.close-session', $sesion), ['final_amount' => 1250])
        ->assertRedirect();

    $cerrada = $sesion->fresh();
    expect($cerrada->status)->toBe('CERRADA')
        ->and((float) $cerrada->expected_amount)->toBe(1250.0)
        ->and((float) $cerrada->difference)->toBe(0.0);
});

it('un pedido cerrado no admite otro cobro', function () {
    $this->actingAs($this->cajero)
        ->post(route('cash-register.open-session'), ['cash_register_id' => $this->caja->id, 'initial_amount' => 0])
        ->assertRedirect();
    $sesion = CashRegisterSession::query()->sole();

    $pedido = app(OrderService::class)->createOrder([
        'restaurant_id' => $this->org->id, 'table_id' => $this->mesa->id, 'user_id' => $this->mozo->id,
        'items' => [['product_id' => $this->papas->id, 'quantity' => 1]],
    ])->refresh();

    $this->actingAs($this->cajero)->post(route('cash-register.process-payment', $pedido), [
        'cash_register_session_id' => $sesion->id, 'payment_method' => 'EFECTIVO', 'amount' => 50,
    ]);
    expect($pedido->fresh()->status)->toBe(Order::STATUS_CERRADO);

    $this->actingAs($this->cajero)->post(route('cash-register.process-payment', $pedido), [
        'cash_register_session_id' => $sesion->id, 'payment_method' => 'EFECTIVO', 'amount' => 1,
    ])->assertRedirect()->assertSessionHas('error');
    expect(Payment::query()->where('order_id', $pedido->id)->count())->toBe(1);
});
