<?php

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

/*
 * Cajero y cocina operan pedidos desde la app (orders.write), igual que en Patuka, pero cada
 * acción sigue pasando por OrderPolicy: no se abren pedidos de mesa ni se tocan otras etapas.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
    $this->token = function (string $role): string {
        $username = strtolower($role).'_pedidos';
        User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => $role, 'is_active' => true,
            'username' => $username, 'password' => Hash::make('password123')]);

        return $this->postJson('/api/auth/login', ['username' => $username, 'password' => 'password123'])->json('data.access_token');
    };
});

it('cajero y cocina reciben orders.write en /auth/me', function () {
    foreach (['CAJERO', 'COCINA'] as $role) {
        $perms = $this->withToken(($this->token)($role))->getJson('/api/auth/me')->assertOk()->json('data.permissions');
        expect($perms)->toContain('orders.write');
    }
});

it('la cocina avanza un pedido que está en cocina', function () {
    $pedido = Order::factory()->create(['restaurant_id' => $this->restaurant->id, 'table_id' => null, 'status' => 'EN_PREPARACION']);

    $this->withToken(($this->token)('COCINA'))->postJson("/api/orders/{$pedido->id}/transition", ['status' => 'LISTO'])->assertOk();
    expect($pedido->fresh()->status)->toBe('LISTO');
});

it('el cajero no abre pedidos de mesa: lo sigue frenando la regla de la web', function () {
    $mesa = Table::factory()->create(['restaurant_id' => $this->restaurant->id]);
    $producto = Product::factory()->create(['restaurant_id' => $this->restaurant->id,
        'category_id' => Category::factory()->create(['restaurant_id' => $this->restaurant->id])->id]);

    $this->withToken(($this->token)('CAJERO'))->postJson('/api/orders', ['table_id' => $mesa->id,
        'items' => [['product_id' => $producto->id, 'quantity' => 1]]], ['Idempotency-Key' => 'cajero-mesa-1'])->assertForbidden();
    expect(Order::query()->where('table_id', $mesa->id)->exists())->toBeFalse();
});
