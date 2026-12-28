<?php

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductModifier;
use App\Models\Restaurant;
use App\Models\Stock;
use App\Models\Table;
use App\Models\User;
use App\Services\OrderService;
use App\Services\PrintService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create();
    $this->category = Category::factory()->create(['restaurant_id' => $this->restaurant->id]);
    $this->user = User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'ADMIN']);
    $this->table = Table::factory()->create(['restaurant_id' => $this->restaurant->id]);
    $this->actingAs($this->user);

    $this->pizza = Product::factory()->withStock()->create([
        'restaurant_id' => $this->restaurant->id,
        'category_id' => $this->category->id,
        'name' => 'Pizza',
        'price' => 18000,
        'type' => 'PRODUCT',
    ]);
    Stock::create(['restaurant_id' => $this->restaurant->id, 'product_id' => $this->pizza->id, 'quantity' => 10]);
    $this->jamon = $this->pizza->modifiers()->create(['name' => 'Jamón y queso', 'kind' => ProductModifier::KIND_VARIANT, 'price' => 22000, 'price_modifier' => 0]);
    $this->caprese = $this->pizza->modifiers()->create(['name' => 'Capresse', 'kind' => ProductModifier::KIND_VARIANT, 'price' => 21000, 'price_modifier' => 0]);
});

it('cocina muestra el sabor en la línea: "Pizza · Jamón y queso"', function () {
    $order = app(OrderService::class)->createOrder([
        'restaurant_id' => $this->restaurant->id,
        'table_id' => $this->table->id,
        'user_id' => $this->user->id,
        'items' => [['product_id' => $this->pizza->id, 'variant_id' => $this->jamon->id, 'quantity' => 1]],
    ]);

    $linea = $order->items()->first();

    expect($linea->nombreParaCocina())->toBe('Pizza · Jamón y queso');
});

it('pedidos viejos sin snapshot muestran el nombre del producto', function () {
    $order = app(OrderService::class)->createOrder([
        'restaurant_id' => $this->restaurant->id,
        'table_id' => $this->table->id,
        'user_id' => $this->user->id,
        'items' => [['product_id' => $this->pizza->id, 'variant_id' => $this->jamon->id, 'quantity' => 1]],
    ]);
    $linea = $order->items()->first();
    $linea->update(['product_name_snapshot' => null]);

    expect($linea->fresh()->nombreParaCocina())->toBe('Pizza');
});

it('el ticket de cocina separa dos sabores de la misma pizza', function () {
    $order = app(OrderService::class)->createOrder([
        'restaurant_id' => $this->restaurant->id,
        'table_id' => $this->table->id,
        'user_id' => $this->user->id,
        'items' => [
            ['product_id' => $this->pizza->id, 'variant_id' => $this->jamon->id, 'quantity' => 1],
            ['product_id' => $this->pizza->id, 'variant_id' => $this->caprese->id, 'quantity' => 2],
            ['product_id' => $this->pizza->id, 'variant_id' => $this->jamon->id, 'quantity' => 1],
        ],
    ]);

    $metodo = new ReflectionMethod(PrintService::class, 'groupOrderItems');
    $metodo->setAccessible(true);
    $grupos = $metodo->invoke(app(PrintService::class), Order::with(['items.product', 'items.modifiers'])->find($order->id)->items->sortBy('id')->values());

    expect($grupos)->toHaveCount(2)
        ->and($grupos->pluck('nombre')->all())->toBe(['Pizza · Jamón y queso', 'Pizza · Capresse'])
        ->and($grupos->pluck('quantity')->all())->toBe([2, 2]);
});
