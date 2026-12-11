<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
    $this->otro = Restaurant::factory()->create(['is_active' => true]);
    User::factory()->create([
        'restaurant_id' => $this->restaurant->id, 'role' => 'MOZO', 'username' => 'mozo_cuenta', 'password' => Hash::make('password123'),
    ]);
    $this->token = $this->postJson('/api/auth/login', ['username' => 'mozo_cuenta', 'password' => 'password123'])->json('data.access_token');
    $this->mesa = Table::factory()->create(['restaurant_id' => $this->restaurant->id]);
});

it('devuelve la cuenta consolidada de la mesa con ítems y totales', function () {
    $producto = Product::factory()->create(['restaurant_id' => $this->restaurant->id, 'name' => 'Milanesa', 'price' => 5000]);
    $pedido = Order::factory()->create(['restaurant_id' => $this->restaurant->id, 'table_id' => $this->mesa->id]);
    OrderItem::create(['order_id' => $pedido->id, 'product_id' => $producto->id, 'product_name_snapshot' => 'Milanesa', 'quantity' => 2, 'unit_price' => 5000, 'subtotal' => 10000, 'status' => 'PENDIENTE']);

    $respuesta = $this->withHeaders(['Authorization' => 'Bearer '.$this->token])
        ->getJson("/api/tables/{$this->mesa->id}/cuenta");

    $respuesta->assertOk()
        ->assertJsonPath('data.table.id', $this->mesa->id)
        ->assertJsonStructure(['data' => ['items', 'subtotal', 'discount', 'total', 'payments']]);
});

it('no muestra la cuenta de una mesa de otro restaurante', function () {
    $ajena = Table::factory()->create(['restaurant_id' => $this->otro->id]);

    $this->withHeaders(['Authorization' => 'Bearer '.$this->token])
        ->getJson("/api/tables/{$ajena->id}/cuenta")
        ->assertNotFound();
});

it('el cierre lista los pedidos cerrados de la mesa con su total', function () {
    Order::factory()->create(['restaurant_id' => $this->restaurant->id, 'table_id' => $this->mesa->id,
        'status' => 'CERRADO', 'closed_at' => now(), 'total' => 4200]);
    Order::factory()->create(['restaurant_id' => $this->restaurant->id, 'table_id' => $this->mesa->id,
        'status' => 'CERRADO', 'closed_at' => now()->subHour(), 'total' => 800]);
    Order::factory()->create(['restaurant_id' => $this->restaurant->id, 'table_id' => $this->mesa->id,
        'status' => 'ENTREGADO', 'total' => 999]);

    $this->withHeaders(['Authorization' => 'Bearer '.$this->token])
        ->getJson("/api/tables/{$this->mesa->id}/cierre")
        ->assertOk()
        ->assertJsonCount(2, 'data.orders')
        ->assertJsonPath('data.total', 5000);
});
