<?php

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Sector;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/*
 * API v1 heredada (Sanctum): mismo permiso que la web y sin cruzar sucursales.
 */
beforeEach(function () {
    $this->local = Restaurant::factory()->create(['is_active' => true]);
    $this->otro = Restaurant::factory()->create(['is_active' => true]);
    $this->mesa = Table::factory()->create(['restaurant_id' => $this->local->id, 'sector_id' => Sector::factory()->create(['restaurant_id' => $this->local->id])->id]);
    $this->mesaAjena = Table::factory()->create(['restaurant_id' => $this->otro->id, 'sector_id' => Sector::factory()->create(['restaurant_id' => $this->otro->id])->id]);
    $cat = Category::factory()->create(['restaurant_id' => $this->local->id]);
    $this->producto = Product::factory()->create(['restaurant_id' => $this->local->id, 'category_id' => $cat->id, 'has_stock' => false, 'is_active' => true]);
    $catAjena = Category::factory()->create(['restaurant_id' => $this->otro->id]);
    $this->productoAjeno = Product::factory()->create(['restaurant_id' => $this->otro->id, 'category_id' => $catAjena->id, 'has_stock' => false, 'is_active' => true]);
});

it('no deja usar una mesa ni un producto de otra sucursal', function () {
    Sanctum::actingAs(User::factory()->create(['restaurant_id' => $this->local->id, 'role' => 'MOZO']));

    $this->postJson('/api/v1/orders', ['table_id' => $this->mesaAjena->id, 'items' => [['product_id' => $this->producto->id, 'quantity' => 1]]])
        ->assertUnprocessable()->assertJsonValidationErrors('table_id');
    $this->postJson('/api/v1/orders', ['table_id' => $this->mesa->id, 'items' => [['product_id' => $this->productoAjeno->id, 'quantity' => 1]]])
        ->assertUnprocessable()->assertJsonValidationErrors('items.0.product_id');
    expect(Order::withoutGlobalScopes()->count())->toBe(0);
});

it('cocina no crea pedidos por la API v1, igual que en la web', function () {
    Sanctum::actingAs(User::factory()->create(['restaurant_id' => $this->local->id, 'role' => 'COCINA']));

    $this->postJson('/api/v1/orders', ['table_id' => $this->mesa->id, 'items' => [['product_id' => $this->producto->id, 'quantity' => 1]]])
        ->assertForbidden();
});
